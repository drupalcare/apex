<?php

declare(strict_types=1);

namespace Drupal\apex_responsive_image\Service\Context;

/**
 * Tracks runtime region rendering state.
 *
 * Request-scoped service that records which regions are populated on the
 * current page, used as a fallback when a caller has no `#apex_region` to
 * pass explicitly. See the interface docblock for what this deliberately
 * does not also track.
 *
 * @package Drupal\apex_responsive_image\Service\Context
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class RegionContextTracker implements RegionContextTrackerInterface {

  /**
   * All populated region machine names for the current page.
   *
   * @var string[]
   */
  private array $populatedRegions = [];

  /**
   * {@inheritdoc}
   */
  public function setPopulatedRegions(array $regions): void {
    $this->populatedRegions = $regions;
  }

  /**
   * {@inheritdoc}
   */
  public function getPopulatedRegions(): array {
    return $this->populatedRegions;
  }

}
