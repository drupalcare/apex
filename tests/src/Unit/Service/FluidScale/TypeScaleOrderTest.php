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
 * Tests that the text steps keep their order at every base size.
 *
 * Small text is never larger than the body, and large text is always larger:
 * lg > base >= xs >= 2xs, in both modes, at every width. The 14px floor
 * applies only while the body itself is at least 14px; flooring a step of a
 * 12px body at 14px put small text above the body, and flooring the body of
 * an 8px setting made its clamp() inverted, so CSS rendered 14px.
 *
 * Fluid values are resolved the way CSS resolves clamp(MIN, VAL, MAX):
 * max(MIN, min(VAL, MAX)), so an inverted clamp is graded as it renders.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(FluidScaleCalculator::class)]
#[Group('apex')]
final class TypeScaleOrderTest extends UnitTestCase {

  /**
   * Tolerance in px for rounding to four rem decimals.
   */
  private const EPSILON = 0.01;

  /**
   * Fluid (auto) mode keeps the order at the ends and middle of the range.
   *
   * @param float $basePx
   *   The owner's base size.
   */
  #[DataProvider('baseProvider')]
  public function testFluidStepsKeepTheirOrder(float $basePx): void {
    $tokens = (new FluidScaleCalculator())->buildTypeScale($basePx);
    $viewports = [
      (float) FluidScaleCalculatorInterface::MIN_VIEWPORT,
      860.0,
      (float) FluidScaleCalculatorInterface::MAX_VIEWPORT,
    ];

    foreach ($viewports as $vw) {
      $at = static fn(string $step): float => self::resolve($tokens['--apex-text-' . $step], $vw);
      $where = sprintf(' (base %spx, viewport %spx)', $basePx, $vw);

      $this->assertGreaterThan($at('base') + self::EPSILON, $at('lg'), 'lg > base' . $where);
      $this->assertLessThanOrEqual($at('base') + self::EPSILON, $at('xs'), 'base >= xs' . $where);
      $this->assertLessThanOrEqual($at('xs') + self::EPSILON, $at('2xs'), 'xs >= 2xs' . $where);
    }
  }

  /**
   * No fluid clamp() inverts: every minimum is at most its maximum.
   *
   * Below a 14px base the 14px floor lifted the heading minimums above their
   * maximums (an 8px base: lg min 14px, max 10px), and CSS renders an
   * inverted clamp() at its minimum at every width.
   *
   * @param float $basePx
   *   The owner's base size.
   */
  #[DataProvider('baseProvider')]
  public function testFluidClampsNeverInvert(float $basePx): void {
    foreach ((new FluidScaleCalculator())->buildTypeScale($basePx) as $name => $value) {
      if (!str_starts_with($name, '--apex-text-') || !str_starts_with($value, 'clamp(')) {
        continue;
      }
      $match = [];
      preg_match('/^clamp\(([\d.]+)rem, .*, ([\d.]+)rem\)$/', $value, $match);
      $this->assertCount(3, $match, 'Unparsed ' . $name . ': ' . $value);
      $this->assertLessThanOrEqual((float) $match[2], (float) $match[1], sprintf('%s at base %spx: %s', $name, $basePx, $value));
    }
  }

  /**
   * Fluid heading steps never fall below the body or below the step under.
   *
   * H6 is the body (base) and h5..h1 are lg..4xl, so each step must be at
   * least the one below it and lg above the body, at every width.
   *
   * @param float $basePx
   *   The owner's base size.
   */
  #[DataProvider('baseProvider')]
  public function testFluidHeadingStepsKeepTheirOrder(float $basePx): void {
    $tokens = (new FluidScaleCalculator())->buildTypeScale($basePx);

    foreach ([320.0, 860.0, 1400.0] as $vw) {
      $previous = self::resolve($tokens['--apex-text-base'], $vw);
      foreach (['lg', 'xl', '2xl', '3xl', '4xl'] as $index => $step) {
        $size = self::resolve($tokens['--apex-text-' . $step], $vw);
        $where = sprintf('%s at base %spx, viewport %spx', $step, $basePx, $vw);
        if ($index === 0) {
          $this->assertGreaterThan($previous + self::EPSILON, $size, $where);
        }
        else {
          $this->assertGreaterThanOrEqual($previous - self::EPSILON, $size, $where);
        }
        $previous = $size;
      }
    }
  }

