<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_preloader\Unit;

use Drupal\apex_preloader\PreloaderDefaults;
use Drupal\Component\Serialization\Yaml;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Guards the single-source-of-truth contract for preloader defaults.
 *
 * The config schema YAML cannot reference PHP, so this test asserts every
 * schema default_value equals the matching PreloaderDefaults constant. If any
 * copy drifts (schema, form, service, or SDC all derive from the constant),
 * this fails.
 *
 * @package Drupal\apex_preloader
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(PreloaderDefaults::class)]
#[Group('apex_preloader')]
#[Group('apex')]
final class PreloaderDefaultsDriftTest extends UnitTestCase {

  /**
   * Returns the schema mapping decoded from the config schema YAML.
   *
   * @return array<string, array<string, mixed>>
   *   The apex_theme.settings mapping keyed by config key.
   */
  private function schemaMapping(): array {
    $path = dirname(__DIR__, 3)
      . '/config/schema/apex_preloader.schema.yml';
    $decoded = Yaml::decode((string) file_get_contents($path));
    $mapping = $decoded['apex_apex_preloader.theme_settings']['mapping'] ?? [];
    self::assertIsArray($mapping);

    return $mapping;
  }

  /**
   * Every canonical constant matches its schema default_value.
   */
  public function testSchemaMatchesDefaults(): void {
    $mapping = $this->schemaMapping();

    foreach (PreloaderDefaults::SCHEMA_DEFAULTS as $key => $expected) {
      self::assertArrayHasKey(
        $key,
        $mapping,
        sprintf('Schema is missing key "%s".', $key),
      );
      self::assertArrayHasKey(
        'default_value',
        $mapping[$key],
        sprintf('Schema key "%s" has no default_value.', $key),
      );
      self::assertSame(
        $expected,
        $mapping[$key]['default_value'],
        sprintf(
          'Default drift for "%s": schema default_value does not match '
          . 'PreloaderDefaults.',
          $key,
        ),
      );
    }
  }

  /**
   * Every schema key with a non-null default is owned by the constants map.
   *
   * The nullable preloader__background_image_url (schema `~`) is exempt.
   */
  public function testEveryDefaultedSchemaKeyIsOwned(): void {
    $mapping = $this->schemaMapping();
    $exempt = ['preloader__background_image_url'];

    foreach ($mapping as $key => $definition) {
      if (in_array($key, $exempt, TRUE)) {
        continue;
      }
      if (!is_array($definition)
        || !array_key_exists('default_value', $definition)
        || $definition['default_value'] === NULL) {
        continue;
      }
      self::assertArrayHasKey(
        $key,
        PreloaderDefaults::SCHEMA_DEFAULTS,
        sprintf(
          'Schema key "%s" declares a default_value but is not owned by '
          . 'PreloaderDefaults::SCHEMA_DEFAULTS.',
          $key,
        ),
      );
    }
  }

}
