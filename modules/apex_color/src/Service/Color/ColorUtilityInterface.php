<?php

declare(strict_types=1);

namespace Drupal\apex_color\Service\Color;

/**
 * Interface for color manipulation utilities.
 *
 * Color space conversion (hex to HSL), lightening and darkening, WCAG
 * contrast calculation and light/dark detection. apex_schemes depends on it.
 *
 * @package Drupal\apex_color\Service\Color
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface ColorUtilityInterface {

  /**
   * Converts a hex color to HSL format.
   *
   * @param string $hex
   *   The hex color (e.g., '#3498db' or '#fff').
   *
   * @return array{h: int, s: int, l: int}
   *   An array with keys:
   *   - h: (int) Hue (0-360)
   *   - s: (int) Saturation (0-100)
   *   - l: (int) Lightness (0-100)
   */
  public function hexToHsl(string $hex): array;

  /**
   * Converts HSL values to hex format.
   *
   * @param float $h
   *   Hue (0-360).
   * @param float $s
   *   Saturation (0-100).
   * @param float $l
   *   Lightness (0-100).
   *
   * @return string
   *   The hex color value (e.g., '#3498db').
   */
  public function hslToHex(float $h, float $s, float $l): string;

  /**
   * Lightens a color by a percentage.
   *
   * @param string $hex
   *   The hex color to lighten.
   * @param float $percent
   *   The percentage to lighten (0-100).
   *
   * @return string
   *   The lightened hex color.
   */
  public function lighten(string $hex, float $percent): string;

  /**
   * Darkens a color by a percentage.
   *
   * @param string $hex
   *   The hex color to darken.
   * @param float $percent
   *   The percentage to darken (0-100).
   *
   * @return string
   *   The darkened hex color.
   */
  public function darken(string $hex, float $percent): string;

  /**
   * Calculates the contrast ratio between two colors.
   *
   * Uses the WCAG 2.1 formula for relative luminance and contrast ratio.
   *
   * @param string $color1
   *   The first hex color.
   * @param string $color2
   *   The second hex color.
   *
   * @return float
   *   The contrast ratio (1.0 to 21.0).
   */
  public function calculateContrastRatio(string $color1, string $color2): float;

  /**
   * Adjusts a color to ensure WCAG AA compliance with a background.
   *
   * Iteratively adjusts the foreground color until it meets the minimum
   * contrast ratio requirement. If adjustment fails, returns black or white.
   *
   * @param string $foreground
   *   The foreground color to adjust (hex format).
   * @param string $background
   *   The background color (hex format).
   * @param float $minRatio
   *   The minimum contrast ratio required (default 4.5 for AA normal text).
   *
   * @return string
   *   The adjusted foreground color in hex format.
   */
  public function ensureContrast(string $foreground, string $background, float $minRatio = 4.5): string;

  /**
   * Normalizes a hex color to 6-digit lowercase format with hash.
   *
   * Handles 3-digit shorthand (e.g., '#fff' → '#ffffff') and
   * validates the color format.
   *
   * @param string $hex
   *   The hex color to normalize.
   *
   * @return string
   *   The normalized hex color (e.g., '#3498db').
   *   Returns '#666666' if input is invalid.
   */
  public function normalizeHexColor(string $hex): string;

  /**
   * Detects whether a color suggests a light or dark theme.
   *
   * Uses the luminance (lightness) value to determine theme type.
   * Colors with lightness >= 50% are considered light.
   *
   * @param string $hex
   *   The hex color to analyze.
   *
   * @return string
   *   'light' if the color is light (luminance >= 50),
   *   'dark' if the color is dark (luminance < 50).
   */
  public function detectThemeType(string $hex): string;

  /**
   * Calculates the relative luminance of a color.
   *
   * Uses the WCAG 2.1 formula for relative luminance.
   *
   * @param string $hex
   *   The hex color.
   *
   * @return float
   *   The relative luminance (0.0 to 1.0).
   */
  public function getRelativeLuminance(string $hex): float;

  /**
   * Generates a random hex color.
   *
   * @return string
   *   A random hex color (e.g., '#a3c4f2').
   */
  public function generateRandomColor(): string;

  /**
   * Checks if a color meets WCAG AA contrast requirement.
   *
   * @param string $foreground
   *   The foreground color (hex format).
   * @param string $background
   *   The background color (hex format).
   * @param float $minRatio
   *   The minimum contrast ratio (default 4.5 for AA normal text).
   *
   * @return bool
   *   TRUE if contrast meets or exceeds minimum ratio.
   */
  public function meetsContrastRequirement(string $foreground, string $background, float $minRatio = 4.5): bool;

}
