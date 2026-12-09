<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_typography\Unit\Schema;

use Drupal\apex\Service\FluidScale\FluidScaleCalculatorInterface;
use Drupal\apex_typography\ApexTypographyDefaults;
use Drupal\Component\Serialization\Yaml;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Guards against default-value drift between schema and the canonical owner.
 *
 * ApexTypographyDefaults is the single source of truth for every typography
 * setting default. This test decodes the config schema and asserts each
 * `default_value` matches the corresponding constant, so a future edit to one
 * place without the other fails CI.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(ApexTypographyDefaults::class)]
#[Group('apex_typography')]
final class SchemaDefaultsDriftTest extends UnitTestCase {

  /**
   * Maps each schema setting key to its canonical owner constant value.
   *
   * @return array<string, array{0: string, 1: float|string}>
   *   Test cases keyed by setting name: [schema key, expected default].
   */
  public static function schemaDefaultProvider(): array {
    return [
      'base_size_value' => [
        'typography__base_size_value',
        ApexTypographyDefaults::GLOBAL_FONT_SIZE,
      ],
      'base_size_unit' => [
        'typography__base_size_unit',
        ApexTypographyDefaults::SIZE_UNIT,
      ],
      'line_height' => [
        'typography__line_height',
        ApexTypographyDefaults::LINE_HEIGHT,
      ],
      'site_name_font_size_sm' => [
        'typography__site_name_font_size_sm',
        ApexTypographyDefaults::SITE_NAME_SM,
      ],
      'site_name_font_size_lg' => [
        'typography__site_name_font_size_lg',
        ApexTypographyDefaults::SITE_NAME_LG,
      ],
      'site_name_unit' => [
        'typography__site_name_unit',
        ApexTypographyDefaults::SIZE_UNIT,
      ],
      'title_font_size_sm' => [
        'typography__title_font_size_sm',
        ApexTypographyDefaults::TITLE_SM,
      ],
      'title_font_size_lg' => [
        'typography__title_font_size_lg',
        ApexTypographyDefaults::TITLE_LG,
      ],
      'title_unit' => [
        'typography__title_unit',
        ApexTypographyDefaults::SIZE_UNIT,
      ],
      'date_format' => [
        'typography__date_format',
        ApexTypographyDefaults::DATE_FORMAT,
      ],
    ];
  }

  /**
   * Asserts a schema default matches the canonical owner constant.
   *
   * @param string $key
   *   The schema mapping key.
   * @param float|string $expected
   *   The canonical default from ApexTypographyDefaults.
   */
  #[DataProvider('schemaDefaultProvider')]
  public function testSchemaDefaultMatchesOwner(string $key, float|string $expected): void {
    $mapping = $this->schemaMapping();
    $this->assertArrayHasKey($key, $mapping, "Schema is missing key {$key}.");
    $this->assertArrayHasKey('default_value', $mapping[$key], "Schema key {$key} has no default_value.");

    $actual = $mapping[$key]['default_value'];
    if (is_string($expected)) {
      $this->assertSame($expected, $actual, "Default drift for {$key}.");
    }
    else {
      $this->assertSame((float) $expected, (float) $actual, "Default drift for {$key}.");
    }
  }

  /**
   * Asserts a schema Range matches the bounds the form and clamp use.
   *
   * The form renders each field against ApexTypographyDefaults and the render
   * path clamps against it, but config can arrive by import, where the schema
   * Range is the only gate. If the two disagree, an imported value the form
   * would refuse is accepted and then silently clamped at render — or worse,
   * accepted and emitted. This pins them together.
   *
   * @param string $key
   *   The schema mapping key.
   * @param float $min
   *   The minimum from the canonical owner.
   * @param float $max
   *   The maximum from the canonical owner.
   */
  #[DataProvider('schemaRangeProvider')]
  public function testSchemaRangeMatchesOwner(string $key, float $min, float $max): void {
    $mapping = $this->schemaMapping();
    $this->assertArrayHasKey($key, $mapping, "Schema is missing key {$key}.");

    $range = $mapping[$key]['constraints']['Range'] ?? NULL;
    $this->assertIsArray($range, "Schema key {$key} declares no Range.");
    $this->assertSame($min, (float) $range['min'], "Range min drift for {$key}.");
    $this->assertSame($max, (float) $range['max'], "Range max drift for {$key}.");
  }

  /**
   * The rem reference size, from the same constant the form uses.
   */
  private const ROOT = FluidScaleCalculatorInterface::ROOT_FONT_SIZE;

  /**
   * Maps each bounded schema key to the bounds ONE Range must carry.
   *
   * NOT the px bounds, and this pin said so until 2026-09-05. Every key
   * here is a px/rem dimension field whose unit lives in a sibling key, and
   * config schema cannot vary a constraint by a sibling's value - so the
   * single Range has to be the UNION of both units: the rem floor
   * (minPx / ROOT_FONT_SIZE, exactly as DimensionFieldRange::fromPx()
   * derives it) at the bottom, the px ceiling at the top.
   *
   * Pinning the px minimum here is what kept the defect in place: it made
   * every legal rem value schema-invalid and graded that as correct.
   * Inverted rather than deleted - the relationship is real, the mapping
   * was wrong.
   *
   * @return array<string, array{0: string, 1: float, 2: float}>
   *   Test cases: [schema key, expected min, expected max].
   */
  public static function schemaRangeProvider(): array {
    $base = ApexTypographyDefaults::PX_RANGES['base'];
    $heading = ApexTypographyDefaults::PX_RANGES['heading'];

    return [
      'base_size_value' => [
        'typography__base_size_value',
        (float) $base['min'] / self::ROOT,
        (float) $base['max'],
      ],
      'site_name_font_size_sm' => [
        'typography__site_name_font_size_sm',
        (float) $heading['min'] / self::ROOT,
        (float) $heading['max'],
      ],
      'site_name_font_size_lg' => [
        'typography__site_name_font_size_lg',
        (float) $heading['min'] / self::ROOT,
        (float) $heading['max'],
      ],
      'title_font_size_sm' => [
        'typography__title_font_size_sm',
        (float) $heading['min'] / self::ROOT,
        (float) $heading['max'],
      ],
      'title_font_size_lg' => [
        'typography__title_font_size_lg',
        (float) $heading['min'] / self::ROOT,
        (float) $heading['max'],
      ],
      'line_height' => [
        'typography__line_height',
        ApexTypographyDefaults::LINE_HEIGHT_MIN,
        ApexTypographyDefaults::LINE_HEIGHT_MAX,
      ],
    ];
  }

  /**
   * Decodes the config schema mapping for apex_theme.settings.
   *
   * @return array<string, array<string, mixed>>
   *   The schema mapping keyed by setting name.
   */
  private function schemaMapping(): array {
    $path = dirname(__DIR__, 4)
      . '/config/schema/apex_typography.schema.yml';
    $decoded = Yaml::decode((string) file_get_contents($path));

    return $decoded['apex_apex_typography.theme_settings']['mapping'] ?? [];
  }

}
