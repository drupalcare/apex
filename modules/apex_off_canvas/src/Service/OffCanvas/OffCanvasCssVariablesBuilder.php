<?php

declare(strict_types=1);

namespace Drupal\apex_off_canvas\Service\OffCanvas;

/**
 * Provides off-canvas CSS variables builder service.
 *
 * Generates CSS custom properties for the off-canvas navigation menu
 * including animation speed, z-index, and widths.
 *
 * @package Drupal\apex_off_canvas\Service\OffCanvas
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class OffCanvasCssVariablesBuilder implements OffCanvasCssVariablesBuilderInterface {

  /**
   * {@inheritdoc}
   */
  public function buildCssVariables(array $settings): string {
    $cssVars = [];

    // Animation speed.
    if (isset($settings['animation_speed'])) {
      $cssVars[] = '--apex-offcanvas-speed: ' . (int) $settings['animation_speed'] . 'ms';
    }

    // Z-index.
    if (isset($settings['zindex'])) {
      $cssVars[] = '--apex-z-offcanvas: ' . (int) $settings['zindex'];
    }

    // Width settings - small screen.
    if (isset($settings['width_sm_min'])) {
      $cssVars[] = '--apex-offcanvas-width-sm-min: ' . (int) $settings['width_sm_min'] . 'px';
    }

    if (isset($settings['width_sm_max'])) {
      $cssVars[] = '--apex-offcanvas-width-sm-max: ' . (int) $settings['width_sm_max'] . 'px';
    }

    // Width settings - large screen.
    if (isset($settings['width_lg_min'])) {
      $cssVars[] = '--apex-offcanvas-width-lg-min: ' . (int) $settings['width_lg_min'] . 'px';
    }

    if (isset($settings['width_lg_max'])) {
      $cssVars[] = '--apex-offcanvas-width-lg-max: ' . (int) $settings['width_lg_max'] . 'px';
    }

    return implode('; ', $cssVars);
  }

}
