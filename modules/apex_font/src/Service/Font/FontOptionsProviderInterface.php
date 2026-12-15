<?php

declare(strict_types=1);

namespace Drupal\apex_font\Service\Font;

/**
 * Interface for Font Options Provider service.
 *
 * Provides select options for font selection in theme settings forms.
 *
 * @package Drupal\apex_font\Service\Font
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface FontOptionsProviderInterface {

  /**
   * Gets global font select options.
   *
   * @return array<string, string>
   *   Array of font key => label for select options.
   */
  public function getGlobalFontOptions(): array;

  /**
   * Gets heading font select options: the heading fonts only.
   *
   * @return array<string, string>
   *   Array of font key => label for select options.
   */
  public function getHeadingFontOptions(): array;

  /**
   * Gets site name font select options.
   *
   * Also used for page title fonts.
   *
   * @return array<string, string>
   *   Array of font key => label for select options.
   */
  public function getSiteNameFontOptions(): array;

  /**
   * Gets page title font select options.
   *
   * Same as site name fonts (shared list).
   *
   * @return array<string, string>
   *   Array of font key => label for select options.
   */
  public function getPageTitleFontOptions(): array;

  /**
   * Gets special font select options.
   *
   * @return array<string, string>
   *   Array of font key => label for select options.
   */
  public function getSpecialFontOptions(): array;

  /**
   * Gets Font Awesome version select options.
   *
   * @return array<string, string>
   *   Array of version key => label for select options.
   */
  public function getFontAwesomeOptions(): array;

  /**
   * Gets the Material Symbols style options for a select element.
   *
   * @return array<string, string>
   *   Options keyed by style key, plus a 'none' entry.
   */
  public function getMaterialSymbolsOptions(): array;

  /**
   * Gets detailed font information for all fonts in a category.
   *
   * Returns structured metadata for building admin UI info cards,
   * including readability grades, optical class, designer credits,
   * letter spacing recommendations, and usage descriptions.
   *
   * @param string $category
   *   The font category (global, heading, site-name, special).
   *
   * @return array<string, array<string, mixed>>
   *   Array keyed by font option key ('apex-{fontId}') with keys:
   *   - label: (string) Font name
   *   - generic: (string) CSS generic family
   *   - optical_class: (string) Optical classification
   *   - readability: (string) Readability grade (A-D)
   *   - variable: (bool) Whether variable font exists
   *   - best_for: (string) Usage recommendation
   *   - designer: (string) Designer credit
   *   - letter_spacing: (array) body/heading spacing recommendations
   */
  public function getFontInfoByCategory(string $category): array;

}
