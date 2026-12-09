<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_width\Unit\Schema;

use Drupal\apex_width\ApexWidthDefaults;
use Drupal\apex_width\Service\Width\WidthCalculatorInterface;
use Drupal\Component\Serialization\Yaml;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Guards against default-value drift between schema and the canonical owner.
 *
 * ApexWidthDefaults is the single source of truth for every width/spacing
 * setting default. This test decodes the config schema and asserts each
 * `default_value` matches the corresponding constant, so a future edit to one
 * place without the other fails CI.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(ApexWidthDefaults::class)]
#[Group('apex_width')]
final class SchemaDefaultsDriftTest extends UnitTestCase {

  /**
   * Maps each schema setting key to its canonical owner constant value.
   *
   * @return array<string, array{0: string, 1: float|string}>
   *   Test cases keyed by setting name: [schema key, expected default].
   */
  public static function schemaDefaultProvider(): array {
    return [
      'global_value' => [
        'width__global_value',
        ApexWidthDefaults::GLOBAL_VALUE,
      ],
      'global_unit' => [
        'width__global_unit',
        ApexWidthDefaults::GLOBAL_UNIT,
      ],
      'region_padding_block_value' => [
        'width__region_padding_block_value',
        ApexWidthDefaults::REGION_PADDING_BLOCK_VALUE,
      ],
      'region_padding_block_unit' => [
        'width__region_padding_block_unit',
        ApexWidthDefaults::SPACING_UNIT,
      ],
      'region_padding_inline_value' => [
        'width__region_padding_inline_value',
        ApexWidthDefaults::REGION_PADDING_INLINE_VALUE,
      ],
      'region_padding_inline_unit' => [
        'width__region_padding_inline_unit',
        ApexWidthDefaults::SPACING_UNIT,
      ],
      'container_gap_value' => [
        'width__container_gap_value',
        ApexWidthDefaults::CONTAINER_GAP_VALUE,
      ],
      'container_gap_unit' => [
        'width__container_gap_unit',
        ApexWidthDefaults::SPACING_UNIT,
      ],
    ];
  }

  /**
   * Asserts a schema default matches the canonical owner constant.
   *
   * @param string $key
   *   The schema mapping key.
   * @param float|string $expected
   *   The canonical default from ApexWidthDefaults.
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
   * Every padding-off default in the schema matches the owner's list.
   *
   * Both halves, inline and block, follow the same list, and every region
   * carries both, so neither half can be dropped alone.
   */
  public function testPaddingOffDefaultsMatchOwner(): void {
    $mapping = $this->schemaMapping();
    $seen = 0;
    foreach ($mapping as $key => $definition) {
      if (!is_string($key) || !preg_match('/^width__(.+)_padding_(inline|block)_off_on$/', $key, $m)) {
        continue;
      }
      $seen++;
      $other = $m[2] === 'inline' ? 'block' : 'inline';
      $this->assertArrayHasKey("width__{$m[1]}_padding_{$other}_off_on", $mapping, "{$key} has no {$other} twin.");
      $this->assertSame(
        ApexWidthDefaults::paddingOffByDefault($m[1]),
        (bool) ($definition['default_value'] ?? FALSE),
        "Default drift for {$key}.",
      );
    }
    $this->assertSame(54, $seen, 'Every region carries an inline and a block padding-off key.');
    $this->assertTrue(ApexWidthDefaults::paddingOffByDefault('nav_primary'));
  }

  /**
   * Maps each bounded schema key to the owning dimension-field category.
   *
   * @return array<string, array{0: string, 1: string}>
   *   Test cases: [schema key, ApexWidthDefaults::PX_RANGES category].
   */
  public static function schemaRangeProvider(): array {
    return [
      'global_value' => ['width__global_value', 'width'],
      'region_padding_block_value' => [
        'width__region_padding_block_value',
        'spacing',
      ],
      'region_padding_inline_value' => [
        'width__region_padding_inline_value',
        'spacing',
      ],
      'container_gap_value' => ['width__container_gap_value', 'spacing'],
    ];
  }

  /**
   * Asserts a schema Range matches the px bounds the module owns.
   *
   * The form is not the only door into these settings: config can arrive by
   * import, and then the schema constraint is the only gate it passes. So the
   * schema has to state the same limit the form enforces, or one of the two
   * silently stops meaning anything.
   *
   * @param string $key
   *   The schema mapping key.
   * @param string $category
   *   The ApexWidthDefaults::PX_RANGES category owning the bounds.
   */
  #[DataProvider('schemaRangeProvider')]
  public function testSchemaRangeMatchesOwner(string $key, string $category): void {
    $mapping = $this->schemaMapping();
    $this->assertArrayHasKey($key, $mapping, "Schema is missing key {$key}.");

    $this->assertRangeMatchesCategory($mapping[$key], $category, $key);
  }