  /**
   * Fixed (manual) mode keeps the order against the owner's body size.
   *
   * Fixed mode writes the owner's base as --apex-text-base at every width,
   * so each breakpoint's steps are graded against that value.
   *
   * @param float $basePx
   *   The owner's base size.
   */
  #[DataProvider('baseProvider')]
  public function testManualStepsKeepTheirOrder(float $basePx): void {
    foreach ((new FluidScaleCalculator())->buildManualTypeScale($basePx) as $label => $entry) {
      $where = sprintf(' (base %spx, breakpoint %s)', $basePx, $label);
      $lg = self::resolve((string) $entry['lg_size'], 0.0);
      $xs = self::resolve((string) $entry['xs_size'], 0.0);
      $xxs = self::resolve((string) $entry['2xs_size'], 0.0);

      $this->assertGreaterThan($basePx + self::EPSILON, $lg, 'lg > base' . $where);
      $this->assertLessThanOrEqual($basePx + self::EPSILON, $xs, 'base >= xs' . $where);
      $this->assertLessThanOrEqual($xs + self::EPSILON, $xxs, 'xs >= 2xs' . $where);
    }
  }

  /**
   * The floor still holds while the body is at least 14px.
   *
   * The control for the relaxed floor: at 16px and 20px no step goes below
   * 14px in either mode.
   */
  public function testTheFloorHoldsForABodyOfFourteenOrMore(): void {
    $calculator = new FluidScaleCalculator();
    $floor = (float) FluidScaleCalculatorInterface::FLOOR_FONT_SIZE;

    foreach ([16.0, 20.0] as $basePx) {
      $tokens = $calculator->buildTypeScale($basePx);
      foreach ([320.0, 1400.0] as $vw) {
        foreach (['2xs', 'xs', 'base'] as $step) {
          $this->assertGreaterThanOrEqual(
            $floor - self::EPSILON,
            self::resolve($tokens['--apex-text-' . $step], $vw),
            sprintf('%s at base %spx, viewport %spx', $step, $basePx, $vw)
          );
        }
      }
      foreach ($calculator->buildManualTypeScale($basePx) as $entry) {
        $this->assertGreaterThanOrEqual($floor - self::EPSILON, self::resolve((string) $entry['2xs_size'], 0.0));
      }
    }
  }

  /**
   * Base sizes the review named: below, at and above the floor.
   *
   * @return array<string, array{float}>
   *   One case per base size in px.
   */
  public static function baseProvider(): array {
    return [
      '8px' => [8.0],
      '10px' => [10.0],
      '12px' => [12.0],
      '16px' => [16.0],
      '20px' => [20.0],
    ];
  }

  /**
   * Resolves a "1rem" or "clamp(Arem, Brem + Cvw, Drem)" value to px.
   *
   * @param string $value
   *   The CSS value.
   * @param float $viewport
   *   The viewport width in px.
   *
   * @return float
   *   The size in px, as CSS computes it.
   */
  private static function resolve(string $value, float $viewport): float {
    $root = (float) FluidScaleCalculatorInterface::ROOT_FONT_SIZE;
    $match = [];

    if (preg_match('/^(-?[\d.]+)rem$/', $value, $match)) {
      return (float) $match[1] * $root;
    }

    if (!preg_match('/^clamp\((-?[\d.]+)rem, (-?[\d.]+)rem \+ (-?[\d.]+)vw, (-?[\d.]+)rem\)$/', $value, $match)) {
      throw new \UnexpectedValueException('Unparsed size: ' . $value);
    }

    $min = (float) $match[1] * $root;
    $preferred = (float) $match[2] * $root + (float) $match[3] * $viewport / 100;
    $max = (float) $match[4] * $root;

    return max($min, min($preferred, $max));
  }

}
