<?php

declare(strict_types=1);

namespace Drupal\apex_schemes\Service\ColorScheme;

/**
 * Interface for color scheme accessibility validation.
 *
 * Provides pure color-math utilities for contrast ratio
 * calculation and WCAG accessibility validation.
 *
 * @package Drupal\apex_schemes\Service\ColorScheme
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface ColorSchemeAccessibilityValidatorInterface {

  /**
   * Calculates the contrast ratio between two colors.
   *
   * @param string $color1
   *   The first color (hex format).
   * @param string $color2
   *   The second color (hex format).
   *
   * @return float
   *   The contrast ratio.
   */
  public function calculateContrastRatio(
    string $color1,
    string $color2,
  ): float;

  /**
   * Validates color contrast ratios for accessibility.
   *
   * Checks background/text, background/heading,
   * background/link, button, and menu link pairs against
   * WCAG minimum contrast requirements.
   *
   * @param array<string, array<string, string>> $scheme
   *   The color scheme data keyed by region ID.
   *
   * @return array<int, array{region: string, pair: string, ratio: float, required: float, color1: string, color2: string}>
   *   An array of contrast issues found.
   */
  public function validateSchemeContrast(array $scheme): array;

}
