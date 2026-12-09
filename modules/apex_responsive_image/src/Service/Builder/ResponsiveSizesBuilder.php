<?php

declare(strict_types=1);

namespace Drupal\apex_responsive_image\Service\Builder;

use Drupal\apex\Service\FluidScale\FluidScaleCalculatorInterface;
use Drupal\apex_responsive_image\Service\Calculator\SlotWidthCalculatorInterface;
use Drupal\apex_responsive_image\Service\Context\RegionContextTrackerInterface;
use Drupal\apex_responsive_image\Service\Resolver\LayoutContextResolverInterface;
use Drupal\Core\Cache\RefinableCacheableDependencyInterface;

/**
 * Orchestrates context, resolver, and calculator to build sizes attributes.
 *
 * This is the single entry point the formatter calls. It reads region
 * context from the tracker, resolves layout data through the resolver,
 * calculates slot widths through the calculator, and formats the result
 * as an HTML sizes attribute value.
 *
 * @package Drupal\apex_responsive_image\Service\Builder
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ResponsiveSizesBuilder implements ResponsiveSizesBuilderInterface {

  /**
   * Constructs ResponsiveSizesBuilder.
   *
   * @param \Drupal\apex_responsive_image\Service\Context\RegionContextTrackerInterface $tracker
   *   The region context tracker.
   * @param \Drupal\apex_responsive_image\Service\Resolver\LayoutContextResolverInterface $resolver
   *   The layout context resolver.
   * @param \Drupal\apex_responsive_image\Service\Calculator\SlotWidthCalculatorInterface $calculator
   *   The slot width calculator.
   */
  public function __construct(
    private readonly RegionContextTrackerInterface $tracker,
    private readonly LayoutContextResolverInterface $resolver,
    private readonly SlotWidthCalculatorInterface $calculator,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function buildSizesAttribute(
    string $region,
    array $populatedRegions = [],
    ?RefinableCacheableDependencyInterface $cacheability = NULL,
  ): string {
    // Empty region: safe fallback; no width resolved, nothing to bubble.
    if ($region === '') {
      return '100vw';
    }

    // Use provided regions or fall back to tracker state.
    if ($populatedRegions === []) {
      $populatedRegions = $this->tracker->getPopulatedRegions();
    }
    $context = $this->resolver->resolve($region, $populatedRegions, $cacheability);

    $breakpoints = $this->calculator->calculateSlotWidths(
      $context['type'],
      $context['site_width_px'],
      $context['padding_inline'],
      $context['container_gap'],
      $context['fractions'],
      $context['slot_index'],
      $context['collapse_breakpoint'],
      $context['fullwidth_on'],
      $context['padding_off_on'],
      $context['gap_off_on'],
    );

    return $this->formatSizesAttribute($breakpoints);
  }

  /**
   * Formats breakpoint/width pairs into a sizes attribute string.
   *
   * The sizes attribute uses media conditions in descending order,
   * with the last entry being the default (no condition).
   *
   * @param array<array{min_viewport: int, slot_width: string}> $breakpoints
   *   Ordered array of breakpoint/width pairs, smallest viewport first.
   *
   * @return string
   *   The formatted sizes attribute value.
   */
  private function formatSizesAttribute(array $breakpoints): string {
    if ($breakpoints === []) {
      return '100vw';
    }

    // Single entry with no breakpoint → just the width.
    if (count($breakpoints) === 1) {
      return $breakpoints[0]['slot_width'];
    }

    // Multiple entries: last entry is the default (stacked/mobile).
    // Entries with min_viewport > 0 become media conditions.
    // Format: "(min-width: Xrem) Wpx, Wpx".
    $parts = [];
    $default = '';

    foreach ($breakpoints as $bp) {
      if ($bp['min_viewport'] === 0) {
        $default = $bp['slot_width'];
      }
      else {
        $rem = $bp['min_viewport'] / FluidScaleCalculatorInterface::ROOT_FONT_SIZE;
        $remStr = rtrim(rtrim(number_format($rem, 5), '0'), '.');
        $parts[] = '(min-width: ' . $remStr . 'rem) ' . $bp['slot_width'];
      }
    }

    // Append the default (no condition) at the end.
    if ($default !== '') {
      $parts[] = $default;
    }

    return implode(', ', $parts);
  }

}
