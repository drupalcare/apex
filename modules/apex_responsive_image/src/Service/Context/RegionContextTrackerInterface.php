<?php

declare(strict_types=1);

namespace Drupal\apex_responsive_image\Service\Context;

/**
 * Interface for Region Context Tracker service.
 *
 * Tracks runtime rendering state: which regions are populated on the
 * current page, for the `sizes` fallback path in
 * ResponsiveSizesBuilder::buildSizesAttribute() when a caller has no
 * `#apex_region` to pass explicitly.
 *
 * It deliberately does not track "the region currently being rendered":
 * that was write-only state, and
 * ApexResponsiveImageHooks::preprocessRegion() attaches `#apex_region`
 * directly to child render arrays from its own local `$region`.
 *
 * @package Drupal\apex_responsive_image\Service\Context
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface RegionContextTrackerInterface {

  /**
   * Sets all populated regions for the current page.
   *
   * Called once during hook_preprocess_page().
   *
   * @param string[] $regions
   *   Array of region machine names that have content.
   */
  public function setPopulatedRegions(array $regions): void;

  /**
   * Returns all populated region machine names.
   *
   * @return string[]
   *   Region machine names that have content on the current page.
   */
  public function getPopulatedRegions(): array;

}
