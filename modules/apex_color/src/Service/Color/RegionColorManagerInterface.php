<?php

declare(strict_types=1);

namespace Drupal\apex_color\Service\Color;

/**
 * Reads the saved region colors out of a theme's settings.
 *
 * Writes live in `RegionColorStateWriterInterface`; bulk reads are exposed
 * through `RegionColorStateReaderInterface`.
 *
 * @package Drupal\apex_color\Service\Color
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface RegionColorManagerInterface {

  /**
   * Gets saved colors for every canonical region.
   *
   * Every canonical color attribute appears in every region's result.
   * Missing values are returned as empty strings so callers can
   * distinguish "set to empty" from "attribute unknown."
   *
   * @param string $theme
   *   Theme machine name.
   *
   * @return array<string, array<string, string>>
   *   Region machine name => [attribute key => color value].
   */
  public function getAllRegionColors(string $theme): array;

}
