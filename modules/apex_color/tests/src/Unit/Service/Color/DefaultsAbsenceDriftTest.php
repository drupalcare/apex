<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_color\Unit\Service\Color;

use Drupal\apex_color\Service\Color\ColorAttributeProviderInterface;
use Drupal\apex_color\Service\Color\ColorFieldDefinitionProviderInterface;
use Drupal\Component\Serialization\Yaml;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Pins the deliberate ABSENCE of color defaults in apex_color.
 *
 * Unset means omit: a module writing its own constant for an unset
 * attribute makes the theme's declaration unreachable and gives one fact two
 * owners in the render path. Three places agree and a `defaults:` block would
 * contradict them:
 *
 * - `ColorOptimizer::collectColors()`, which decides what reaches CSS, skips
 *   an empty value and omits a region with nothing set.
 * - `apex_theme/css/base/apex-variables-regions.css:80-102` derives thirteen
 *   of the fifteen variables from two seeds.
 * - `apex_schemes`' `SchemeColorGenerator` owns the two seeds.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_color')]
final class DefaultsAbsenceDriftTest extends TestCase {

  /**
   * Path to the shipped install YAML.
   */
  private const YAML = __DIR__ . '/../../../../../config/install/apex_color.fields.yml';

  /**
   * Path to the config schema.
   */
  private const SCHEMA = __DIR__ . '/../../../../../config/schema/apex_color.schema.yml';

  /**
   * The install YAML declares no `defaults` block.
   */
  public function testInstallYamlDeclaresNoDefaults(): void {
    $path = realpath(self::YAML);
    self::assertIsString($path, 'Install YAML not found at ' . self::YAML);

    $data = Yaml::decode((string) file_get_contents($path));
    self::assertIsArray($data);

    // Control: the keys that DO belong are present, so a parse failure
    // cannot pass this test by returning nothing.
    foreach (['fields', 'fields_by_category', 'category_legend'] as $key) {
      self::assertArrayHasKey(
        $key,
        $data,
        "Expected key '$key' is missing — the YAML did not parse as "
        . 'expected, so the absence assertion below proves nothing.',
      );
    }

    self::assertArrayNotHasKey(
      'defaults',
      $data,
      'apex_color.fields.yml grew a `defaults:` block back. An unset '
      . 'color attribute is OMITTED (rule 34) — ColorOptimizer is '
      . 'sparse, and apex_theme derives 13 of the 15 from 2 seeds. '
      . 'Read the note in that file before adding one.',
    );
  }

  /**
   * The config schema declares no `defaults` mapping.
   */
  public function testSchemaDeclaresNoDefaults(): void {
    $path = realpath(self::SCHEMA);
    self::assertIsString($path, 'Schema not found at ' . self::SCHEMA);

    $data = Yaml::decode((string) file_get_contents($path));
    self::assertIsArray($data);
    self::assertArrayHasKey('apex_color.fields', $data);

    $mapping = $data['apex_color.fields']['mapping'] ?? NULL;
    self::assertIsArray($mapping);

    // Control, as above: the real keys must be there.
    self::assertArrayHasKey('fields', $mapping);
    self::assertArrayHasKey('category_legend', $mapping);

    self::assertArrayNotHasKey(
      'defaults',
      $mapping,
      'The schema grew a `defaults` mapping back. Config schema is a '
      . 'contract: declaring the key invites a site to store one.',
    );
  }

  /**
   * Neither provider offers a defaults accessor any more.
   */
  public function testNoProviderExposesDefaults(): void {
    $fieldMethods = get_class_methods(
      ColorFieldDefinitionProviderInterface::class,
    );
    $attrMethods = get_class_methods(ColorAttributeProviderInterface::class);

    // Control: a method that must exist, so a bad reflection read
    // cannot pass by returning an empty list.
    self::assertContains('getCategoryLegend', $fieldMethods);
    self::assertContains('getAttributeKeys', $attrMethods);

    self::assertNotContains(
      'getDefaultValues',
      $fieldMethods,
      'ColorFieldDefinitionProviderInterface grew getDefaultValues() '
      . 'back. It read a config key with no runtime caller.',
    );
    self::assertNotContains(
      'getAllDefaults',
      $attrMethods,
      'ColorAttributeProviderInterface grew getAllDefaults() back. It '
      . 'returned 15 empty strings into a drupalSettings key that '
      . 'live-editor.js never read.',
    );
  }

}
