<?php

declare(strict_types=1);

namespace Drupal\apex\Service\FluidScale;

use Drupal\apex\Service\Breakpoint\BreakpointLadder;

/**
 * Provides Utopia-style fluid scale calculations.
 *
 * Implements the mathematical formulas from utopia-core to generate
 * CSS clamp() expressions for fluid typography and spacing. All output
 * values use rem units with vw for viewport-relative interpolation.
 *
 * The core formula:
 *   slope     = (maxSize - minSize) / (maxViewport - minViewport)
 *   intercept = minSize - slope × minViewport
 *   result    = clamp(minRem, interceptRem + slope×100vw, maxRem)
 *
 * @see https://utopia.fyi/
 * @see https://github.com/trys/utopia-core
 *
 * @package Drupal\apex\Service\FluidScale
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class FluidScaleCalculator implements FluidScaleCalculatorInterface {

  /**
   * Number of decimal places for rem/vw rounding.
   */
  private const PRECISION = 4;

  /**
   * T-shirt size labels for type scale steps.
   *
   * Index 0 = base (step 0). Positive indices = steps above base.
   * The array is indexed for steps above. Steps below are handled
   * separately with numeric suffixes.
   *
   * @var array<int, string>
   */
  private const TYPE_LABELS_ABOVE = [
    0 => 'base',
    1 => 'lg',
    2 => 'xl',
    3 => '2xl',
    4 => '3xl',
    5 => '4xl',
  ];

  /**
   * T-shirt size labels for type scale steps below base.
   *
   * Step -1 = xs, step -2 = 2xs, etc.
   *
   * @var array<int, string>
   */
  private const TYPE_LABELS_BELOW = [
    1 => 'xs',
    2 => '2xs',
  ];

  /**
   * {@inheritdoc}
   */
  public function calculateClamp(
    float $minSize,
    float $maxSize,
    float $minViewport = self::MIN_VIEWPORT,
    float $maxViewport = self::MAX_VIEWPORT,
  ): string {
    $minRem = $this->pxToRem($minSize);
    $maxRem = $this->pxToRem($maxSize);

    // When min equals max, no fluid behavior needed.
    if (abs($maxSize - $minSize) < 0.01) {
      return $this->round($minRem) . 'rem';
    }

    $slope = ($maxSize - $minSize) / ($maxViewport - $minViewport);
    $intercept = $minSize - ($slope * $minViewport);

    $interceptRem = $this->pxToRem($intercept);
    $slopeVw = $slope * 100;

    return sprintf(
      'clamp(%srem, %srem + %svw, %srem)',
      $this->round($minRem),
      $this->round($interceptRem),
      $this->round($slopeVw),
      $this->round($maxRem),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function buildTypeScale(
    float $maxBase,
    float $minRatio = self::MIN_RATIO,
    float $maxRatio = self::MAX_RATIO,
    int $stepsAbove = 5,
    int $stepsBelow = 2,
    float $minViewport = self::MIN_VIEWPORT,
    float $maxViewport = self::MAX_VIEWPORT,
  ): array {
    $maxBase = $this->clampBase($maxBase);

    // Derive mobile base: desktop ceiling / max ratio.
    $minBase = $maxBase / $maxRatio;
    $tokens = [];

    // The body at each end of the range, as the base step below sizes it.
    // The floor never lifts the mobile body above the owner's own size.
    $bodyMin = $this->applyFloor($minBase, $this->floorFor($maxBase));
    $bodyMax = $maxBase;

    // Steps below base (small text, captions). Floored at 14px only while
    // the body at that end is at least 14px, so small text is never larger
    // than the body.
    for ($step = $stepsBelow; $step >= 1; $step--) {
      $label = self::TYPE_LABELS_BELOW[$step] ?? ($step . 'xs');
      $minSize = $this->applyFloor(
        $minBase / pow($minRatio, $step),
        $this->floorFor($bodyMin),
      );
      $maxSize = $this->applyFloor(
        $maxBase / pow($maxRatio, $step),
        $this->floorFor($bodyMax),
      );

      $tokens['--apex-text-' . $label] = $this->calculateClamp(
        $minSize,
        $maxSize,
        $minViewport,
        $maxViewport,
      );

      // Add paired line-height token (unitless, no clamp needed).
      if (isset(self::LEADING[$label])) {
        $tokens['--apex-leading-' . $label] = (string) self::LEADING[$label];
      }
    }

    // Base step and steps above (body, headings, display). The floor never
    // lifts a minimum above its own maximum: below a 14px base it did, and
    // the inverted clamp() rendered the floor at every width.
    for ($step = 0; $step <= $stepsAbove; $step++) {
      $label = self::TYPE_LABELS_ABOVE[$step] ?? ('step-' . $step);
      $maxSize = $maxBase * pow($maxRatio, $step);
      $minSize = $step === 0
        ? $bodyMin
        : min(
          $this->applyFloor($minBase * pow($minRatio, $step), self::FLOOR_FONT_SIZE),
          $maxSize,
        );

      $tokens['--apex-text-' . $label] = $this->calculateClamp(
        $minSize,
        $maxSize,
        $minViewport,
        $maxViewport,
      );

      // Add paired line-height token (unitless, no clamp needed).
      if (isset(self::LEADING[$label])) {
        $tokens['--apex-leading-' . $label] = (string) self::LEADING[$label];
      }
    }

    return $tokens;
  }

  /**
   * {@inheritdoc}
   */
  public function buildSpaceScale(
    float $maxBase,
    float $minViewport = self::MIN_VIEWPORT,
    float $maxViewport = self::MAX_VIEWPORT,
  ): array {
    $maxBase = $this->clampBase($maxBase);

    // Derive mobile base using the same ratio as typography.
    $minBase = $maxBase / self::MAX_RATIO;
    $tokens = [];

    foreach (self::SPACE_MULTIPLIERS as $label => $multiplier) {
      $minSize = $this->applyFloor(
        round($minBase * $multiplier, 2),
        self::FLOOR_SPACE,
      );
      $maxSize = round($maxBase * $multiplier, 2);

      $tokens['--apex-space-' . $label] = $this->calculateClamp(
        $minSize,
        $maxSize,
        $minViewport,
        $maxViewport,
      );
    }

    return $tokens;
  }

  /**
   * {@inheritdoc}
   */
  public function buildSpacePairs(
    float $maxBase,
    float $minViewport = self::MIN_VIEWPORT,
    float $maxViewport = self::MAX_VIEWPORT,
  ): array {
    $maxBase = $this->clampBase($maxBase);
    $minBase = $maxBase / self::MAX_RATIO;
    $tokens = [];
    $multipliers = self::SPACE_MULTIPLIERS;

    // One-up pairs: adjacent sizes (e.g., s → m).
    foreach (self::ONE_UP_PAIRS as [$fromLabel, $toLabel]) {
      $fromMultiplier = $multipliers[$fromLabel];
      $toMultiplier = $multipliers[$toLabel];

      // Pair uses the smaller size at min viewport, larger at max viewport.
      $minSize = $this->applyFloor(
        round($minBase * $fromMultiplier, 2),
        self::FLOOR_SPACE,
      );
      $maxSize = round($maxBase * $toMultiplier, 2);

      $tokens['--apex-space-' . $fromLabel . '-' . $toLabel] = $this->calculateClamp(
        $minSize,
        $maxSize,
        $minViewport,
        $maxViewport,
      );
    }

    // Custom pairs: skip steps for dramatic scaling (e.g., s → l).
    foreach (self::CUSTOM_PAIRS as [$fromLabel, $toLabel]) {
      $fromMultiplier = $multipliers[$fromLabel];
      $toMultiplier = $multipliers[$toLabel];

      $minSize = $this->applyFloor(
        round($minBase * $fromMultiplier, 2),
        self::FLOOR_SPACE,
      );
      $maxSize = round($maxBase * $toMultiplier, 2);

      $tokens['--apex-space-' . $fromLabel . '-' . $toLabel] = $this->calculateClamp(
        $minSize,
        $maxSize,
        $minViewport,
        $maxViewport,
      );
    }

    return $tokens;
  }

  /**
   * {@inheritdoc}
   */
  public function calculateOverrideClamp(
    float $maxValue,
    float $maxBase,
    float $minViewport = self::MIN_VIEWPORT,
    float $maxViewport = self::MAX_VIEWPORT,
  ): string {
    // Also guards a division by zero: $maxBase is in the denominator below.
    $maxBase = $this->clampBase($maxBase);

    // Same base-to-floor ratio as the space scale.
    $ratio = $maxBase / self::MAX_RATIO / $maxBase;
    $minValue = $this->applyFloor(
      $maxValue * $ratio,
      self::FLOOR_SPACE,
    );

    return $this->calculateClamp(
      $minValue,
      $maxValue,
      $minViewport,
      $maxViewport,
    );
  }

  /**
   * {@inheritdoc}
   */
  public function buildSmLgPair(
    float $smValue,
    float $lgValue,
    float $breakpoint,
    float $minViewport = self::MIN_VIEWPORT,
    float $maxViewport = self::MAX_VIEWPORT,
  ): array {
    // Display sizes, not base sizes — a site name may legitimately be large.
    $smValue = $this->clampDisplay($smValue);
    $lgValue = $this->clampDisplay($lgValue);

    // SM zone: scales from floor to smValue across minViewport → breakpoint.
    $smFloor = $this->applyFloor(
      $smValue / self::MIN_RATIO,
      self::FLOOR_FONT_SIZE,
    );

    // LG zone: scales from floor to lgValue across breakpoint → maxViewport.
    $lgFloor = $this->applyFloor(
      $lgValue / self::MAX_RATIO,
      self::FLOOR_FONT_SIZE,
    );

    return [
      'sm' => $this->calculateClamp($smFloor, $smValue, $minViewport, $breakpoint),
      'lg' => $this->calculateClamp($lgFloor, $lgValue, $breakpoint, $maxViewport),
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function pxToRem(float $px): float {
    return $px / self::ROOT_FONT_SIZE;
  }

  /**
   * {@inheritdoc}
   */
  public function buildAllTokens(float $maxBase): array {
    return array_merge(
      $this->buildTypeScale($maxBase),
      $this->buildSpaceScale($maxBase),
      $this->buildSpacePairs($maxBase),
    );
  }

  /**
   * Known data points for line-height interpolation.
   *
   * Maps font size in pixels to unitless line-height. Values are derived
   * from the LEADING constant paired with the default type scale at 16px base.
   * The curve is ordered ascending by font size for binary search.
   *
   * @var array<int, array{0: float, 1: float}>
   */
  private const LINE_HEIGHT_CURVE = [
    [14.0, 1.6],
    [16.0, 1.5],
    [20.0, 1.4],
    [25.0, 1.35],
    [31.0, 1.3],
    [39.0, 1.25],
    [49.0, 1.2],
  ];

  /**
   * {@inheritdoc}
   */
  public function calculateLineHeight(float $fontSizePx): float {
    $curve = self::LINE_HEIGHT_CURVE;

    // Below smallest data point — clamp to most generous leading.
    if ($fontSizePx <= $curve[0][0]) {
      return $curve[0][1];
    }

    // Above largest data point — clamp to tightest leading.
    $last = count($curve) - 1;
    if ($fontSizePx >= $curve[$last][0]) {
      return $curve[$last][1];
    }

    // Linear interpolation between adjacent data points.
    for ($i = 0; $i < $last; $i++) {
      [$x0, $y0] = $curve[$i];
      [$x1, $y1] = $curve[$i + 1];

      if ($fontSizePx >= $x0 && $fontSizePx <= $x1) {
        $denominator = $x1 - $x0;
        // @phpstan-ignore binaryOp.invalid
        $t = ($fontSizePx - $x0) / $denominator;
        return round($y0 + $t * ($y1 - $y0), 4);
      }
    }

    // Fallback (should not reach here).
    return 1.5;
  }

  /**
   * {@inheritdoc}
   */
  public function buildManualTypeScale(
    float $basePx,
    array $breakpoints = BreakpointLadder::PX,
    float $minViewport = self::MIN_VIEWPORT,
    float $maxViewport = self::MAX_VIEWPORT,
    ?float $baseLineHeight = NULL,
  ): array {
    $basePx = $this->clampBase($basePx);

    // NULL selects the curve-computed line height; it must survive.
    if ($baseLineHeight !== NULL) {
      $baseLineHeight = $this->clampToRange(
        $baseLineHeight,
        self::MIN_LINE_HEIGHT,
        self::MAX_LINE_HEIGHT,
      );
    }

    $viewportRange = $maxViewport - $minViewport;
    $results = [];

    // Fixed mode writes the owner's $basePx as the body at every width, so
    // everything below is anchored to it: the body size and margin are that
    // value, and the line height is the owner's or, when none is saved, the
    // curve's value for that body size (one value at every width).
    $bodyRem = $this->round($this->pxToRem($basePx)) . 'rem';
    $bodyLh = $baseLineHeight !== NULL
      ? round($baseLineHeight, 4)
      : $this->calculateLineHeight($basePx);

    // Include base (mobile-first) + each breakpoint. Use the union
    // operator, never array_merge(): it renumbers the integer breakpoint
    // keys, so callers' isset($scale['576']) would be FALSE.
    $allBreakpoints = ['base' => $minViewport] + array_combine(
      array_map(static fn(float $bp): string => (string) (int) $bp, $breakpoints),
      $breakpoints,
    );

    foreach ($allBreakpoints as $label => $viewport) {
      // Interpolate ratio between minRatio (mobile) and maxRatio (desktop).
      $t = ($viewport - $minViewport) / $viewportRange;
      $ratio = self::MIN_RATIO + (self::MAX_RATIO - self::MIN_RATIO) * $t;

      $entry = [
        'body_size' => $bodyRem,
        'body_lh' => $bodyLh,
      ];

      // Steps above the body: step k = base x ratio^k at this breakpoint's
      // ratio, so lg..4xl always climb from the owner's body and never sit
      // below it (no floor: ratio > 1, so every step is above the body).
      // The heading sizes and line heights are not written here: apex_theme
      // maps h1..h6 onto these steps (apex-typography-base.css).
      for ($step = 1; $step < count(self::TYPE_LABELS_ABOVE); $step++) {
        $entry[self::TYPE_LABELS_ABOVE[$step] . '_size']
          = $this->round($this->pxToRem($basePx * pow($ratio, $step))) . 'rem';
      }

      // Steps below: base / ratio and / ratio^2, floored as buildTypeScale()
      // floors its lower steps (never above the body).
      $entry[self::TYPE_LABELS_BELOW[1] . '_size'] = $this->stepBelowRem($basePx, $ratio, 1);
      $entry[self::TYPE_LABELS_BELOW[2] . '_size'] = $this->stepBelowRem($basePx, $ratio, 2);

      // Heading margin = the owner's body size (matches body text rhythm).
      $entry['h_margin'] = $bodyRem;

      $results[$label] = $entry;
    }

    return $results;
  }

  /**
   * A manual-scale step below the body, floored like the fluid scale's.
   *
   * @param float $bodyPx
   *   The owner's body size, in px.
   * @param float $ratio
   *   The scale ratio at this breakpoint.
   * @param int $step
   *   How many steps below the body (1 = xs, 2 = 2xs).
   *
   * @return string
   *   The size in rem, e.g. "0.875rem".
   */
  private function stepBelowRem(float $bodyPx, float $ratio, int $step): string {
    $sizePx = $this->applyFloor(
      $bodyPx / pow($ratio, $step),
      $this->floorFor($bodyPx),
    );

    return $this->round($this->pxToRem($sizePx)) . 'rem';
  }

  /**
   * The floor for text that must not be larger than a given body size.
   *
   * FLOOR_FONT_SIZE applies only while the body is at least that large;
   * below it the body itself is the floor, so the floor never lifts small
   * text (or a mobile body) above the owner's body size.
   *
   * @param float $bodyPx
   *   The body size the text sits beside, in px.
   *
   * @return float
   *   The floor in px.
   */
  private function floorFor(float $bodyPx): float {
    return min((float) self::FLOOR_FONT_SIZE, $bodyPx);
  }

  /**
   * Rounds a float to the configured precision.
   *
   * @param float $value
   *   The value to round.
   *
   * @return string
   *   The rounded value as a string with trailing zeros removed.
   */
  private function round(float $value): string {
    $rounded = round($value, self::PRECISION);

    // Format to precision, then strip trailing zeros for clean output.
    $formatted = number_format($rounded, self::PRECISION, '.', '');

    return rtrim(rtrim($formatted, '0'), '.');
  }

  /**
   * Applies a safety floor to a calculated value.
   *
   * Ensures no calculated size goes below the absolute minimum.
   *
   * @param float $value
   *   The calculated value in pixels.
   * @param float $floor
   *   The absolute minimum in pixels.
   *
   * @return float
   *   The value or the floor, whichever is larger.
   */
  private function applyFloor(float $value, float $floor): float {
    return max($value, $floor);
  }

  /**
   * Clamps a caller-supplied input to its permitted domain.
   *
   * The trust boundary for every scale built here. Theme settings can hold
   * anything: the form's #min/#max are client-side only (declaring
   * #element_validate suppresses core's validateNumber, FormBuilder.php:974)
   * and imported config is not constraint-validated. The guard sits where
   * the number is used, not at each reader. In-range input is unchanged.
   *
   * @param float $value
   *   The caller-supplied value.
   * @param float $min
   *   The smallest permitted value.
   * @param float $max
   *   The largest permitted value.
   *
   * @return float
   *   The value, clamped to the range.
   */
  private function clampToRange(float $value, float $min, float $max): float {
    return max($min, min($max, $value));
  }

  /**
   * Clamps a caller-supplied base font size to its permitted domain.
   *
   * @param float $basePx
   *   The base font size in pixels.
   *
   * @return float
   *   The base font size, clamped.
   */
  private function clampBase(float $basePx): float {
    return $this->clampToRange(
      $basePx,
      (float) self::MIN_BASE_FONT_SIZE,
      (float) self::MAX_BASE_FONT_SIZE,
    );
  }

  /**
   * Clamps a caller-supplied display font size to its permitted domain.
   *
   * @param float $sizePx
   *   The display font size in pixels.
   *
   * @return float
   *   The display font size, clamped.
   */
  private function clampDisplay(float $sizePx): float {
    return $this->clampToRange(
      $sizePx,
      (float) self::MIN_DISPLAY_FONT_SIZE,
      (float) self::MAX_DISPLAY_FONT_SIZE,
    );
  }

}
