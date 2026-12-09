<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_typography\Unit;

use Drupal\apex\Service\FluidScale\FluidScaleCalculatorInterface;
use Drupal\apex_typography\ApexTypographyDefaults;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * Every font-size schema Range admits all legal values of BOTH units.
 *
 * THE DEFECT THIS CLOSES, measured 2026-09-05. Each font-size setting is a
 * px/rem dimension field: a companion `*_unit` key offers both units, so a
 * site may legitimately store either. Every one of the five carried a flat
 * `Range` whose minimum was the PX bound, and the rem range sits entirely
 * below it - 0.5 .. 2.0 against a px floor of 8.
 *
 * **So every legal rem value was schema-invalid.** `dd.local` stores the
 * base-size default 1.0 with unit `rem` and was permanently invalid; the
 * violation surfaced from `config.typed`->validate() on the live settings,
 * not from any gate.
 *
 * WHY ONE RANGE HAS TO SPAN BOTH. Drupal's config schema cannot vary a
 * constraint by a sibling key's value, so the Range must be the UNION: the
 * rem minimum at the bottom, the px maximum at the top. Sibling px/rem keys
 * elsewhere in the suite already do this - `apex_overlay_search` is the
 * clearest at `Range(6.25, 2000)`, a rem min beside a px max.
 *
 * WHAT THIS PINS, and why it is derived rather than literal. The key set
 * comes from `ApexTypographyDefaults::FIELD_CATEGORIES` and the bounds from
 * `FluidScaleCalculatorInterface`'s constants, computed exactly as
 * `DimensionFieldRange::fromPx()` computes them - minRem is minPx / rootPx.
 * A change to a constant, or a new font-size setting, therefore fails HERE
 * rather than silently invalidating a stored value. No literal bound appears
 * in any assertion.
 *
 * Rule 29 says the bound must be read for the STORED unit. This is the schema
 * layer of that rule, which was the one layer not doing it.
 */
#[Group('apex_typography')]
final class FontSizeRangeSpansBothUnitsTest extends TestCase {

  /**
   * The schema file that declares the constraints.
   */
  private const SCHEMA = __DIR__
    . '/../../../config/schema/apex_typography.schema.yml';

  /**
   * The bounds category a schema key belongs to, or NULL if it is not one.
   *
   * A key qualifies when its name begins with one of the base names in
   * FIELD_CATEGORIES, which is what makes `typography__line_height` - a
   * bounded key with no unit sibling - correctly absent.
   *
   * @param string $key
   *   The schema key.
   *
   * @return string|null
   *   The category name, or NULL when the key is not a font size.
   */
  private static function categoryFor(string $key): ?string {
    foreach (ApexTypographyDefaults::FIELD_CATEGORIES as $base => $cat) {
      if (str_starts_with($key, $base)) {
        return $cat;
      }
    }

    return NULL;
  }

  /**
   * Every font-size schema key, mapped to its declared Range.
   *
   * @return array<string, array<string, int|float>>
   *   Keyed by schema key; the value is the Range constraint.
   */
  private static function fontSizeRanges(): array {
    $parsed = Yaml::parseFile(self::SCHEMA);
    $found = [];

    $iterator = new \RecursiveIteratorIterator(
      new \RecursiveArrayIterator($parsed),
      \RecursiveIteratorIterator::SELF_FIRST,
    );

    foreach ($iterator as $key => $value) {
      if (!is_string($key) || !is_array($value)) {
        continue;
      }
      $range = $value['constraints']['Range'] ?? NULL;
      if (is_array($range) && self::categoryFor($key) !== NULL) {
        $found[$key] = $range;
      }
    }

    return $found;
  }

  /**
   * Supplies each font-size key with the bounds its category demands.
   *
   * @return array<string, array{0: string, 1: float, 2: float}>
   *   Test cases: [schema key, expected min, expected max].
   */
  public static function fontSizeKeyProvider(): array {
    $root = FluidScaleCalculatorInterface::ROOT_FONT_SIZE;
    $cases = [];

    foreach (array_keys(self::fontSizeRanges()) as $key) {
      $category = (string) self::categoryFor($key);
      $bounds = ApexTypographyDefaults::PX_RANGES[$category];
      $cases[$key] = [
        $key,
        // The rem floor: the smallest value either unit can express.
        (float) $bounds['min'] / $root,
        // The px ceiling: the largest.
        (float) $bounds['max'],
      ];
    }

    return $cases;
  }

