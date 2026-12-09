<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit\Service\FluidScale;

use Drupal\apex\Service\Breakpoint\BreakpointLadder;
use Drupal\apex\Service\FluidScale\FluidScaleCalculator;
use Drupal\apex\Service\FluidScale\FluidScaleCalculatorInterface;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests that the manual (fixed) scale carries the small and large text steps.
 *
 * Fixed mode used to re-set `--apex-text-base` only, so `--apex-text-xs`,
 * `-2xs` and `-lg` kept the `:root` defaults in apex-tokens.css whatever the
 * owner chose. The manual scale now computes them per breakpoint with the
 * same ratio and the same 14px floor as the fluid scale, so both modes feed
 * the same tokens.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(FluidScaleCalculator::class)]
#[Group('apex')]
final class ManualScaleTextStepsTest extends UnitTestCase {

  /**
   * Every breakpoint entry carries xs, 2xs and lg.
   */
  public function testEveryBreakpointCarriesTheTextSteps(): void {
    $scale = (new FluidScaleCalculator())->buildManualTypeScale(16.0);

    $this->assertCount(count(BreakpointLadder::PX) + 1, $scale);
    foreach ($scale as $label => $entry) {
      foreach (['xs_size', '2xs_size', 'lg_size'] as $key) {
        $this->assertArrayHasKey($key, $entry, sprintf('%s at %s', $key, $label));
        $this->assertMatchesRegularExpression('/^\d+(\.\d+)?rem$/', (string) $entry[$key]);
      }
    }
  }

  /**
   * The steps follow the owner's base and keep their order.
   *
   * A 24px base is large enough that no step is floored at the widest
   * breakpoint, so 2xs < xs < body < lg must hold strictly there; the
   * control is that a different base moves every step.
   */
  public function testTheStepsFollowTheBase(): void {
    $calculator = new FluidScaleCalculator();
    $wide = (string) (int) BreakpointLadder::PX[array_key_last(BreakpointLadder::PX)];

    $at24 = $calculator->buildManualTypeScale(24.0)[$wide];
    $at20 = $calculator->buildManualTypeScale(20.0)[$wide];

    $this->assertLessThan(self::rem($at24['xs_size']), self::rem($at24['2xs_size']));
    $this->assertLessThan(self::rem($at24['body_size']), self::rem($at24['xs_size']));
    $this->assertGreaterThan(self::rem($at24['body_size']), self::rem($at24['lg_size']));

    foreach (['xs_size', '2xs_size', 'lg_size'] as $key) {
      $this->assertNotSame($at24[$key], $at20[$key], $key . ' must follow the base.');
    }
  }

  /**
   * In fixed mode the steps bracket the OWNER'S body size at every breakpoint.
   *
   * Fixed mode writes the owner's base as --apex-text-base at every width, so
   * lg must be larger and xs smaller than that value everywhere. Derived from
   * the scale's own per-breakpoint base, lg was 19.2px under a 20px body on
   * mobile.
   */
  public function testTheStepsBracketTheOwnersBodyAtEveryBreakpoint(): void {
    $bodyRem = 20.0 / FluidScaleCalculatorInterface::ROOT_FONT_SIZE;

    foreach ((new FluidScaleCalculator())->buildManualTypeScale(20.0) as $label => $entry) {
      $this->assertGreaterThan($bodyRem, self::rem($entry['lg_size']), 'lg at ' . $label);
      $this->assertLessThan($bodyRem, self::rem($entry['xs_size']), 'xs at ' . $label);
      $this->assertLessThan(self::rem($entry['xs_size']), self::rem($entry['2xs_size']), '2xs at ' . $label);
    }
  }

  /**
   * The floor applies while the body is at least the floor, never above it.
   *
   * A 16px body keeps every small step at 14px or more; a 12px body keeps
   * them at or below 12px, because small text above the body inverts the
   * scale (TypeScaleOrderTest grades the full order).
   */
  public function testTheFloorNeverLiftsAStepAboveTheBody(): void {
    $calculator = new FluidScaleCalculator();
    $floorRem = FluidScaleCalculatorInterface::FLOOR_FONT_SIZE
      / FluidScaleCalculatorInterface::ROOT_FONT_SIZE;

    foreach ($calculator->buildManualTypeScale(16.0) as $entry) {
      $this->assertGreaterThanOrEqual($floorRem, self::rem($entry['2xs_size']));
      $this->assertGreaterThanOrEqual($floorRem, self::rem($entry['xs_size']));
    }

    $bodyRem = 12.0 / FluidScaleCalculatorInterface::ROOT_FONT_SIZE;
    foreach ($calculator->buildManualTypeScale(12.0) as $entry) {
      $this->assertLessThanOrEqual($bodyRem, self::rem($entry['2xs_size']));
      $this->assertLessThanOrEqual($bodyRem, self::rem($entry['xs_size']));
    }
  }

  /**
   * Converts a "1.25rem" string to its number.
   *
   * @param string|float $value
   *   The rem string.
   *
   * @return float
   *   The number of rem.
   */
  private static function rem(string|float $value): float {
    return (float) rtrim((string) $value, 'rem');
  }

}
