<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_layout_builder\Traits;

use Drupal\Component\Serialization\Yaml;
use Drupal\apex_layout_builder\Plugin\Layout\ApexLayoutBase;

/**
 * Reads the two halves of this module's config schema, and the plugin's bounds.
 *
 * The schema declares the three `layout_builder__*col_collapse_breakpoint`
 * theme settings and the per-section `layout_plugin.settings.apex_*` types.
 * Tests read the key names from it, so a renamed schema key breaks a reader
 * instead of leaving two empty arrays compared.
 *
 * The trait also reaches `ApexLayoutBase`'s protected bound constants by
 * reflection, so the drift test in LayoutBuilderSettingsFormTest reads the
 * copies (plugin base, the subscriber's literal `#min`/`#max`, the schema
 * `Range`) rather than re-typing them.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
trait LayoutBuilderSchemaTrait {

  /**
   * The decoded schema file.
   *
   * @return array<string, array<string, mixed>>
   *   Every top-level schema type this module declares, keyed by type name.
   */
  protected function layoutBuilderSchema(): array {
    $file = dirname(__DIR__, 3)
      . '/config/schema/apex_layout_builder.schema.yml';
    $schema = Yaml::decode((string) file_get_contents($file));
    self::assertNotEmpty($schema, 'The schema file declares nothing.');

    return $schema;
  }

  /**
   * The three theme-settings keys, as the schema declares them.
   *
   * @return array<string, array<string, mixed>>
   *   Each `layout_builder__*` key's schema definition.
   */
  protected function themeSettingsSchema(): array {
    $schema = $this->layoutBuilderSchema();
    $mapping = $schema['apex_apex_layout_builder.theme_settings']['mapping']
      ?? [];
    self::assertNotEmpty($mapping, 'The theme-settings schema is empty.');

    return $mapping;
  }

  /**
   * The `Range` constraint of one per-section setting.
   *
   * @param string $key
   *   A key of the `apex_layout_builder.section` mapping.
   *
   * @return array<string, int>
   *   The declared min/max pair.
   */
  protected function sectionRange(string $key): array {
    $schema = $this->layoutBuilderSchema();
    $range = $schema['apex_layout_builder.section']['mapping'][$key]['constraints']['Range'] ?? [];
    self::assertNotEmpty($range, sprintf('%s declares no Range.', $key));

    return $range;
  }

  /**
   * One of ApexLayoutBase's protected bound constants.
   *
   * @param string $name
   *   The constant name.
   *
   * @return int
   *   Its value.
   */
  protected function layoutBaseConstant(string $name): int {
    $reflection = new \ReflectionClass(ApexLayoutBase::class);
    $value = $reflection->getConstant($name);
    self::assertIsInt($value, sprintf('%s is not an int constant.', $name));

    return $value;
  }

}
