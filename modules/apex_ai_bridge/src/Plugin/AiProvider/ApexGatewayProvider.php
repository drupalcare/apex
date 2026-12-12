<?php

declare(strict_types=1);

namespace Drupal\apex_ai_bridge\Plugin\AiProvider;

use Drupal\ai\Attribute\AiProvider;
use Drupal\ai\Base\AiProviderClientBase;
use Drupal\ai\OperationType\Chat\ChatInput;
use Drupal\ai\OperationType\Chat\ChatInterface;
use Drupal\ai\OperationType\Chat\ChatMessage;
use Drupal\ai\OperationType\Chat\ChatOutput;
use Drupal\apex_ai_gateway\Service\Gateway\AiGatewayInterface;
use Drupal\Component\Serialization\Json;
use Drupal\Core\Config\ImmutableConfig;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Offers APEX's own AI key to every drupal/ai consumer, as a chat provider.
 *
 * The other direction from DrupalAiGateway: that decorator lets APEX's
 * features run on a drupal/ai provider; this provider lets any module that
 * talks to drupal/ai (Paragraphs Bundles AI, for example) run on the key and
 * model set in apex_ai_gateway. Nothing changes until a site chooses
 * "APEX AI Gateway" as a drupal/ai default.
 *
 * NO LOOP. Once chosen as the chat default, DrupalAiGateway would otherwise
 * see a configured drupal/ai provider and send APEX's calls here, and this
 * provider would send them back. DrupalAiGateway therefore treats this
 * provider as "no drupal/ai provider" (PLUGIN_ID), so APEX's calls go to
 * apex_ai_gateway's own providers directly, and so do the ones made here.
 *
 * The gateway takes one system prompt and one user prompt and returns text.
 * A structured-output schema is passed as an instruction, and a reply
 * wrapped in a Markdown code fence is unwrapped.
 *
 * @package Drupal\apex_ai_bridge\Plugin\AiProvider
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[AiProvider(
  id: self::PLUGIN_ID,
  label: new TranslatableMarkup('APEX AI Gateway'),
)]
final class ApexGatewayProvider extends AiProviderClientBase implements ChatInterface {

  use StringTranslationTrait;

  /**
   * The plugin id DrupalAiGateway must never route APEX's calls to.
   */
  public const PLUGIN_ID = 'apex_ai_gateway';

  /**
   * The one model id: whichever model apex_ai_gateway is set to use.
   */
  public const MODEL_ID = 'gateway_default';

  /**
   * Whether isUsable() is already asking the gateway, further up the stack.
   */
  private static bool $asking = FALSE;

  /**
   * The APEX gateway, as decorated by DrupalAiGateway.
   */
  private AiGatewayInterface $gateway;

  /**
   * {@inheritdoc}
   *
   * @param \Symfony\Component\DependencyInjection\ContainerInterface $container
   *   The service container.
   * @param array<string, mixed> $configuration
   *   The plugin configuration.
   * @param string $plugin_id
   *   The plugin id.
   * @param mixed $plugin_definition
   *   The plugin definition.
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition) {
    $instance = parent::create($container, $configuration, $plugin_id, $plugin_definition);
    $instance->gateway = $container->get('apex_ai_gateway.gateway');
    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  public function getConfig(): ImmutableConfig {
    return $this->configFactory->get('apex_ai_gateway.settings');
  }

  /**
   * {@inheritdoc}
   *
   * @return array<string, mixed>
   *   Always empty: there is no remote API to describe.
   */
  public function getApiDefinition(): array {
    return [];
  }

  /**
   * {@inheritdoc}
   *
   * @param string $model_id
   *   The model id.
   * @param array<string, mixed> $generalConfig
   *   The general configuration, unused.
   *
   * @return array<string, mixed>
   *   Always empty: the model is set in apex_ai_gateway.
   */
  public function getModelSettings(string $model_id, array $generalConfig = []): array {
    return [];
  }

  /**
   * {@inheritdoc}
   *
   * @param string|null $operation_type
   *   The operation type, or NULL for any.
   * @param array<int, mixed> $capabilities
   *   The required capabilities, unused.
   *
   * @return array<string, string>
   *   Model labels keyed by model id.
   */
  public function getConfiguredModels(?string $operation_type = NULL, array $capabilities = []): array {
    if ($operation_type !== NULL && $operation_type !== 'chat') {
      return [];
    }
    return [self::MODEL_ID => (string) $this->t('The model set in APEX AI settings')];
  }

