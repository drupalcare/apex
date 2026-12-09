<?php

declare(strict_types=1);

namespace Drupal\apex_ai_gateway\Service\Key;

/**
 * Interface for API key management.
 *
 * Handles retrieval of API keys from the Key module for AI providers.
 *
 * @package Drupal\apex_ai_gateway\Service\Key
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface ApiKeyManagerInterface {

  /**
   * The Claude AI provider constant.
   */
  public const PROVIDER_CLAUDE = 'claude';

  /**
   * The OpenAI provider constant.
   */
  public const PROVIDER_OPENAI = 'openai';

  /**
   * Gets the API key for a specific provider.
   *
   * @param string $provider
   *   The provider ID ('claude' or 'openai').
   *
   * @return string|null
   *   The API key, or NULL if not configured.
   */
  public function getApiKey(string $provider): ?string;

  /**
   * Checks if the Key module is available.
   *
   * @return bool
   *   TRUE if Key module is available, FALSE otherwise.
   */
  public function isKeyModuleAvailable(): bool;

  /**
   * Checks if a specific provider has an API key configured.
   *
   * @param string $provider
   *   The provider ID ('claude' or 'openai').
   *
   * @return bool
   *   TRUE if the provider has an API key configured, FALSE otherwise.
   */
  public function isProviderConfigured(string $provider): bool;

  /**
   * Gets all available (configured) providers.
   *
   * @return array<string, string>
   *   Provider id => vendor name, for the providers that have a usable key.
   *   Empty when none is configured.
   */
  public function getAvailableProviders(): array;

  /**
   * Gets the reason why a provider is unavailable.
   *
   * @param string $provider
   *   The provider ID.
   *
   * @return string|null
   *   The error message, or NULL if provider is available.
   */
  public function getUnavailabilityReason(string $provider): ?string;

}
