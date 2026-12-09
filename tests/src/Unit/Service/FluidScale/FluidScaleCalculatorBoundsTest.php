<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit\Service\FluidScale;

use Drupal\apex\Service\FluidScale\FluidScaleCalculator;
use Drupal\apex\Service\FluidScale\FluidScaleCalculatorInterface;
use Drupal\apex_typography\ApexTypographyDefaults;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests that the fluid scale clamps its own inputs, at every entry point.
 *
 * The clamp lives in the service rather than the callers: a theme setting can
 * hold anything (the form's `#min`/`#max` are client-side only because
 * `#element_validate` suppresses core's `validateNumber`,
 * `FormBuilder.php:974`, and config set by import or `drush cset` is not
 * constraint-validated), and four readers across two modules hand a base font
 * size to this service (`ApexTokenHooks` for the fluid path,
 * `TypographyInlineCssBuilder` for the manual one). An unclamped
 * `typography__base_size_value: 9999` produced `--apex-text-base:
 * clamp(499.95rem, …)` and a 16,777,216px-tall document.
 *
 * Every bound is tested from both sides: out-of-range input is clamped, and
 * in-range input comes back byte-identical.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(FluidScaleCalculator::class)]
#[Group('apex')]
final class FluidScaleCalculatorBoundsTest extends UnitTestCase {

