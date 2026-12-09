<?php

declare(strict_types=1);

namespace Drupal\apex_responsive_image\Service\Resolver;

use Drupal\Core\Cache\RefinableCacheableDependencyInterface;

/**
 * Interface for Layout Context Resolver service.
 *
 * Bridges between the layout/width contracts and the pure
 * SlotWidthCalculator. Reads theme settings and layout services to
 * produce a normalized data array that the calculator consumes.
 *
 * @package Drupal\apex_responsive_image\Service\Resolver
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface LayoutContextResolverInterface {

  /**
   * Resolves all layout parameters for a region.
   *
   * @param string $region
   *   The region machine name.
   * @param string[] $populatedRegions
   *   All populated region machine names on the current page.
   * @param \Drupal\Core\Cache\RefinableCacheableDependencyInterface|null $cacheability
   *   Metadata the resolved site width's cacheability is added to, following
   *   core's bubbling-parameter pattern. A caller that caches the resulting
   *   markup MUST pass it: the width varies per node and per content type, so
   *   an override created later has to invalidate the cached sizes attribute.
   *
   * @return array{
   *   type: string,
   *   site_width_px: float,
   *   padding_inline: float,
   *   container_gap: float,
   *   fractions: int[],
   *   slot_index: int,
   *   collapse_breakpoint: int,
   *   fullwidth_on: bool,
   *   padding_off_on: bool,
   *   gap_off_on: bool,
   *   }
   *   Normalized layout data for the calculator. site_width_px is 0.0 when
   *   the page is uncapped (full fluid), meaning no site-width breakpoint
   *   exists.
   */
  public function resolve(
    string $region,
    array $populatedRegions,
    ?RefinableCacheableDependencyInterface $cacheability = NULL,
  ): array;

}
