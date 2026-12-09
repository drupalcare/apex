<?php

declare(strict_types=1);

namespace Drupal\apex\Service\Form\Dimension;

use Drupal\apex\Service\FluidScale\FluidScaleCalculatorInterface;

/**
 * Immutable per-unit bounds for a single px/rem dimension field.
 *
 * The min/max (and optional step) numbers are field-specific domain knowledge
 * owned by each module; each fills this container from its own constants and
 * hands it to DimensionFieldBuilder, which declares no numbers of its own.
 * The px<->rem root defaults to FluidScaleCalculatorInterface::ROOT_FONT_SIZE.
 *
 * A max of NULL means deliberately unbounded above, distinct from a large
 * number: magnitude is not a safety property (the value is parsed to a float
 * and re-emitted with an allowlisted unit). The guards that matter are the
 * minimum (a negative CSS length is invalid) and the px/rem allowlist.
 *
 * Read bounds through minFor()/maxFor(), never off the properties: an
 * unbounded maxFor() answers INF, whereas "(float) $range->maxPx" on a NULL
 * answers 0.0 and clamps every value to nothing.
 *
 * @package Drupal\apex\Service\Form\Dimension
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class DimensionFieldRange {

  /**
   * The step one press moves a rem field, when the caller does not say.
   *
   * A round tenth, not one pixel's worth (0.0625), matching comparable tools
   * (Gutenberg's UnitControl, Chrome DevTools). It is an increment, never a
   * validity grid: see fromPx() and the shared admin JS's STEP CONTRACT.
   */
  public const DEFAULT_STEP_REM = 0.1;

  /**
   * Constructs a DimensionFieldRange.
   *
   * @param int|float $minPx
   *   Minimum value when the unit is px.
   * @param int|float|null $maxPx
   *   Maximum value when the unit is px, or NULL for unbounded above.
   * @param float $minRem
   *   Minimum value when the unit is rem.
   * @param float|null $maxRem
   *   Maximum value when the unit is rem, or NULL for unbounded above.
   * @param int|float|null $stepPx
   *   Optional step for the px unit; NULL keeps the input's default step.
   * @param float|null $stepRem
   *   Optional step for the rem unit; NULL keeps the input's default step.
   * @param int $rootPx
   *   Pixels per 1rem, used for px<->rem conversion. Defaults to the single
   *   owner FluidScaleCalculatorInterface::ROOT_FONT_SIZE.
   */
  public function __construct(
    public readonly int|float $minPx,
    public readonly int|float|null $maxPx,
    public readonly float $minRem,
    public readonly float|null $maxRem,
    public readonly int|float|null $stepPx = NULL,
    public readonly float|null $stepRem = NULL,
    public readonly int $rootPx = FluidScaleCalculatorInterface::ROOT_FONT_SIZE,
  ) {}

  /**
   * Builds a range from px bounds alone, deriving the rem bounds.
   *
   * Prefer this over the constructor when the rem bounds are the same limit
   * expressed in rem. Hand-typed pairs can disagree, and the unit toggle
   * clamps to the new unit's cap then converts back, so every flip would lose
   * value (px 0-50 with rem 0-3 walks 50 -> 3 -> 48 -> 3). Deriving makes the
   * round-trip lossless.
   *
   * The step is not derived from pixels: rem steps by the round
   * DEFAULT_STEP_REM rather than 0.0625. The shared admin JS owns stepping
   * and never assigns the input's "step" attribute, which would forbid
   * typing an ordinary "1.2rem" (see DimensionFieldBuilder).
   *
   * @param int|float $minPx
   *   Minimum value in px.
   * @param int|float|null $maxPx
   *   Maximum value in px, or NULL for a field that is unbounded above (see
   *   the class docblock — NULL is a statement, not a missing number).
   * @param int|float $stepPx
   *   Step for the px unit; defaults to whole pixels.
   * @param float|null $stepRem
   *   Explicit rem step; NULL uses self::DEFAULT_STEP_REM, a round tenth of a
   *   rem rather than one pixel's worth.
   * @param int $rootPx
   *   Pixels per 1rem. Defaults to the single owner
   *   FluidScaleCalculatorInterface::ROOT_FONT_SIZE.
   *
   * @return self
   *   A range whose rem bounds and step are derived from the px ones.
   */
  public static function fromPx(
    int|float $minPx,
    int|float|null $maxPx,
    int|float $stepPx = 1,
    ?float $stepRem = NULL,
    int $rootPx = FluidScaleCalculatorInterface::ROOT_FONT_SIZE,
  ): self {
    return new self(
      $minPx,
      $maxPx,
      $minPx / $rootPx,
      $maxPx === NULL ? NULL : $maxPx / $rootPx,
      $stepPx,
      $stepRem ?? self::DEFAULT_STEP_REM,
      $rootPx,
    );
  }

  /**
   * Resolves the minimum for a unit.
   *
   * @param string $unit
   *   The unit the value is expressed in; anything but "rem" reads as px.
   *
   * @return float
   *   The lower bound for that unit.
   */
  public function minFor(string $unit): float {
    return (float) ($unit === 'rem' ? $this->minRem : $this->minPx);
  }

  /**
   * Resolves the maximum for a unit, as a number a clamp can always use.
   *
   * Call this instead of reading maxPx/maxRem: an unbounded field answers INF,
   * which clamps to itself, whereas casting the NULL those properties hold
   * yields 0.0 and would silently clamp every value to nothing.
   *
   * @param string $unit
   *   The unit the value is expressed in; anything but "rem" reads as px.
   *
   * @return float
   *   The upper bound for that unit, or INF when the field is unbounded.
   */
  public function maxFor(string $unit): float {
    $max = $unit === 'rem' ? $this->maxRem : $this->maxPx;

    return $max === NULL ? INF : (float) $max;
  }

}
