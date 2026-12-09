<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_form\Traits;

use Drupal\Component\Serialization\Yaml;

/**
 * Reads apex_form's own config schema, for tests that assert against it.
 *
 * Three test classes need the defaults, `Range` and `Choice` lists from
 * `config/schema/apex_form.schema.yml`. The reader lives here so a schema
 * restructure breaks one file and cannot leave a test silently reading an
 * empty array.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
trait FormSchemaTrait {

  /**
   * The module's schema file, decoded.
   *
   * @return array<string, mixed>
   *   The decoded YAML, keyed by schema type name.
   */
  private function formSchemaFile(): array {
    $file = dirname(__DIR__, 3) . '/config/schema/apex_form.schema.yml';
    $decoded = Yaml::decode((string) file_get_contents($file));
    self::assertNotEmpty($decoded, 'The schema file is empty.');

    return $decoded;
  }

  /**
   * The single schema type this module declares.
   *
   * @return string
   *   The type name, e.g. `apex_apex_form.theme_settings`.
   */
  protected function formSchemaName(): string {
    $decoded = $this->formSchemaFile();
    self::assertCount(1, $decoded, 'The schema declares more than one type.');

    return (string) array_key_first($decoded);
  }

  /**
   * The module's config schema mapping, decoded.
   *
   * @return array<string, array<string, mixed>>
   *   Every mapped setting, keyed by its `form__*` name.
   */
  protected function formSchema(): array {
    $decoded = $this->formSchemaFile();
    $mapping = $decoded[$this->formSchemaName()]['mapping'] ?? [];
    self::assertNotEmpty($mapping, 'The schema defines no mapping.');

    return $mapping;
  }

  /**
   * Every declared default, keyed by setting name.
   *
   * A key with no `default_value` is omitted, not reported as NULL: the four
   * message colors declare an explicit `~` (unset), and collapsing the two
   * would let a deleted `default_value` pass as a deliberate `~`.
   *
   * @return array<string, mixed>
   *   The `default_value` of each mapped setting that declares one.
   */
  protected function formSchemaDefaults(): array {
    $defaults = [];
    foreach ($this->formSchema() as $key => $definition) {
      if (!is_string($key) || !array_key_exists('default_value', $definition)) {
        continue;
      }
      $defaults[$key] = $definition['default_value'];
    }
    self::assertNotEmpty($defaults, 'The schema declares no defaults.');

    return $defaults;
  }

  /**
   * Every declared `Range` constraint, keyed by setting name.
   *
   * @return array<string, array{min: float, max: float}>
   *   The bounds of each ranged setting.
   */
  protected function formSchemaRanges(): array {
    $ranges = [];
    foreach ($this->formSchema() as $key => $definition) {
      if (!is_string($key)) {
        continue;
      }
      $range = $definition['constraints']['Range'] ?? NULL;
      if (is_array($range)) {
        $ranges[$key] = [
          'min' => (float) $range['min'],
          'max' => (float) $range['max'],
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
  protected function formSchemaChoices(): array {
    $choices = [];
    foreach ($this->formSchema() as $key => $definition) {
      if (!is_string($key)) {
        continue;
      }
      $choice = $definition['constraints']['Choice']['choices'] ?? NULL;
      if (is_array($choice)) {
        $choices[$key] = array_values($choice);
      }
    }
    self::assertNotEmpty($choices, 'The schema declares no choices.');

    return $choices;
  }

}