  /**
   * The control: the scan finds every font-size key it is meant to grade.
   *
   * Without this a renamed key, a moved file or a broken parse would make
   * every assertion below vacuous rather than red - the failure this project
   * keeps meeting, where a scan that reads nothing looks like a clean result.
   */
  public function testTheScanFindsEveryFontSizeKey(): void {
    $found = self::fontSizeRanges();

    self::assertNotEmpty($found, 'The schema scan found no font-size keys.');
    self::assertArrayNotHasKey(
      'typography__line_height',
      $found,
      'line_height has no unit sibling and must not be graded here.',
    );

    // One key per bounds category at minimum, and each category represented.
    $categories = array_unique(array_map(
      static fn (string $k): string => (string) self::categoryFor($k),
      array_keys($found),
    ));
    sort($categories);
    $expected = array_values(array_unique(
      array_values(ApexTypographyDefaults::FIELD_CATEGORIES)
    ));
    sort($expected);
    self::assertSame(
      $expected,
      $categories,
      'A whole bounds category went ungraded, so the scan is aimed wrong.',
    );
  }

  /**
   * The minimum is the REM bound, so no rem value is ever rejected.
   *
   * @param string $key
   *   The schema key.
   * @param float $min
   *   The expected minimum.
   * @param float $max
   *   The expected maximum, unused here.
   */
  #[DataProvider('fontSizeKeyProvider')]
  public function testTheMinimumIsTheRemBound(
    string $key,
    float $min,
    float $max,
  ): void {
    $actual = self::fontSizeRanges()[$key]['min'];

    self::assertEqualsWithDelta($min, $actual, 0.0001, sprintf(
      "%s: the Range minimum must be the REM bound (%s), not the px one.\n"
      . 'This key allows both units, so one flat Range has to admit both. A '
      . 'px minimum forbids every legal rem value and makes any rem-storing '
      . 'site permanently schema-invalid.',
      $key,
      $min,
    ));
  }

  /**
   * The maximum is the PX bound, so no px value is ever rejected.
   *
   * @param string $key
   *   The schema key.
   * @param float $min
   *   The expected minimum, unused here.
   * @param float $max
   *   The expected maximum.
   */
  #[DataProvider('fontSizeKeyProvider')]
  public function testTheMaximumIsThePxBound(
    string $key,
    float $min,
    float $max,
  ): void {
    self::assertEqualsWithDelta(
      $max,
      self::fontSizeRanges()[$key]['max'],
      0.0001,
      $key . ': the Range maximum must be the px bound, the larger of the two.',
    );
  }

  /**
   * Every value the field can legally hold passes the declared Range.
   *
   * The two tests above pin the endpoints; this states the property they
   * exist to guarantee, so a future change that satisfies both literally but
   * breaks the intent still fails.
   *
   * @param string $key
   *   The schema key.
   * @param float $min
   *   The expected minimum, unused here.
   * @param float $max
   *   The expected maximum, unused here.
   */
  #[DataProvider('fontSizeKeyProvider')]
  public function testEveryLegalValueOfEitherUnitPasses(
    string $key,
    float $min,
    float $max,
  ): void {
    $range = self::fontSizeRanges()[$key];
    $category = (string) self::categoryFor($key);
    $bounds = ApexTypographyDefaults::PX_RANGES[$category];
    $root = FluidScaleCalculatorInterface::ROOT_FONT_SIZE;

    $legal = [
      'px minimum' => (float) $bounds['min'],
      'px maximum' => (float) $bounds['max'],
      'rem minimum' => (float) $bounds['min'] / $root,
      'rem maximum' => (float) $bounds['max'] / $root,
      'rem default' => 1.0,
    ];

    $rejected = [];
    foreach ($legal as $label => $value) {
      if ($value < $range['min'] || $value > $range['max']) {
        $rejected[] = sprintf('%s (%s)', $label, $value);
      }
    }

    self::assertSame([], $rejected, sprintf(
      "%s: the declared Range(%s, %s) rejects %d value(s) the field may "
      . "legally hold:\n  %s",
      $key,
      $range['min'],
      $range['max'],
      count($rejected),
      implode("\n  ", $rejected),
    ));
  }

}
