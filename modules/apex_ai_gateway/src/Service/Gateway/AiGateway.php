<?php

declare(strict_types=1);

namespace Drupal\apex_ai_gateway\Service\Gateway;

use Drupal\apex_ai_gateway\AiDefaults;
use Drupal\apex_ai_gateway\Service\Key\ApiKeyManagerInterface;
use Drupal\apex_ai_gateway\Service\Provider\AiProviderInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Logger\LoggerChannelInterface;

/**
 * The one way out of this module.
 *
 * Holds only what belongs to whoever owns the API key: which provider, whether
 * it is configured, and the result. Domain work (prompts, parsing) lives with
 * its consumer.
 *
 * Prompts are never truncated, since the site owner pays for the call. The call
 * cap lives in the providers behind AiCallLimiterInterface, because consumers
 * such as `apex_builder_ai` inject a provider directly and bypass this gateway.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class AiGateway implements AiGatewayInterface {

  /**
   * Constructs an AiGateway.
   *
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   The config factory.
   * @param \Drupal\Core\Logger\LoggerChannelInterface $logger
   *   The logger.
   * @param \Drupal\apex_ai_gateway\Service\Key\ApiKeyManagerInterface $apiKeyManager
   *   The API key manager.
   * @param \Drupal\apex_ai_gateway\Service\Provider\AiProviderInterface $claudeProvider
   *   The Claude provider.
   * @param \Drupal\apex_ai_gateway\Service\Provider\AiProviderInterface $openAiProvider
   *   The OpenAI provider.
   */
  public function __construct(
    private readonly ConfigFactoryInterface $configFactory,
    private readonly LoggerChannelInterface $logger,
    private readonly ApiKeyManagerInterface $apiKeyManager,
    private readonly AiProviderInterface $claudeProvider,
    private readonly AiProviderInterface $openAiProvider,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function getAvailableProviders(): array {
    return $this->apiKeyManager->getAvailableProviders();
  }

  /**
   * {@inheritdoc}
   */
  public function isAvailable(?string $provider = NULL): bool {
    return $this->apiKeyManager
      ->isProviderConfigured($this->resolveProvider($provider));
  }

  /**
   * {@inheritdoc}
   */
  public function getUnavailabilityReason(?string $provider = NULL): ?string {
    return $this->apiKeyManager
      ->getUnavailabilityReason($this->resolveProvider($provider));
  }

  /**
   * {@inheritdoc}
   */
  public function getDefaultProvider(): string {
    $configured = $this->configFactory
      ->get('apex_ai_gateway.settings')
      ->get('ai_provider');

    return is_string($configured) && $configured !== ''
      ? $configured
      : AiDefaults::PROVIDER;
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
    $providerId = $this->resolveProvider($provider);

    if (!$this->apiKeyManager->isProviderConfigured($providerId)) {
      return AiGatewayResult::fail(
        $this->apiKeyManager->getUnavailabilityReason($providerId)
        ?? 'No API key is configured.',
        $providerId,
      );
    }

    if ($imagePath !== NULL && !is_file($imagePath)) {
      // The absolute server path is kept out of the result, which callers log
      // or display.
      $this->logger->error('AI image not found at the supplied path.');
      return AiGatewayResult::fail('Image file not found.', $providerId);
    }

    try {
      // The call cap and timeouts are enforced inside the provider.
      $client = $this->providerFor($providerId);
      $text = $imagePath === NULL
        ? $client->call($systemPrompt, $userPrompt)
        : $client->callWithImage($systemPrompt, $userPrompt, $imagePath);
    }
    catch (\Exception $e) {
      $this->logger->error('AI request failed: @message', [
        '@message' => $e->getMessage(),
      ]);
      return AiGatewayResult::fail($e->getMessage(), $providerId);
    }

    if ($text === '') {
      return AiGatewayResult::fail(
        'Empty response from AI provider.',
        $providerId,
      );
    }

    return AiGatewayResult::ok($text, $providerId);
  }

  /**
   * Resolves a requested provider id to one this module recognizes.
   *
   * An unknown id falls back to the site default rather than erroring.
   *
   * @param string|null $provider
   *   The requested id, or NULL.
   *
   * @return string
   *   A known provider id.
   */
  private function resolveProvider(?string $provider): string {
    $known = [
      ApiKeyManagerInterface::PROVIDER_CLAUDE,
      ApiKeyManagerInterface::PROVIDER_OPENAI,
    ];

    return $provider !== NULL && in_array($provider, $known, TRUE)
      ? $provider
      : $this->getDefaultProvider();
  }

  /**
   * The client for a provider id.
   *
   * @param string $providerId
   *   A known provider id.
   *
   * @return \Drupal\apex_ai_gateway\Service\Provider\AiProviderInterface
   *   The provider client.
   */
  private function providerFor(string $providerId): AiProviderInterface {
    return match ($providerId) {
      ApiKeyManagerInterface::PROVIDER_OPENAI => $this->openAiProvider,
      default => $this->claudeProvider,
    };
  }

}
