<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_off_canvas\Traits;

use Drupal\Component\Serialization\Yaml;

/**
 * Reads apex_off_canvas's own config schema, for tests that assert against it.
 *
 * Three test classes need the same facts out of
 * `config/schema/apex_off_canvas.schema.yml`: the declared default of each
 * setting, the `Range` of each number, and the `Choice` list of the select.
 * Each asserts a different copy against the schema: the Unit test the
 * `OffCanvasConfigInterface` constants, the form test the browser's
 * `#default_value` / `#min` / `#max` / `#options`, and the render test the CSS
 * custom properties on the page.
 *
 * The reader lives here so the way the schema is parsed is single-sourced: a
 * schema restructure breaks one file and cannot leave a test silently reading
 * an empty array.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
trait OffCanvasSchemaTrait {

  /**
   * The module's config schema mapping, decoded.
   *
   * @return array<string, array<string, mixed>>
   *   Every mapped setting, keyed by its `off_canvas__*` name.
   */
  protected function offCanvasSchema(): array {
    $file = dirname(__DIR__, 3)
      . '/config/schema/apex_off_canvas.schema.yml';
    $schema = Yaml::decode((string) file_get_contents($file));
    $mapping = $schema[(string) array_key_first($schema)]['mapping'] ?? [];
    self::assertNotEmpty($mapping, 'The schema defines no mapping.');

    return $mapping;
  }

  /**
   * Every declared default, keyed by setting name.
   *
   * A missing `default_value` is a failure rather than a NULL: a key that
   * stopped declaring one would make every drift assertion a no-op.
   *
   * @return array<string, mixed>
   *   The `default_value` of each mapped setting.
   */
  protected function offCanvasSchemaDefaults(): array {
    $defaults = [];
    foreach ($this->offCanvasSchema() as $key => $definition) {
      self::assertArrayHasKey(
        'default_value',
        $definition,
        sprintf('%s declares no default.', $key),
      );
      $defaults[$key] = $definition['default_value'];
    }

    return $defaults;
  }

  /**
   * Every declared `Range` constraint, keyed by setting name.
   *
   * @return array<string, array{min: int, max: int}>
   *   The bounds of each ranged setting.
   */
  protected function offCanvasSchemaRanges(): array {
    $ranges = [];
    foreach ($this->offCanvasSchema() as $key => $definition) {
      $range = $definition['constraints']['Range'] ?? NULL;
      if (is_array($range)) {
        $ranges[$key] = [
          'min' => (int) $range['min'],
          'max' => (int) $range['max'],
        ];
      }
    }
    self::assertNotEmpty($ranges, 'The schema declares no ranges.');

    return $ranges;
  }

  /**
   * Every declared `Choice` constraint, keyed by setting name.
   *
   * @return array<string, list<string>>
   *   The allowed values of each constrained setting.
   */
  protected function offCanvasSchemaChoices(): array {
    $choices = [];
    foreach ($this->offCanvasSchema() as $key => $definition) {
      $choice = $definition['constraints']['Choice']['choices'] ?? NULL;
      if (is_array($choice)) {
        $choices[$key] = array_values($choice);
      }
    }
    self::assertNotEmpty($choices, 'The schema declares no choices.');

    return $choices;
  }

}
