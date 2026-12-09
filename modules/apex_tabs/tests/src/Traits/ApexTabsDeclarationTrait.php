<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_tabs\Traits;

use Drupal\Component\Serialization\Yaml;

/**
 * Reads the two YAML files apex_tabs declares its vocabulary in.
 *
 * The module's three settings are strings whose legal values are written in
 * the schema's `Choice` constraints, the `#options` the event subscriber
 * builds and one library per style in the `.libraries.yml` the theme's
 * template attaches by name. `ApexTabsDefaults` owns them and
 * `ApexTabsVocabularyDriftTest` pins the schema and libraries file to it; this
 * trait lets both Functional classes read the two static copies without
 * duplicating the parsing.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
trait ApexTabsDeclarationTrait {

  /**
   * The mapping apex_tabs's config schema declares.
   *
   * @return array<string, array<string, mixed>>
   *   Setting name => schema definition.
   */
  protected function tabsSchema(): array {
    $schema = Yaml::decode(
      (string) file_get_contents($this->tabsModulePath() . '/config/schema/apex_tabs.schema.yml')
    );
    $mapping = $schema[(string) array_key_first($schema)]['mapping'] ?? [];
    $this->assertNotEmpty($mapping, 'apex_tabs declares no schema mapping.');

    return $mapping;
  }

  /**
   * The values the schema allows for one setting.
   *
   * @param string $key
   *   The setting name.
   *
   * @return list<string>
   *   The allowed values, in declaration order.
   */
  protected function tabsSchemaChoices(string $key): array {
    $schema = $this->tabsSchema();
    $this->assertArrayHasKey($key, $schema);

    $choices = $schema[$key]['constraints']['Choice']['choices'] ?? [];
    $this->assertNotEmpty(
      $choices,
      sprintf('%s declares no Choice constraint.', $key),
    );

    return array_values($choices);
  }

  /**
   * The value the schema declares as one setting's default.
   *
   * @param string $key
   *   The setting name.
   *
   * @return string
   *   The declared default.
   */
  protected function tabsSchemaDefault(string $key): string {
    $schema = $this->tabsSchema();
    $this->assertArrayHasKey($key, $schema);
    $this->assertArrayHasKey(
      'default_value',
      $schema[$key],
      sprintf('%s declares no schema default.', $key),
    );

    return (string) $schema[$key]['default_value'];
  }

  /**
   * The libraries apex_tabs ships, by name.
   *
   * @return list<string>
   *   Library names, as `attach_library()` would address them.
   */
  protected function tabsLibraryNames(): array {
    $libraries = Yaml::decode(
      (string) file_get_contents($this->tabsModulePath() . '/apex_tabs.libraries.yml')
    );
    $this->assertNotEmpty($libraries);

    return array_keys($libraries);
  }

  /**
   * The libraries that exist because a *style* exists.
   *
   * `base` is the shared foundation every style depends on and `align` is the
   * alignment modifier; neither is addressable as a style, so neither belongs
   * in the comparison against the form's `#options`.
   *
   * @return list<string>
   *   Style library names.
   */
  protected function tabsStyleLibraryNames(): array {
    return array_values(
      array_diff($this->tabsLibraryNames(), ['base', 'align'])
    );
  }

  /**
   * The absolute path to the apex_tabs module directory.
   *
   * @return string
   *   The module root.
   */
  private function tabsModulePath(): string {
    return dirname(__DIR__, 3);
  }

}
