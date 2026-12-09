<?php

declare(strict_types=1);

namespace Drupal\apex_ai_gateway;

use Drupal\apex_ai_gateway\Service\Key\ApiKeyManagerInterface;

/**
 * Canonical default values for AI provider and model settings.
 *
 * Single source of truth: the installed config, the AiSettingsForm
 * #default_value fallbacks, the provider config fallbacks and ModelCatalog's
 * offline list all resolve to the constants declared here. Installed config is
 * YAML and cannot reference PHP, so AiDefaultsDriftTest asserts each installed
 * value equals the matching constant.
 *
 * @package Drupal\apex_ai_gateway
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class AiDefaults {

  /**
   * Default AI provider.
   */
  public const PROVIDER = ApiKeyManagerInterface::PROVIDER_CLAUDE;

  /**
   * Default Claude model identifier.
   *
   * The cheapest band Claude serves: calls are billed to the site owner, so the
   * default is the low-cost option.
   */
  public const CLAUDE_MODEL = 'claude-haiku-4-5';

  /**
   * Default OpenAI model identifier.
   *
   * The cheapest band OpenAI serves; see ModelTier for the `luna` marker.
   */
  public const OPENAI_MODEL = 'gpt-5.6-luna';

  /**
   * The models offered when a vendor cannot be asked for its own list.
   *
   * Deliberately short: an offline stand-in, not a mirror of either catalog.
   *
   * Each provider's list must contain that provider's default, otherwise a
   * keyless install flags its own default as retired. AiDefaultsDriftTest
   * pins that.
   *
   * @var array<string, list<string>>
   */
  public const FALLBACK_MODELS = [
    ApiKeyManagerInterface::PROVIDER_CLAUDE => [
      'claude-opus-5',
      'claude-sonnet-5',
      'claude-haiku-4-5',
    ],
    ApiKeyManagerInterface::PROVIDER_OPENAI => [
      'gpt-5.6-sol',
      'gpt-5.6-terra',
      'gpt-5.6-luna',
    ],
  ];

  /**
   * Maps each provider id to its default model constant.
   *
   * The drift test iterates this map, so a third provider added later is
   * covered without touching the test.
   *
   * @var array<string, string>
   */
  public const DEFAULT_MODELS = [
    ApiKeyManagerInterface::PROVIDER_CLAUDE => self::CLAUDE_MODEL,
    ApiKeyManagerInterface::PROVIDER_OPENAI => self::OPENAI_MODEL,
  ];

  /**
   * Seconds to wait for a provider response, before clamping.
   *
   * Generous: a long completion legitimately takes minutes.
   */
  public const REQUEST_TIMEOUT = 180;

  /**
   * Seconds to wait for the TCP connection itself.
   */
  public const CONNECT_TIMEOUT = 30;

  /**
   * The request timeout, clamped so PHP cannot die before the client gives up.
   *
   * Calls run in synchronous requests and stock PHP has
   * `max_execution_time = 30`, so an unclamped 180-second timeout is
   * unreachable: PHP would die before the caller's error path
   * (`SchemeAiController::respond()`) could log and answer. A limit of 0 means
   * unlimited, where the full timeout applies.
   *
   * @return int
   *   Seconds, at least 5 and never more than REQUEST_TIMEOUT.
   */
  public static function requestTimeout(): int {
    $limit = (int) ini_get('max_execution_time');

    if ($limit <= 0) {
      return self::REQUEST_TIMEOUT;
    }

    // Leave a margin so the client aborts and the error path runs while PHP
    // still has time to render the response.
    return max(5, min(self::REQUEST_TIMEOUT, $limit - 5));
  }

  /**
   * Maps each installed config key to its canonical default value.
   *
   * The drift test iterates this map.
   *
   * @var array<string, string>
   */
  public const INSTALL_DEFAULTS = [
    'ai_provider' => self::PROVIDER,
    'claude_model' => self::CLAUDE_MODEL,
    'openai_model' => self::OPENAI_MODEL,
  ];

}