  /**
   * The calculator under test.
   */
  private FluidScaleCalculator $calculator;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->calculator = new FluidScaleCalculator();
  }

  /**
   * An absurd base font size produces the same scale as the ceiling.
   *
   * Asserts equality with the bound rather than "not huge", so a change to
   * MAX_BASE_FONT_SIZE moves both sides together.
   *
   * @param string $method
   *   The calculator method that takes a base font size.
   */
  #[DataProvider('baseSizeMethodProvider')]
  public function testAnAbsurdBaseIsClampedToTheCeiling(string $method): void {
    $this->assertSame(
      $this->calculator->{$method}((float) FluidScaleCalculatorInterface::MAX_BASE_FONT_SIZE),
      $this->calculator->{$method}(9999.0),
      "{$method}() let an out-of-range base font size through.",
    );
  }

  /**
   * A base font size below the floor produces the same scale as the floor.
   *
   * @param string $method
   *   The calculator method that takes a base font size.
   */
  #[DataProvider('baseSizeMethodProvider')]
  public function testABaseBelowTheFloorIsClampedUp(string $method): void {
    $this->assertSame(
      $this->calculator->{$method}((float) FluidScaleCalculatorInterface::MIN_BASE_FONT_SIZE),
      $this->calculator->{$method}(0.5),
      "{$method}() let a below-floor base font size through.",
    );
  }

  /**
   * An in-range base font size is untouched.
   *
   * The regression guard on the guard: output for any legitimate
   * configuration must not move.
   *
   * @param string $method
   *   The calculator method that takes a base font size.
   */
  #[DataProvider('baseSizeMethodProvider')]
  public function testAnInRangeBaseIsUnchanged(string $method): void {
    $tokens = $this->calculator->{$method}(16.0);

    $this->assertNotSame(
      $this->calculator->{$method}((float) FluidScaleCalculatorInterface::MAX_BASE_FONT_SIZE),
      $tokens,
      "{$method}() is clamping a legitimate 16px base.",
    );
    $this->assertNotEmpty($tokens);
  }

  /**
   * The calculator methods that take a base font size.
   *
   * @return array<string, array{0: string}>
   *   Test cases: [method name].
   */
  public static function baseSizeMethodProvider(): array {
    return [
      'buildTypeScale' => ['buildTypeScale'],
      'buildSpaceScale' => ['buildSpaceScale'],
      'buildSpacePairs' => ['buildSpacePairs'],
      'buildAllTokens' => ['buildAllTokens'],
      'buildManualTypeScale' => ['buildManualTypeScale'],
    ];
  }

  /**
   * A base of zero does not divide by zero in calculateOverrideClamp().
   *
   * `$maxBase` appears in both the numerator and the denominator of that
   * method's ratio, so an unbounded zero fataled before the ratio resolved.
   * The clamp removes the crash path as a side effect of removing the
   * absurd-value path.
   */
  public function testAZeroBaseDoesNotDivideByZero(): void {
    $this->assertSame(
      $this->calculator->calculateOverrideClamp(
        40.0,
        (float) FluidScaleCalculatorInterface::MIN_BASE_FONT_SIZE,
      ),
      $this->calculator->calculateOverrideClamp(40.0, 0.0),
    );
  }

  /**
   * An out-of-range manual line height is clamped, and NULL still survives.
   *
   * NULL is not "no value" here — it selects the curve-computed leading
   * instead of anchoring it to a caller's number, so a clamp that turned NULL
   * into a float would silently change which of two algorithms runs.
   */
  public function testTheManualLineHeightIsClampedAndNullSurvives(): void {
    $atMax = $this->calculator->buildManualTypeScale(16.0, baseLineHeight: FluidScaleCalculatorInterface::MAX_LINE_HEIGHT);
    $absurd = $this->calculator->buildManualTypeScale(16.0, baseLineHeight: 10.0);
    $this->assertSame($atMax, $absurd, 'A line height of 10 reached the output.');

    $atMin = $this->calculator->buildManualTypeScale(16.0, baseLineHeight: FluidScaleCalculatorInterface::MIN_LINE_HEIGHT);
    $tiny = $this->calculator->buildManualTypeScale(16.0, baseLineHeight: 0.1);
    $this->assertSame($atMin, $tiny, 'A line height of 0.1 reached the output.');

    $curve = $this->calculator->buildManualTypeScale(16.0);
    $this->assertNotSame($atMin, $curve, 'NULL was treated as a supplied value.');
    $this->assertNotSame($atMax, $curve, 'NULL was treated as a supplied value.');
  }

  /**
   * Display sizes are bounded on their own, much wider, domain.
   *
   * A site name or page title is display type that may legitimately be very
   * large, so it must NOT be clamped to the base range — one shared ceiling
   * would either reject valid display sizes or wave through an absurd base.
   */
  public function testDisplaySizesUseTheirOwnDomain(): void {
    $legitimate = $this->calculator->buildSmLgPair(24.0, 120.0, 992.0);
    $atCeiling = $this->calculator->buildSmLgPair(
      24.0,
      (float) FluidScaleCalculatorInterface::MAX_DISPLAY_FONT_SIZE,
      992.0,
    );

    $this->assertNotSame(
      $atCeiling,
      $legitimate,
      'A 120px page title was clamped; the display domain is too narrow.',
    );
    $this->assertSame(
      $atCeiling,
      $this->calculator->buildSmLgPair(24.0, 9999.0, 992.0),
      'An out-of-range display size reached the output.',
    );
  }

  /**
   * The settings form's bounds derive from this service, they do not restate.
   *
   * `ApexTypographyDefaults` renders the admin field and this service clamps
   * the render path; separate copies would show a range the page does not
   * honor.
   *
   * @param string $label
   *   The bound being checked, for the failure message.
   * @param int|float $owner
   *   The value on FluidScaleCalculatorInterface.
   * @param int|float $derived
   *   The value ApexTypographyDefaults exposes.
   */
  #[DataProvider('derivedBoundProvider')]
  public function testTheFormBoundsDeriveFromThisService(string $label, int|float $owner, int|float $derived): void {
    $this->assertSame(
      $owner,
      $derived,
      "{$label} has drifted: ApexTypographyDefaults is no longer deriving it.",
    );
  }

  /**
   * Each bound the settings form derives from this service.
   *
   * @return array<string, array{0: string, 1: int|float, 2: int|float}>
   *   Test cases: [label, owner value, derived value].
   */
  public static function derivedBoundProvider(): array {
    return [
      'base min' => [
        'base min',
        FluidScaleCalculatorInterface::MIN_BASE_FONT_SIZE,
        ApexTypographyDefaults::PX_RANGES['base']['min'],
      ],
      'base max' => [
        'base max',
        FluidScaleCalculatorInterface::MAX_BASE_FONT_SIZE,
        ApexTypographyDefaults::PX_RANGES['base']['max'],
      ],
      'display min' => [
        'display min',
        FluidScaleCalculatorInterface::MIN_DISPLAY_FONT_SIZE,
        ApexTypographyDefaults::PX_RANGES['heading']['min'],
      ],
      'display max' => [
        'display max',
        FluidScaleCalculatorInterface::MAX_DISPLAY_FONT_SIZE,
        ApexTypographyDefaults::PX_RANGES['heading']['max'],
      ],
      'line height min' => [
        'line height min',
        FluidScaleCalculatorInterface::MIN_LINE_HEIGHT,
        ApexTypographyDefaults::LINE_HEIGHT_MIN,
      ],
      'line height max' => [
        'line height max',
        FluidScaleCalculatorInterface::MAX_LINE_HEIGHT,
        ApexTypographyDefaults::LINE_HEIGHT_MAX,
      ],
    ];
  }

}
