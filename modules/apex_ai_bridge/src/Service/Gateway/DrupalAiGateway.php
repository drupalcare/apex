<?php

declare(strict_types=1);

namespace Drupal\apex_ai_bridge\Service\Gateway;

use Drupal\ai\AiProviderPluginManager;
use Drupal\ai\OperationType\Chat\ChatInput;
use Drupal\ai\OperationType\Chat\ChatMessage;
use Drupal\apex_ai_bridge\Plugin\AiProvider\ApexGatewayProvider;
use Drupal\apex_ai_gateway\Service\Gateway\AiGatewayInterface;
use Drupal\apex_ai_gateway\Service\Gateway\AiGatewayResult;
use Drupal\apex_ai_gateway\Service\Limit\AiCallLimiterInterface;
use Drupal\Core\Logger\LoggerChannelInterface;

/**
 * Answers APEX's AI gateway from drupal/ai, or hands back to apex_ai_gateway's own key.
 *
 * A decorator over `apex_ai_gateway.gateway` (same pattern as
 * `CascadingResolvedWidthProvider` in apex_width): it routes to drupal/ai when
 * drupal/ai has a configured chat provider, and otherwise returns `$inner`'s
 * answer unchanged. It never reads the Key module or apex_ai_gateway's
 * settings, so APEX's own key keeps working by construction. It implements
 * the parent's `AiGatewayInterface` rather than declaring a second contract.
 *
 * @package Drupal\apex_ai_bridge\Service\Gateway
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class DrupalAiGateway implements AiGatewayInterface {

  /**
   * The drupal/ai operation type APEX's gateway maps onto.
   *
   * APEX's contract is one system prompt plus one user prompt returning text,
   * which is drupal/ai's `chat`.
   */
  private const OPERATION_TYPE = 'chat';

  /**
   * Tag passed to drupal/ai so its logging can attribute the call to APEX.
   */
  private const CALL_TAG = 'apex_ai_bridge';

  /**
   * Constructs a DrupalAiGateway.
   *
   * @param \Drupal\apex_ai_gateway\Service\Gateway\AiGatewayInterface $inner
   *   The decorated apex_ai_gateway gateway; work is handed back to it
   *   whenever drupal/ai cannot answer.
   * @param \Drupal\ai\AiProviderPluginManager $providerManager
   *   The `ai.provider` service (ai.services.yml:5).
   * @param \Drupal\Core\Logger\LoggerChannelInterface $logger
   *   The apex_ai_bridge log channel.
   * @param \Drupal\apex_ai_gateway\Service\Limit\AiCallLimiterInterface $callLimiter
   *   apex_ai_gateway's per-user call cap. Required: this path bypasses the
   *   providers that enforce it, so an optional limiter would fail open on a
   *   spend control.
   */
  public function __construct(
    private readonly AiGatewayInterface $inner,
    private readonly AiProviderPluginManager $providerManager,
    private readonly LoggerChannelInterface $logger,
    private readonly AiCallLimiterInterface $callLimiter,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function getAvailableProviders(): array {
    // Both transports are reported: a site mid-migration has a key in each.
    // The untrusted plugin-definition list is gated in drupalAiProviders().
    return array_merge(
      $this->inner->getAvailableProviders(),
      $this->drupalAiProviders(),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function isAvailable(?string $provider = NULL): bool {
    return $this->drupalAiDefault() !== NULL
      || $this->inner->isAvailable($provider);
  }

  /**
   * {@inheritdoc}
   *
   * The reason text is always apex_ai_gateway's, which is translated
   * (`ApiKeyManager.php:130-148`). NULL when either transport can answer.
   */
  public function getUnavailabilityReason(?string $provider = NULL): ?string {
    if ($this->drupalAiDefault() !== NULL) {
      return NULL;
    }

    return $this->inner->getUnavailabilityReason($provider);
  }

  /**
   * {@inheritdoc}
   */
  public function getDefaultProvider(): string {
    $default = $this->drupalAiDefault();

    return $default === NULL
      ? $this->inner->getDefaultProvider()
      : $default['provider_id'];
  }

  /**
   * {@inheritdoc}
   */
  public function generate(
    string $systemPrompt,
    string $userPrompt,
    ?string $imagePath = NULL,
    ?string $provider = NULL,
  ): AiGatewayResult {
    $default = $this->drupalAiDefault();

    // The caller's choice wins: one only apex_ai_gateway offers goes to it, and
    // a drupal/ai choice runs that provider with its configured chat model.
    if ($provider !== NULL && $provider !== '') {
      if (!isset($this->drupalAiProviders()[$provider])) {
        return $this->inner->generate(
          $systemPrompt,
          $userPrompt,
          $imagePath,
          $provider,
        );
      }
      if ($default === NULL || $default['provider_id'] !== $provider) {
        $model = $this->configuredChatModel($provider);
        if ($model === NULL) {
          return AiGatewayResult::fail(
            'The selected AI provider has no chat model configured.',
            $provider,
          );
        }
        $default = ['provider_id' => $provider, 'model_id' => $model];
      }
    }

    // drupal/ai installed but unconfigured is the common state; the site's
    // own APEX key must keep working through it.
    if ($default === NULL) {
      return $this->inner->generate(
        $systemPrompt,
        $userPrompt,
        $imagePath,
        $provider,
      );
    }

    try {
      return $this->callDrupalAi($default, $systemPrompt, $userPrompt, $imagePath);
    }
    catch (\Throwable $e) {
      // Same as apex_ai_gateway (AiGateway.php:142-147): the provider message
      // goes into the log-only $error, and SchemeAiController::respond()
      // keeps it out of the HTTP response.
      $this->logger->error('drupal/ai request failed: @message', [
        '@message' => $e->getMessage(),
      ]);

      return AiGatewayResult::fail($e->getMessage(), $default['provider_id']);
    }
  }

  /**
   * Sends one prompt through drupal/ai.
   *
   * @param array{provider_id: string, model_id: string} $default
   *   The resolved drupal/ai provider and model.
   * @param string $systemPrompt
   *   Instruction text that sets the model's behavior.
   * @param string $userPrompt
   *   The request itself.
   * @param string|null $imagePath
   *   An absolute local path to an image to send, or NULL. The caller is
   *   responsible for having established that the requester may send this
   *   file (AiGatewayInterface.php:84-86).
   *
   * @return \Drupal\apex_ai_gateway\Service\Gateway\AiGatewayResult
   *   The outcome, in apex_ai_gateway's own result type.
   *
   * @throws \RuntimeException
   *   When the caller's share of the call cap is already spent.
   */
  private function callDrupalAi(
    array $default,
    string $systemPrompt,
    string $userPrompt,
    ?string $imagePath,
  ): AiGatewayResult {
    // The same cap apex_ai_gateway's providers apply as the first statement
    // of ClaudeProvider::call() and OpenAiProvider::call(). It lives below the
    // gateway, in providers this path never reaches.
    $this->callLimiter->enforce();

    $message = new ChatMessage('user', $userPrompt);

    if ($imagePath !== NULL) {
      $this->attachImage($message, $imagePath);
    }

    $input = new ChatInput([$message]);
    if ($systemPrompt !== '') {
      $input->setSystemPrompt($systemPrompt);
    }

    $instance = $this->providerManager
      ->createInstance($default['provider_id']);

    $output = $instance->chat($input, $default['model_id'], [self::CALL_TAG]);
    $normalized = $output->getNormalized();

    // A streamed response is not a ChatMessage (ChatOutput.php:71); nothing
    // here requests streaming, so treat it as a failure.
    if (!$normalized instanceof ChatMessage) {
      return AiGatewayResult::fail(
        'drupal/ai returned a streamed response to a non-streamed request.',
        $default['provider_id'],
      );
    }

    $text = $normalized->getText();

    return $text === ''
      ? AiGatewayResult::fail(
          'Empty response from AI provider.',
          $default['provider_id'],
      )
      : AiGatewayResult::ok($text, $default['provider_id']);
  }

  /**
   * Attaches a local image file to a chat message.
   *
   * @param \Drupal\ai\OperationType\Chat\ChatMessage $message
   *   The message to attach to.
   * @param string $imagePath
   *   Absolute local path to the image.
   *
   * @throws \RuntimeException
   *   When the file is missing or unreadable. Thrown, not dropped: a prompt
   *   that quietly loses its image returns a plausible wrong answer.
   */
  private function attachImage(ChatMessage $message, string $imagePath): void {
    if (!is_file($imagePath)) {
      throw new \RuntimeException('AI image not found at the supplied path.');
    }

    // Under Drupal's error handler a read warning surfaces as a thrown Error,
    // so the FALSE check below is not enough on its own.
    try {
      $binary = file_get_contents($imagePath);
    }
    catch (\Throwable $e) {
      $this->logger->error('AI image could not be read: @message', [
        '@message' => $e->getMessage(),
      ]);

      throw new \RuntimeException('AI image could not be read.', 0, $e);
    }

    if ($binary === FALSE) {
      throw new \RuntimeException('AI image could not be read.');
    }

    $mimeType = mime_content_type($imagePath);
    $message->setImageFromBinary(
      $binary,
      $mimeType === FALSE ? 'image/png' : $mimeType,
    );
  }

  /**
   * The drupal/ai chat provider and model, when one is genuinely configured.
   *
   * Not `AiProviderPluginManager::getSetProvider()`: it indexes
   * `$default_provider['provider_id']` (AiProviderPluginManager.php:441) on a
   * value that is NULL when nothing is configured (:155-156).
   *
   * @return array{provider_id: string, model_id: string}|null
   *   The provider and model, or NULL when drupal/ai cannot answer.
   */
  private function drupalAiDefault(): ?array {
    if (!$this->providerManager
      ->hasProvidersForOperationType(self::OPERATION_TYPE, TRUE)) {
      return NULL;
    }

    $default = $this->providerManager
      ->getDefaultProviderForOperationType(self::OPERATION_TYPE);

    if (!is_array($default)) {
      return NULL;
    }

    $providerId = $default['provider_id'] ?? NULL;
    $modelId = $default['model_id'] ?? NULL;

    if (!is_string($providerId) || $providerId === ''
      || !is_string($modelId) || $modelId === '') {
      return NULL;
    }

    // APEX's own key offered to drupal/ai (ApexGatewayProvider) is not a
    // drupal/ai provider for APEX: routing to it would send the call back
    // here, without end. APEX's calls go to apex_ai_gateway directly.
    if ($providerId === ApexGatewayProvider::PLUGIN_ID) {
      return NULL;
    }

    return ['provider_id' => $providerId, 'model_id' => $modelId];
  }

  /**
   * The first configured chat model of a drupal/ai provider, or NULL.
   *
   * Read through drupal/ai's own `provider__model` option list and parser.
   *
   * @param string $provider
   *   A drupal/ai provider plugin id.
   *
   * @return string|null
   *   The model id, or NULL when the provider has no configured chat model.
   */
  private function configuredChatModel(string $provider): ?string {
    $options = $this->providerManager
      ->getSimpleProviderModelOptions(self::OPERATION_TYPE, FALSE);
    foreach (array_keys($options) as $option) {
      if (is_string($option) && str_starts_with($option, $provider . '__')) {
        $model = $this->providerManager->getModelNameFromSimpleOption($option);
        return $model !== '' ? $model : NULL;
      }
    }

    return NULL;
  }

  /**
   * The drupal/ai chat providers that are set up, as id => label.
   *
   * @return array<string, string>
   *   Provider id => human-readable label. Empty when drupal/ai has none.
   */
  private function drupalAiProviders(): array {
    $labels = [];

    $definitions = $this->providerManager
      ->getProvidersForOperationType(self::OPERATION_TYPE, TRUE);

    foreach ($definitions as $id => $definition) {
      // APEX's own key, offered to drupal/ai: already listed by $inner.
      if (!is_string($id) || !is_array($definition) || $id === ApexGatewayProvider::PLUGIN_ID) {
        continue;
      }
      $label = $definition['label'] ?? $id;
      $labels[$id] = is_scalar($label) || $label instanceof \Stringable
        ? (string) $label
        : $id;
    }

    return $labels;
  }

}
