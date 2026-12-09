<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_layout\Traits;

use Drupal\Component\Serialization\Yaml;

/**
 * Reads apex_layout's own config schema, for tests that assert against it.
 *
 * The drift, form and render tests all need the declared default and `Choice`
 * list of each setting from `config/schema/apex_layout.schema.yml`. The reader
 * lives here so a renamed top-level key breaks one file, not three.
 *
 * It does not itself fail on a setting without a `default_value`; it reports
 * them and lets the caller decide. The list is empty while the schema is
 * healthy, and `LayoutSettingsFormTest` goes red naming the key if one is
 * stripped.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
trait LayoutSchemaTrait {

  /**
   * The module's config schema mapping, decoded.
   *
   * @return array<string, array<string, mixed>>
   *   Every mapped setting, keyed by its `layout__*` name.
   */
  protected function layoutSchema(): array {
    $file = dirname(__DIR__, 3)
      . '/config/schema/apex_layout.schema.yml';
    $schema = Yaml::decode((string) file_get_contents($file));
    $mapping = $schema[(string) array_key_first($schema)]['mapping'] ?? [];
    self::assertNotEmpty($mapping, 'The schema defines no mapping.');

    return $mapping;
  }

  /**
   * Every declared default, keyed by setting name.
   *
   * Settings that declare no `default_value` are absent from the result rather
   * than present as NULL, so a caller cannot mistake "undeclared" for
   * "defaults to nothing".
   *
   * @return array<string, mixed>
   *   The `default_value` of each setting that declares one.
   */
  protected function layoutSchemaDefaults(): array {
    $defaults = [];
    foreach ($this->layoutSchema() as $key => $definition) {
      if (array_key_exists('default_value', $definition)) {
        $defaults[$key] = $definition['default_value'];
      }
    }
    self::assertNotEmpty($defaults, 'The schema declares no defaults.');

    return $defaults;
  }

  /**
   * The settings that declare no default at all.
   *
   * Expected to be empty; a reader rather than an assertion so the caller
   * frames the failure.
   *
   * @return list<string>
   *   Setting names, in schema order.
   */
  protected function layoutSchemaKeysWithoutDefault(): array {
    $keys = [];
    foreach ($this->layoutSchema() as $key => $definition) {
      if (!array_key_exists('default_value', $definition)) {
        $keys[] = (string) $key;
      }
    }

    return $keys;
  }

  /**
   * Every declared `Choice` constraint, keyed by setting name.
   *
   * @return array<string, list<string>>
   *   The allowed values of each constrained setting.
   */
  protected function layoutSchemaChoices(): array {
    $choices = [];
    foreach ($this->layoutSchema() as $key => $definition) {
      $choice = $definition['constraints']['Choice']['choices'] ?? NULL;
      if (is_array($choice)) {
        $choices[$key] = array_values($choice);
      }
    }
    self::assertNotEmpty($choices, 'The schema declares no choices.');

    return $choices;
  }

  /**
   * Every declared `Range` constraint, keyed by setting name.
   *
   * @return array<string, array{min: int, max: int}>
   *   The bounds of each ranged setting. Empty when the schema declares none.
   */
  protected function layoutSchemaRanges(): array {
    $ranges = [];
    foreach ($this->layoutSchema() as $key => $definition) {
      $range = $definition['constraints']['Range'] ?? NULL;
      if (is_array($range)) {
        $ranges[(string) $key] = [
          'min' => (int) $range['min'],
          'max' => (int) $range['max'],
        ];
      }
    }

    return $ranges;
  }

}
