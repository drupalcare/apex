<?php

declare(strict_types=1);

namespace Drupal\apex_off_canvas\Service\OffCanvas;

/**
 * Interface for off-canvas CSS variables builder service.
 *
 * Generates CSS custom properties (variables) for the off-canvas
 * navigation menu based on theme settings.
 *
 * @package Drupal\apex_off_canvas\Service\OffCanvas
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface OffCanvasCssVariablesBuilderInterface {

  /**
   * Builds CSS variables string from off-canvas configuration.
   *
   * @param array{animation_speed?: int, zindex?: int, width_sm_min?: int, width_sm_max?: int, width_lg_min?: int, width_lg_max?: int} $settings
   *   Off-canvas settings array with keys:
   *   - animation_speed: (int) Duration in ms
   *   - zindex: (int) Z-index value
   *   - width_sm_min: (int) Min width small screens (px)
   *   - width_sm_max: (int) Max width small screens (px)
   *   - width_lg_min: (int) Min width large screens (px)
   *   - width_lg_max: (int) Max width large screens (px)
   *
   * @return string
   *   CSS variables as inline style string.
   */
  public function buildCssVariables(array $settings): string;

}
