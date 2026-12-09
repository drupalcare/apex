<?php

declare(strict_types=1);

namespace Drupal\apex_ai_gateway\Service\Key;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Logger\LoggerChannelInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;

/**
 * Provides API key management for AI providers.
 *
 * GetUnavailabilityReason() is shown to site owners (apex_schemes'
 * SchemeAiController returns it in a 503 JSON body), so the service translates.
 * The string translation service is injected by a setter call in services.yml.
 *
 * @package Drupal\apex_ai_gateway\Service\Key
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class ApiKeyManager implements ApiKeyManagerInterface {

  use StringTranslationTrait;

  /**
   * Constructs an ApiKeyManager service.
   *
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   The config factory.
   * @param \Drupal\Core\Logger\LoggerChannelInterface $logger
   *   The logger.
   * @param object|null $keyRepository
   *   The key repository service (optional). Typed as
   *   object to avoid compile-time dependency on the
   *   optional key module.
   */
  public function __construct(
    private readonly ConfigFactoryInterface $configFactory,
    private readonly LoggerChannelInterface $logger,
    private readonly ?object $keyRepository = NULL,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function getApiKey(string $provider): ?string {
    if ($this->keyRepository === NULL) {
      return NULL;
    }

    $config = $this->configFactory->get('apex_ai_gateway.settings');
    $keyId = match ($provider) {
      self::PROVIDER_CLAUDE => $config->get('claude_api_key'),
      self::PROVIDER_OPENAI => $config->get('openai_api_key'),
      default => NULL,
    };

    if (empty($keyId)) {
      return NULL;
    }

    try {
      if (!method_exists($this->keyRepository, 'getKey')) {
        return NULL;
      }
      $key = $this->keyRepository->getKey($keyId);
      if ($key) {
        $value = $key->getKeyValue();
        return !empty($value) ? trim($value) : NULL;
      }
    }
    catch (\Exception $e) {
      $this->logger->error('Failed to retrieve API key for @provider: @message', [
        '@provider' => $provider,
        '@message' => $e->getMessage(),
      ]);
    }

    return NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function isKeyModuleAvailable(): bool {
    return $this->keyRepository !== NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function isProviderConfigured(string $provider): bool {
    return $this->getApiKey($provider) !== NULL;
  }

  /**
   * {@inheritdoc}
   *
   * @return array<string, string>
   *   Provider id => vendor name.
   */
  public function getAvailableProviders(): array {
    $providers = [];

    // Vendor names are proper nouns, deliberately not run through t().
    if ($this->isProviderConfigured(self::PROVIDER_CLAUDE)) {
      $providers[self::PROVIDER_CLAUDE] = 'Claude';
    }

    if ($this->isProviderConfigured(self::PROVIDER_OPENAI)) {
      $providers[self::PROVIDER_OPENAI] = 'OpenAI';
    }

    return $providers;
  }

  /**
   * {@inheritdoc}
   */
  public function getUnavailabilityReason(string $provider): ?string {
    if (!$this->isKeyModuleAvailable()) {
      return (string) $this->t('The Key module is required for API key storage. Install and enable it, then add your API key.');
    }

    if (!$this->isProviderConfigured($provider)) {
      $providerName = match ($provider) {
        self::PROVIDER_CLAUDE => 'Claude',
        self::PROVIDER_OPENAI => 'OpenAI',
        default => $provider,
      };

      return (string) $this->t('No API key is configured for @provider. Add one in the APEX AI settings.', [
        '@provider' => $providerName,
      ]);
    }

    return NULL;
  }

}
