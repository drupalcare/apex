<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_performance\Traits;

use Drupal\Component\Serialization\Yaml;

/**
 * Reads apex_performance's own config schema, for tests that assert against it.
 *
 * Three classes in this module need the same facts out of
 * `config/schema/apex_performance.schema.yml` — the full key list, the declared
 * default of each setting, and the `Choice` list of each select. Each asserts a
 * *different* copy of them: the Unit drift test against `PerformanceDefaults`,
 * the form test against what a browser renders as `#default_value` and
 * `#options`, and the render test against the values that reach the page.
 *
 * The reader lives here rather than three times over so the *way* the schema is
 * parsed is itself single-sourced — a renamed top-level key breaks one file,
 * not three, and cannot leave one test silently reading an empty array and
 * passing green.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
trait PerformanceSchemaTrait {

  /**
   * The module's theme-settings schema mapping, decoded.
   *
   * Addressed by its literal key rather than `array_key_first()`: this file
   * declares a second top-level type for the image-style third-party settings,
   * so "the first key" is not a stable way to reach the theme settings.
   *
   * @return array<string, array<string, mixed>>
   *   Every mapped setting, keyed by its `performance__*` name.
   */
  protected function performanceSchema(): array {
    $file = dirname(__DIR__, 3)
      . '/config/schema/apex_performance.schema.yml';
    $schema = Yaml::decode((string) file_get_contents($file));
    $mapping = $schema['apex_apex_performance.theme_settings']['mapping'] ?? [];
    self::assertNotEmpty($mapping, 'The schema defines no mapping.');

    return $mapping;
  }

  /**
   * Every setting name the schema declares, in schema order.
   *
   * @return list<string>
   *   The `performance__*` keys.
   */
  protected function performanceSchemaKeys(): array {
    return array_map(
      static fn (int|string $key): string => (string) $key,
      array_keys($this->performanceSchema()),
    );
  }

  /**
   * Every declared default, keyed by setting name.
   *
   * Settings that declare no `default_value` are absent from the result rather
   * than present as NULL, so a caller cannot mistake "undeclared" for "defaults
   * to nothing". Every key in this module happens to declare one, and the form
   * test asserts that stays true.
   *
   * @return array<string, mixed>
   *   The `default_value` of each setting that declares one.
   */
  protected function performanceSchemaDefaults(): array {
    $defaults = [];
    foreach ($this->performanceSchema() as $key => $definition) {
      if (array_key_exists('default_value', $definition)) {
        $defaults[(string) $key] = $definition['default_value'];
      }
    }
    self::assertNotEmpty($defaults, 'The schema declares no defaults.');

    return $defaults;
  }

  /**
   * Every declared `Choice` constraint, keyed by setting name.
   *
   * @return array<string, list<string>>
   *   The allowed values of each constrained setting, in schema order.
   */
  protected function performanceSchemaChoices(): array {
    $choices = [];
    foreach ($this->performanceSchema() as $key => $definition) {
      $choice = $definition['constraints']['Choice']['choices'] ?? NULL;
      if (is_array($choice)) {
        $choices[(string) $key] = array_values(array_map(
          static fn (mixed $value): string => (string) $value,
          $choice,
        ));
      }
    }
    self::assertNotEmpty($choices, 'The schema declares no choices.');

    return $choices;
  }

}
