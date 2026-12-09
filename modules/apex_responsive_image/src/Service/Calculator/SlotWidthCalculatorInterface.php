<?php

declare(strict_types=1);

namespace Drupal\apex_responsive_image\Service\Calculator;

/**
 * Interface for Slot Width Calculator service.
 *
 * Pure math service — no Drupal services, no settings, no state.
 * Given pre-resolved layout inputs, returns slot widths at each breakpoint.
 * Fully unit-testable without any Drupal bootstrap.
 *
 * @package Drupal\apex_responsive_image\Service\Calculator
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface SlotWidthCalculatorInterface {

  /**
   * Calculates slot widths at each breakpoint.
   *
   * @param string $type
   *   Region type: 'single' or 'grouped'.
   * @param float $siteWidthPx
   *   Effective site width in px, or 0 when the page is uncapped (full
   *   fluid). Uncapped has no site-width breakpoint, so every returned width
   *   stays viewport-relative.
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
   * @param bool $fullwidthOn
   *   Whether the container is set to full width.
   * @param bool $paddingOffOn
   *   Whether padding is disabled.
   * @param bool $gapOffOn
   *   Whether gap is disabled.
   *
   * @return array<array{min_viewport: int, slot_width: string}>
   *   Ordered array of breakpoint/width pairs, smallest viewport first.
   *   slot_width is a CSS value string (e.g., '334px' or '100vw').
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
  ): array;

}
