<?php

declare(strict_types=1);

namespace Drupal\apex_schemes\Service\SchemeEngine;

/**
 * Interface for OKLCH color space conversion.
 *
 * Converts between hex colors and OKLCH (Lightness, Chroma,
 * Hue) perceptually uniform color space. OKLCH provides
 * consistent lightness perception across all hues, making
 * it ideal for generating harmonious, accessible palettes.
 *
 * OKLCH components:
 * - L (Lightness): 0.0 = black, 1.0 = white
 * - C (Chroma): 0.0 = gray, ~0.4 = most vivid
 * - H (Hue): 0-360 degrees on color wheel
 *
 * @package Drupal\apex_schemes\Service\SchemeEngine
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface OklchConverterInterface {

  /**
   * Converts a hex color to OKLCH.
   *
   * @param string $hex
   *   Hex color string (e.g., '#1a5276').
   *
   * @return array{l: float, c: float, h: float}
   *   OKLCH values: l (0-1), c (0-~0.4), h (0-360).
   */
  public function hexToOklch(string $hex): array;

  /**
   * Converts OKLCH values to hex color.
   *
   * @param float $l
   *   Lightness (0.0 to 1.0).
   * @param float $c
   *   Chroma (0.0 to ~0.4).
   * @param float $h
   *   Hue (0 to 360 degrees).
   *
   * @return string
   *   Hex color string (e.g., '#1a5276').
   */
  public function oklchToHex(
    float $l,
    float $c,
    float $h,
  ): string;

  /**
   * Adjusts lightness of a hex color in OKLCH space.
   *
   * @param string $hex
   *   The source hex color.
   * @param float $targetL
   *   The target lightness (0.0 to 1.0).
   *
   * @return string
   *   The adjusted hex color.
   */
  public function adjustLightness(
    string $hex,
    float $targetL,
  ): string;

  /**
   * Shifts the hue of a hex color in OKLCH space.
   *
   * @param string $hex
   *   The source hex color.
   * @param float $degrees
   *   Degrees to shift (positive = clockwise).
   *
   * @return string
   *   The hue-shifted hex color.
   */
  public function shiftHue(
    string $hex,
    float $degrees,
  ): string;

  /**
   * The largest chroma sRGB can hold at a lightness and hue.
   *
   * A property of the OKLCH-to-sRGB boundary this class owns. `oklchToHex()`
   * clamps each channel independently, so an out-of-gamut request silently
   * shifts the hue; a caller asking for an absolute chroma must pass the
   * smaller of the two.
   *
   * @param float $l
   *   OKLCH lightness (0-1).
   * @param float $h
   *   OKLCH hue in degrees.
   *
   * @return float
   *   The maximum in-gamut chroma at that lightness and hue.
   */
  public function maxChroma(
    float $l,
    float $h,
  ): float;

  /**
   * Scales the chroma of a hex color in OKLCH space.
   *
   * @param string $hex
   *   The source hex color.
   * @param float $scale
   *   Scale factor (0.5 = half chroma, 2.0 = double).
   *
   * @return string
   *   The chroma-scaled hex color.
   */
  public function scaleChroma(
    string $hex,
    float $scale,
  ): string;

}
