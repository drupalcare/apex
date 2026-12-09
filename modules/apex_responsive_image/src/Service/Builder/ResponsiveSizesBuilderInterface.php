<?php

declare(strict_types=1);

namespace Drupal\apex_responsive_image\Service\Builder;

use Drupal\Core\Cache\RefinableCacheableDependencyInterface;

/**
 * Interface for Responsive Sizes Builder service.
 *
 * Orchestrates context, resolver, and calculator to produce the final
 * HTML sizes attribute value for a given region. The formatter calls
 * only this service.
 *
 * @package Drupal\apex_responsive_image\Service\Builder
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface ResponsiveSizesBuilderInterface {

  /**
   * Builds the sizes attribute for a given region.
   *
   * @param string $region
   *   The region machine name. Empty string triggers safe fallback.
   * @param string[] $populatedRegions
   *   List of populated region machine names. When provided, these
   *   are used directly instead of reading from the tracker. This
   *   allows callers that know the page context (e.g., formatters
   *   at build time) to pass region data explicitly.
   * @param \Drupal\Core\Cache\RefinableCacheableDependencyInterface|null $cacheability
   *   Metadata the resolved site width's cacheability is added to. A caller
   *   that caches the markup carrying the attribute MUST pass it — the width
   *   varies per node and per content type.
   *
   * @return string
   *   The HTML sizes attribute value
   *   (e.g., '(min-width: 62rem) 334px, 1368px').
   *   Returns '100vw' if region context cannot be resolved.
   */
  public function buildSizesAttribute(
    string $region,
    array $populatedRegions = [],
    ?RefinableCacheableDependencyInterface $cacheability = NULL,
  ): string;

}