  /**
   * {@inheritdoc}
   *
   * @param string|null $operation_type
   *   The operation type, or NULL for any.
   * @param array<int, mixed> $capabilities
   *   The required capabilities, unused.
   */
  public function isUsable(?string $operation_type = NULL, array $capabilities = []): bool {
    if ($operation_type !== NULL && $operation_type !== 'chat') {
      return FALSE;
    }
    // drupal/ai asks every provider this, and the decorated gateway asks
    // drupal/ai: inside that nested question this provider says no, so the
    // answer comes from apex_ai_gateway's own key and the asking ends.
    if (self::$asking) {
      return FALSE;
    }
    self::$asking = TRUE;
    try {
      return $this->gateway->isAvailable(NULL);
    }
    finally {
      self::$asking = FALSE;
    }
  }

  /**
   * {@inheritdoc}
   */
  public function getSupportedOperationTypes(): array {
    return ['chat'];
  }

  /**
   * {@inheritdoc}
   *
   * The key lives in apex_ai_gateway's settings, through the Key module; this
   * provider is never handed one.
   */
  public function setAuthentication(mixed $authentication): void {}

  /**
   * {@inheritdoc}
   */
  public function getMaxInputTokens(string $model_id): int {
    return 100000;
  }

  /**
   * {@inheritdoc}
   */
  public function getMaxOutputTokens(string $model_id): int {
    return 4096;
  }

  /**
   * {@inheritdoc}
   *
   * @param array<int|string, mixed>|string|\Drupal\ai\OperationType\Chat\ChatInput $input
   *   The chat array, string or ChatInput.
   * @param string $model_id
   *   The model id.
   * @param array<int|string, mixed> $tags
   *   Extra tags to set.
   */
  public function chat(array|string|ChatInput $input, string $model_id, array $tags = []): ChatOutput {
    $system = '';
    $user = '';
    if ($input instanceof ChatInput) {
      $system = $input->getSystemPrompt();
      $schema = $input->getChatStructuredJsonSchema();
      if ($schema !== []) {
        $system .= ($system === '' ? '' : "\n\n")
          . 'Answer with one JSON object only, no other text, matching this JSON schema: '
          . Json::encode($schema['schema'] ?? $schema['json_schema'] ?? $schema);
      }
      $parts = [];
      foreach ($input->getMessages() as $message) {
        $parts[] = count($input->getMessages()) > 1
          ? $message->getRole() . ': ' . $message->getText()
          : $message->getText();
      }
      $user = implode("\n\n", $parts);
    }
    elseif (is_string($input)) {
      $user = $input;
    }
    else {
      $user = implode("\n\n", array_map('strval', array_filter($input, 'is_scalar')));
    }
    if ($this->chatSystemRole !== '' && $system === '') {
      $system = $this->chatSystemRole;
    }

    // NULL provider: apex_ai_gateway's own default. DrupalAiGateway hands
    // it to apex_ai_gateway because this provider counts as none (no loop).
    $result = $this->gateway->generate($system, $user, NULL, NULL);
    if (!$result->success) {
      // The provider's error text is for the log only (DrupalAiGateway keeps
      // it out of responses too); a drupal/ai consumer may show the exception
      // message to an editor.
      $this->loggerFactory->get('apex_ai_bridge')->error('The APEX AI gateway could not answer: @error', [
        '@error' => $result->error ?? 'no detail',
      ]);
      throw new \RuntimeException('The APEX AI gateway could not answer.');
    }
    return new ChatOutput(new ChatMessage('assistant', self::unfence($result->text)), $result->text, []);
  }

  /**
   * The reply without a Markdown code fence around it.
   *
   * @param string $text
   *   The model's reply.
   *
   * @return string
   *   The text inside a ```json … ``` (or plain ```) fence, else the reply.
   */
  public static function unfence(string $text): string {
    $trimmed = trim($text);
    if (preg_match('/^```[a-zA-Z]*\s*\n(.*)\n```$/s', $trimmed, $match) === 1) {
      return trim($match[1]);
    }
    return $trimmed;
  }

}
