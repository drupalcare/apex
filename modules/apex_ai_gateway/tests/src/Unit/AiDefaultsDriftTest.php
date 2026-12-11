<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_ai_gateway\Unit;

use Drupal\apex_ai_gateway\AiDefaults;
use Drupal\Component\Serialization\Yaml;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Guards the single-source-of-truth contract for AI provider/model defaults.
 *
 * The installed config YAML (config/install/apex_ai_gateway.settings.yml) is
 * the effective default on install and cannot reference PHP, so this test
 * asserts every installed value equals the matching AiDefaults constant. If any
 * copy drifts (installed config, form, provider, or service all derive from the
 * constant), this fails.
 *
 * @package Drupal\apex_ai_gateway
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(AiDefaults::class)]
#[Group('apex_ai_gateway')]
#[Group('apex')]
final class AiDefaultsDriftTest extends UnitTestCase {

  /**
   * Returns the installed config values decoded from the YAML.
   *
   * @return array<string, mixed>
   *   The apex_ai_gateway.settings install values keyed by config key.
   */
  private function installValues(): array {
    $path = dirname(__DIR__, 3)
      . '/config/install/apex_ai_gateway.settings.yml';
    $decoded = Yaml::decode((string) file_get_contents($path));
    self::assertIsArray($decoded);

    return $decoded;
  }

  /**
   * Every provider's default model is one the offline list actually offers.
   *
   * AiSettingsForm::withStoredModel() flags a stored model absent from the
   * catalogue as "(no longer offered)". A keyless install has only the offline
   * list, so a default missing from it would be flagged on first load.
   */
  public function testEveryDefaultModelIsOfferedByTheFallbackList(): void {
    foreach (AiDefaults::DEFAULT_MODELS as $provider => $default) {
      self::assertArrayHasKey(
        $provider,
        AiDefaults::FALLBACK_MODELS,
        sprintf('Provider "%s" has a default model but no offline list.', $provider),
      );
      self::assertContains(
        $default,
        AiDefaults::FALLBACK_MODELS[$provider],
        sprintf(
          'Default model "%s" is absent from the offline list for "%s", so a '
          . 'keyless install flags its own default as no longer offered.',
          $default,
          $provider,
        ),
      );
    }
  }

  /**
   * Every canonical constant matches its installed config value.
   */
  public function testInstallMatchesDefaults(): void {
    $values = $this->installValues();

    foreach (AiDefaults::INSTALL_DEFAULTS as $key => $expected) {
      self::assertArrayHasKey(
        $key,
        $values,
        sprintf('Installed config is missing key "%s".', $key),
      );
      self::assertSame(
        $expected,
        $values[$key],
        sprintf(
          'Default drift for "%s": installed config value does not match '
          . 'AiDefaults.',
          $key,
        ),
      );
    }
  }

}
