<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit\Service\FluidScale;

use Drupal\apex\Service\FluidScale\FluidScaleCalculator;
use Drupal\apex\Service\FluidScale\FluidScaleCalculatorInterface;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Fixed mode steps every heading from the owner's body size.
 *
 * Brief: docs/planning/briefs/TYPOGRAPHY-HEADINGS-FOLLOW-SETTING-BRIEF.md
 * (Amendment 1). Fixed mode writes the owner's size as the body at every
 * width, but sized h1-h6 from the scale's own per-breakpoint base, which grows
 * from base/1.25 at 320px: with a 20px body, h6 was 16px and h5 19.2px on
 * phones, below the body. Now step k = body x ratio^k at each breakpoint's
 * ratio, apex_theme maps h1 = 4xl ... h5 = lg and h6 = base (the body), so
 * every heading is at least the body and they climb strictly from h5 to h1.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(FluidScaleCalculator::class)]
#[Group('apex')]
final class HeadingScaleFollowsBodyTest extends UnitTestCase {

  /**
   * The steps h5..h1 map onto, smallest first (apex-typography-base.css).
   */
  private const HEADING_STEPS = ['lg', 'xl', '2xl', '3xl', '4xl'];

  /**
   * Tolerance in px for rounding to four rem decimals.
   */
  private const EPSILON = 0.01;

  /**
   * Every heading step is above the body and they climb, at every breakpoint.
   *
   * @param float $basePx
   *   The owner's fixed body size.
   */
  #[DataProvider('bodyProvider')]
  public function testEveryHeadingStepClimbsFromTheBody(float $basePx): void {
    foreach ((new FluidScaleCalculator())->buildManualTypeScale($basePx) as $label => $entry) {
      $where = sprintf(' (body %spx, breakpoint %s)', $basePx, $label);
      // h6 is the body itself.
      $previous = $basePx;
      foreach (self::HEADING_STEPS as $step) {
        $this->assertArrayHasKey($step . '_size', $entry, $step . $where);
        $size = self::px((string) $entry[$step . '_size']);
        $this->assertGreaterThan($previous + self::EPSILON, $size, $step . ' climbs' . $where);
        $previous = $size;
      }
    }
  }

  /**
   * Step k is the body times this breakpoint's ratio to the power k.
   *
   * At the narrowest width the ratio is MIN_RATIO and at the widest it is
   * MAX_RATIO, so h1 (4xl) is body x 1.2^5 on phones and body x 1.25^5 at
   * the site width: the same ratios the fluid scale uses.
   *
   * @param float $basePx
   *   The owner's fixed body size.
   */
  #[DataProvider('bodyProvider')]
  public function testStepsAreTheBodyTimesTheRatio(float $basePx): void {
    $scale = (new FluidScaleCalculator())->buildManualTypeScale($basePx, [1400.0]);

    $this->assertEqualsWithDelta(
      $basePx * FluidScaleCalculatorInterface::MIN_RATIO ** 5,
      self::px((string) $scale['base']['4xl_size']),
      self::EPSILON,
    );
    $this->assertEqualsWithDelta(
      $basePx * FluidScaleCalculatorInterface::MAX_RATIO ** 5,
      self::px((string) $scale[1400]['4xl_size']),
      self::EPSILON,
    );
    $this->assertEqualsWithDelta(
      $basePx * FluidScaleCalculatorInterface::MAX_RATIO ** 3,
      self::px((string) $scale[1400]['2xl_size']),
      self::EPSILON,
    );
  }

  /**
   * The body size and heading margin are the owner's size at every width.
   *
   * @param float $basePx
   *   The owner's fixed body size.
   */
  #[DataProvider('bodyProvider')]
  public function testBodyAndMarginAreTheOwnersSize(float $basePx): void {
    foreach ((new FluidScaleCalculator())->buildManualTypeScale($basePx) as $label => $entry) {
      $this->assertEqualsWithDelta($basePx, self::px((string) $entry['body_size']), self::EPSILON, 'body at ' . $label);
      $this->assertEqualsWithDelta($basePx, self::px((string) $entry['h_margin']), self::EPSILON, 'margin at ' . $label);
    }
  }

  /**
   * With no saved line height, the body's is the curve's for the owner's body.
   *
   * Decision A1: one value at every width, not the curve of a per-breakpoint
   * base the page never shows (that gave 1.6 on phones under a 16px body).
   * Control: a saved line height wins at every width.
   *
   * @param float $basePx
   *   The owner's fixed body size.
   */
  #[DataProvider('bodyProvider')]
  public function testBodyLineHeightFollowsTheOwnersBody(float $basePx): void {
    $calculator = new FluidScaleCalculator();
    $curve = $calculator->calculateLineHeight($basePx);

    foreach ($calculator->buildManualTypeScale($basePx) as $label => $entry) {
      $this->assertSame($curve, $entry['body_lh'], 'curve at ' . $label);
    }
    foreach ($calculator->buildManualTypeScale($basePx, baseLineHeight: 1.8) as $label => $entry) {
      $this->assertSame(1.8, $entry['body_lh'], 'saved at ' . $label);
    }
  }

  /**
   * The heading sizes are not returned: apex_theme owns the heading map.
   */
  public function testNoHeadingVariablesAreReturned(): void {
    foreach ((new FluidScaleCalculator())->buildManualTypeScale(16.0) as $entry) {
      foreach (['h1', 'h2', 'h3', 'h4', 'h5', 'h6'] as $heading) {
        $this->assertArrayNotHasKey($heading . '_size', $entry);
        $this->assertArrayNotHasKey($heading . '_lh', $entry);
      }
    }
  }

  /**
   * Body sizes the brief names: below, at and above the default.
   *
   * @return array<string, array{float}>
   *   One case per body size in px.
   */
  public static function bodyProvider(): array {
    return [
      '12px' => [12.0],
      '16px' => [16.0],
      '20px' => [20.0],
    ];
  }

  /**
   * Converts a "1.25rem" string to px.
   *
   * @param string $value
   *   The rem value.
   *
   * @return float
   *   The size in px.
   */
  private static function px(string $value): float {
    if (preg_match('/^(-?[\d.]+)rem$/', $value, $match) !== 1) {
      throw new \UnexpectedValueException('Unparsed size: ' . $value);
    }
    return (float) $match[1] * FluidScaleCalculatorInterface::ROOT_FONT_SIZE;
  }

}
