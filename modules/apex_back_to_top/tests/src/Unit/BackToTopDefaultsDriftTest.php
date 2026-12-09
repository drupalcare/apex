<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_back_to_top\Unit;

use Drupal\apex_back_to_top\BackToTopDefaults;
use Drupal\Component\Serialization\Yaml;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Guards the single-source-of-truth contract for back-to-top defaults.
 *
 * The config schema YAML cannot reference PHP, so this test asserts every
 * schema default_value equals the matching BackToTopDefaults constant. If any
 * copy drifts (schema, form, service, or SDC all derive from the constant),
 * this fails.
 *
 * @package Drupal\apex_back_to_top
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(BackToTopDefaults::class)]
#[Group('apex_back_to_top')]
#[Group('apex')]
final class BackToTopDefaultsDriftTest extends UnitTestCase {

  /**
   * Returns the schema mapping decoded from the config schema YAML.
   *
   * @return array<string, array<string, mixed>>
   *   The apex_theme.settings mapping keyed by config key.
   */
  private function schemaMapping(): array {
    $path = dirname(__DIR__, 3)
      . '/config/schema/apex_back_to_top.schema.yml';
    $decoded = Yaml::decode((string) file_get_contents($path));
    $mapping = $decoded['apex_apex_back_to_top.theme_settings']['mapping'] ?? [];
    self::assertIsArray($mapping);

    return $mapping;
  }

  /**
   * Every canonical constant matches its schema default_value.
   */
  public function testSchemaMatchesDefaults(): void {
    $mapping = $this->schemaMapping();

    foreach (BackToTopDefaults::SCHEMA_DEFAULTS as $key => $expected) {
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
          . 'BackToTopDefaults.',
          $key,
        ),
      );
    }
  }

  /**
   * Every schema key with a non-null default is owned by the constants map.
   */
  public function testEveryDefaultedSchemaKeyIsOwned(): void {
    $mapping = $this->schemaMapping();

    foreach ($mapping as $key => $definition) {
      if (!is_array($definition)
        || !array_key_exists('default_value', $definition)
        || $definition['default_value'] === NULL) {
        continue;
      }
      self::assertArrayHasKey(
        $key,
        BackToTopDefaults::SCHEMA_DEFAULTS,
        sprintf(
          'Schema key "%s" declares a default_value but is not owned by '
          . 'BackToTopDefaults::SCHEMA_DEFAULTS.',
          $key,
        ),
      );
    }
  }

}