  /**
   * The per-content-type width entity is bounded by the same owner.
   */
  public function testTypeWidthEntitySchemaRangeMatchesOwner(): void {
    $path = dirname(__DIR__, 4) . '/config/schema/apex_width.schema.yml';
    $decoded = Yaml::decode((string) file_get_contents($path));
    $mapping = $decoded['apex_width.type_width.*']['mapping'] ?? [];

    $this->assertArrayHasKey('value', $mapping);
    $this->assertRangeMatchesCategory(
      $mapping['value'],
      'content_type_width',
      'apex_width.type_width.*:value',
    );
  }

  /**
   * Every category derives its rem bounds, so a unit flip cannot lose value.
   */
  public function testRemBoundsDeriveFromThePxBounds(): void {
    foreach (array_keys(ApexWidthDefaults::PX_RANGES) as $category) {
      $range = ApexWidthDefaults::dimensionRange($category);
      $bounds = ApexWidthDefaults::PX_RANGES[$category];

      $this->assertSame($bounds['min'], $range->minPx, "min px drift for {$category}.");
      $this->assertSame($bounds['max'], $range->maxPx, "max px drift for {$category}.");

      if ($bounds['max'] === NULL) {
        // An unbounded category must stay unbounded in BOTH units: a rem cap
        // derived from a NULL px cap would be 0 and would clamp the field to
        // nothing the moment a site builder switched the unit.
        $this->assertNull(
          $range->maxRem,
          "The unbounded category {$category} grew a rem cap.",
        );
        $this->assertSame(INF, $range->maxFor('rem'));
        $this->assertSame(INF, $range->maxFor('px'));
      }
      else {
        $this->assertSame(
          (float) $bounds['max'] / $range->rootPx,
          $range->maxRem,
          "The rem cap for {$category} is not the px cap expressed in rem.",
        );
      }

      $this->assertNotNull(
        $range->stepRem,
        "The {$category} field has no rem step, so its arrow keys jump by 1rem.",
      );
    }
  }

  /**
   * The two width categories are unbounded above, by decision.
   *
   * Pinned so that re-adding a ceiling is a deliberate act with a red test in
   * front of it, rather than a plausible-looking "tighten the range" edit. The
   * caps that used to live here (2560 in the form, 3840 in the schema) were
   * leftovers of the select-list era, and 2560 was already below a 5K display.
   */
  public function testWidthCategoriesDeclareNoCeiling(): void {
    foreach (['width', 'content_type_width'] as $category) {
      $this->assertNull(
        ApexWidthDefaults::PX_RANGES[$category]['max'],
        "The {$category} field regained an upper bound.",
      );
    }

    // Spacing is a real layout limit and is expected to keep its ceiling.
    $this->assertSame(200, ApexWidthDefaults::PX_RANGES['spacing']['max']);
  }

  /**
   * Asserts one schema entry's Range equals a category's px bounds.
   *
   * @param array<string, mixed> $definition
   *   The decoded schema entry for a single key.
   * @param string $category
   *   The ApexWidthDefaults::PX_RANGES category owning the bounds.
   * @param string $label
   *   A human-readable key name for failure messages.
   */
  private function assertRangeMatchesCategory(
    array $definition,
    string $category,
    string $label,
  ): void {
    $range = $definition['constraints']['Range'] ?? NULL;
    $this->assertIsArray($range, "Schema key {$label} declares no Range.");

    $bounds = ApexWidthDefaults::PX_RANGES[$category];
    $this->assertSame($bounds['min'], $range['min'] ?? NULL, "Range min drift for {$label}.");
    $this->assertSame($bounds['max'], $range['max'] ?? NULL, "Range max drift for {$label}.");
  }

  /**
   * The WidthCalculator interface constants must resolve to the owner.
   */
  public function testCalculatorInterfaceConstantsResolveToOwner(): void {
    $this->assertSame(
      ApexWidthDefaults::GLOBAL_VALUE,
      WidthCalculatorInterface::DEFAULT_WIDTH_VALUE,
    );
    $this->assertSame(
      ApexWidthDefaults::GLOBAL_UNIT,
      WidthCalculatorInterface::DEFAULT_WIDTH_UNIT,
    );
  }

  /**
   * Decodes the config schema mapping for apex_theme.settings.
   *
   * @return array<string, array<string, mixed>>
   *   The schema mapping keyed by setting name.
   */
  private function schemaMapping(): array {
    $path = dirname(__DIR__, 4)
      . '/config/schema/apex_width.schema.yml';
    $decoded = Yaml::decode((string) file_get_contents($path));

    return $decoded['apex_apex_width.theme_settings']['mapping'] ?? [];
  }

}
