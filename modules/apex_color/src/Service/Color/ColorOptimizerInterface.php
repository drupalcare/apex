<?php

declare(strict_types=1);

namespace Drupal\apex_color\Service\Color;

/**
 * Collects admin-entered per-region colors from theme config.
 *
 * Produces a sparse map (only regions with at least one non-empty
 * attribute) suitable for feeding into the shared
 * `RegionVariableCssRenderer`. Used by `RegionColorCssService` to
 * regenerate `public://apex/region-colors.css`.
 *
 * @package Drupal\apex_color\Service\Color
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface ColorOptimizerInterface {

  /**
   * Collects all set region colors from a theme's config.
   *
   * Sparse — only regions with at least one non-empty attribute are
   * present in the result.
   *
   * @param string $themeName
   *   The theme machine name.
   *
   * @return array<string, array<string, string>>
   *   Region machine name => [attribute key => color value].
   */
  public function collectColors(string $themeName): array;

}
