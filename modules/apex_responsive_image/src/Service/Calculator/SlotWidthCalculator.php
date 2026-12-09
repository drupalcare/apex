<?php

declare(strict_types=1);

namespace Drupal\apex_responsive_image\Service\Calculator;

/**
 * Calculates slot widths at each breakpoint.
 *
 * Pure math service — no Drupal services, no settings, no state.
 * Given pre-resolved layout inputs, returns slot widths for the
 * sizes attribute. Fully unit-testable without Drupal bootstrap.
 *
 * @package Drupal\apex_responsive_image\Service\Calculator
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class SlotWidthCalculator implements SlotWidthCalculatorInterface {

  /**
   * {@inheritdoc}
   */
  public function calculateSlotWidths(
    string $type,
    float $siteWidthPx,
    float $paddingInline,
    float $containerGap,
    array $fractions,
    int $slotIndex,
    int $collapseBreakpoint,
    bool $fullwidthOn,
    bool $paddingOffOn,
    bool $gapOffOn,
  ): array {
    // Full-width containers use 100vw at all breakpoints.
    if ($fullwidthOn) {
      return [['min_viewport' => 0, 'slot_width' => '100vw']];
    }

    // An uncapped site width (0) has no breakpoint to switch to a fixed px
    // slot, so every entry stays viewport-relative.
    if ($siteWidthPx <= 0.0) {
      return $this->calculateFluidSlotWidths(
        $type,
        $paddingInline,
        $containerGap,
        $fractions,
        $slotIndex,
        $collapseBreakpoint,
        $paddingOffOn,
        $gapOffOn,
      );
    }

    // Calculate available width at max container size (viewport >= siteWidth).
    $available = $paddingOffOn
      ? $siteWidthPx
      : $siteWidthPx - (2 * $paddingInline);

    // Below siteWidth the container is 100% of the viewport: viewport minus
    // padding on both sides.
    $totalPadding = (int) round(2 * $paddingInline);
    $viewportWidth = $paddingOffOn ? '100vw' : 'calc(100vw - ' . $totalPadding . 'px)';

    // Fixed width at max container (viewport >= siteWidth).
    $fixedAvailable = (int) round($available) . 'px';
    $siteWidthBreakpoint = (int) round($siteWidthPx);

    // Single regions: one column, full container width.
    if ($type === 'single') {
      return [
        ['min_viewport' => 0, 'slot_width' => $viewportWidth],
        ['min_viewport' => $siteWidthBreakpoint, 'slot_width' => $fixedAvailable],
      ];
    }

    // Grouped regions: calculate multi-column slot width.
    $siblingCount = count($fractions);

    // Subtract gaps between siblings.
    $usable = $available;
    if (!$gapOffOn && $siblingCount > 1) {
      $usable -= ($siblingCount - 1) * $containerGap;
    }

    // Calculate this slot's share based on grid fractions.
    $totalFractions = array_sum($fractions);
    $slotFraction = $fractions[$slotIndex] ?? 1;
    $slotWidth = (int) round($usable * ($slotFraction / $totalFractions));

    // Multi-column width (above collapse breakpoint at max container).
    $multiColWidth = $slotWidth . 'px';

    // If only one column, behaves like a single region.
    if ($siblingCount <= 1) {
      return [
        ['min_viewport' => 0, 'slot_width' => $viewportWidth],
        ['min_viewport' => $siteWidthBreakpoint, 'slot_width' => $fixedAvailable],
      ];
    }

    // Stacked: viewport-relative full width. Above the collapse breakpoint:
    // fixed slot width at max container (over-estimates slightly when
    // collapse < siteWidth, which is safe: more bytes, never fewer).
    return [
      ['min_viewport' => 0, 'slot_width' => $viewportWidth],
      ['min_viewport' => $collapseBreakpoint, 'slot_width' => $multiColWidth],
    ];
  }

  /**
   * Calculates slot widths for an uncapped (full fluid) site width.
   *
   * With no cap no fixed px slot width is correct (the fixed branch would
   * emit a negative length from a site width of 0), so every entry stays
   * viewport-relative via calc(): subtract padding and gaps, then take this
   * slot's share.
   *
   * @param string $type
   *   Region type: 'single' or 'grouped'.
   * @param float $paddingInline
   *   Region padding inline value in px (one side).
   * @param float $containerGap
   *   Container gap value in px.
   * @param int[] $fractions
   *   Grid fractions array (e.g., [1, 2, 1]).
   * @param int $slotIndex
   *   The slot index within fractions (0-based).
   * @param int $collapseBreakpoint
   *   The collapse breakpoint in px.
   * @param bool $paddingOffOn
   *   Whether padding is disabled.
   * @param bool $gapOffOn
   *   Whether gap is disabled.
   *
   * @return array<array{min_viewport: int, slot_width: string}>
   *   Ordered array of breakpoint/width pairs, smallest viewport first.
   */
  private function calculateFluidSlotWidths(
    string $type,
    float $paddingInline,
    float $containerGap,
    array $fractions,
    int $slotIndex,
    int $collapseBreakpoint,
    bool $paddingOffOn,
    bool $gapOffOn,
  ): array {
    $padding = $paddingOffOn ? 0.0 : 2 * $paddingInline;
    // Stacked: the slot fills the container, so only padding comes off.
    $stacked = ['min_viewport' => 0, 'slot_width' => $this->fluidWidth($padding, 1.0)];

    $siblingCount = count($fractions);

    // One column behaves like a single region at every viewport.
    if ($type === 'single' || $siblingCount <= 1) {
      return [$stacked];
    }

    $deduct = $padding;
    if (!$gapOffOn) {
      $deduct += ($siblingCount - 1) * $containerGap;
    }

    $totalFractions = array_sum($fractions);
    $share = $totalFractions > 0
      ? ($fractions[$slotIndex] ?? 1) / $totalFractions
      : 1.0;

    return [
      $stacked,
      [
        'min_viewport' => $collapseBreakpoint,
        'slot_width' => $this->fluidWidth($deduct, (float) $share),
      ],
    ];
  }

  /**
   * Formats a viewport-relative slot width.
   *
   * @param float $deductPx
   *   Total px to subtract from the viewport (padding plus gaps).
   * @param float $share
   *   This slot's share of what remains, 0-1.
   *
   * @return string
   *   For example '100vw', 'calc(100vw - 32px)', 'calc((100vw - 56px) *
   *   0.6667)'.
   */
  private function fluidWidth(float $deductPx, float $share): string {
    $deduct = (int) round($deductPx);
    $full = abs($share - 1.0) < 1.0E-9;

    if ($deduct === 0) {
      return $full ? '100vw' : 'calc(100vw * ' . $this->formatShare($share) . ')';
    }
    if ($full) {
      return 'calc(100vw - ' . $deduct . 'px)';
    }

    return 'calc((100vw - ' . $deduct . 'px) * ' . $this->formatShare($share) . ')';
  }

  /**
   * Formats a fraction for CSS without trailing zeros.
   *
   * @param float $share
   *   The share, 0-1.
   *
   * @return string
   *   For example '0.5' or '0.6667'.
   */
  private function formatShare(float $share): string {
    return rtrim(rtrim(number_format($share, 4, '.', ''), '0'), '.');
  }

}
