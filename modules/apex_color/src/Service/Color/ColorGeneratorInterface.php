<?php

declare(strict_types=1);

namespace Drupal\apex_color\Service\Color;

/**
 * Interface for generating complete color sets.
 *
 * Generates WCAG-compliant color sets for theme regions from a single base
 * color.
 *
 * @package Drupal\apex_color\Service\Color
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface ColorGeneratorInterface {

  /**
   * Available harmony types for color generation.
   *
   * @var array<string, string>
   */
  public const HARMONY_TYPES = [
    'complementary' => 'Complementary (opposite colors)',
    'analogous' => 'Analogous (adjacent colors)',
    'triadic' => 'Triadic (evenly spaced)',
    'split_complementary' => 'Split Complementary',
    'tetradic' => 'Tetradic (rectangle)',
    'monochromatic' => 'Monochromatic (single hue)',
  ];

  /**
   * Generates all 15 region colors from a base color.
   *
   * Ensures WCAG AA compliance for all text-on-background combinations.
   *
   * @param string $baseColor
   *   The base color in hex format (e.g., '#3498db').
   * @param string $themeType
   *   The theme type: 'light', 'dark', or 'auto' (auto-detect from base).
   *   - 'light': Light backgrounds with dark text
   *   - 'dark': Dark backgrounds with light text
   *   - 'auto': Detect from base color luminance (default)
   *
   * @return array<string, string>
   *   An associative array with all 15 color keys:
   *   - background: Region background color
   *   - text: Body text color
   *   - heading: Heading text color
   *   - link: Link color
   *   - link_hover: Link hover color
   *   - border: Border color
   *   - form_background: Form element background
   *   - menu_link_text: Menu link text color
   *   - menu_link_text_hover: Menu link hover text color
   *   - menu_link_bg: Menu link background
   *   - menu_link_bg_hover: Menu link hover background
   *   - button_text: Button text color
   *   - button_text_hover: Button hover text color
   *   - button_bg: Button background
   *   - button_bg_hover: Button hover background
   */
  public function generateRegionColors(string $baseColor, string $themeType = 'auto'): array;

  /**
   * Generates a harmonious color palette from a base color.
   *
   * @param string $baseColor
   *   The base color in hex format (e.g., '#3498db').
   * @param string $harmonyType
   *   The harmony type to use (see HARMONY_TYPES constant).
   * @param int $count
   *   The number of colors to generate.
   *
   * @return string[]
   *   An array of hex color values.
   */
  public function generatePalette(string $baseColor, string $harmonyType, int $count = 5): array;

  /**
   * Generates apex_page (default/global) colors from a base color.
   *
   * Page wrapper colors are the cascade root that all regions inherit.
   *
   * @param string $baseColor
   *   The base color in hex format (e.g., '#3498db').
   * @param string $themeType
   *   The theme type: 'light', 'dark', or 'auto'.
   *
   * @return array<string, string>
   *   An associative array with all 15 color keys.
   */
  public function generatePageWrapperColors(string $baseColor, string $themeType = 'auto'): array;

  /**
   * Generates colors for all regions from a base color.
   *
   * Uses color harmony for variety while maintaining accessibility.
   *
   * @param string $baseColor
   *   The base color in hex format.
   * @param string $harmonyType
   *   The harmony type to use for palette generation.
   *
   * @return array<string, array<string, string>>
   *   An associative array of region IDs to color arrays.
   *   Each color array contains the 15 CSS variable values.
   */
  public function generateScheme(string $baseColor, string $harmonyType = 'complementary'): array;

  /**
   * Gets available harmony types.
   *
   * @return array<string, string>
   *   An associative array of harmony type IDs to human-readable labels.
   */
  public function getHarmonyTypes(): array;

}
