<?php

declare(strict_types=1);

namespace Drupal\apex_region_backgrounds;

/**
 * Canonical default values for region background settings.
 *
 * Single source of truth for the behavior-neutral defaults used by the
 * RegionBackgroundSettings constructor, the read-defaults in
 * RegionBackgroundSettingsLoader, and the `#default_value` fallbacks in
 * RegionBackgroundFormBuilder; RegionBackgroundsDefaultsDriftTest guards
 * agreement.
 *
 * These are plain `const`s so they remain constant expressions usable as
 * default parameter values.
 *
 * @package Drupal\apex_region_backgrounds
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class RegionBackgroundsDefaults {

  /**
   * Base / gradient-stop-1 opacity percent (0..100).
   */
  public const COLOR_OPACITY = 100;

  /**
   * Gradient angle in degrees (0..360).
   */
  public const GRADIENT_ANGLE = 180;

  /**
   * Gradient stop 2 opacity percent (0..100).
   */
  public const GRADIENT_OPACITY_2 = 100;

  /**
   * CSS background-size token.
   */
  public const IMAGE_SIZE = 'cover';

  /**
   * Horizontal focal point percent (0..100).
   */
  public const IMAGE_POSITION_X = 50;

  /**
   * Vertical focal point percent (0..100).
   */
  public const IMAGE_POSITION_Y = 50;

  /**
   * CSS background-repeat token.
   */
  public const IMAGE_REPEAT = 'no-repeat';

  /**
   * CSS background-blend-mode token.
   */
  public const BLEND_MODE = 'normal';

}
