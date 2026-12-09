<?php

declare(strict_types=1);

namespace Drupal\apex\Service\Block;

/**
 * Maps a region of another theme to the matching APEX region.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface RegionMapperInterface {

  /**
   * Finds the APEX region for a source region.
   *
   * Tries the machine name, then known synonyms, then keywords in the label.
   *
   * @param string $sourceRegion
   *   The source theme's region machine name.
   * @param string $sourceLabel
   *   The source theme's region label.
   * @param array<string, string> $targetRegions
   *   The target theme's visible regions, machine name => label.
   *
   * @return string|null
   *   The target region machine name, or NULL when nothing matches.
   */
  public function map(string $sourceRegion, string $sourceLabel, array $targetRegions): ?string;

}
