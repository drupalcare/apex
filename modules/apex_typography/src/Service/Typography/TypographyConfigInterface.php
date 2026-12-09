<?php

declare(strict_types=1);

namespace Drupal\apex_typography\Service\Typography;

use Drupal\apex_typography\ApexTypographyDefaults;

/**
 * Interface for typography configuration service.
 *
 * Provides access to typography settings including font sizes and date format.
 * Font sizes keep the unit the user entered. Default constants resolve to
 * \Drupal\apex_typography\ApexTypographyDefaults.
 *
 * Every read names the theme it is for. The page being rendered may use a
 * theme other than the site default (a sub-theme chosen per section by a
 * theme negotiator), so the caller passes the theme it is building for and
 * tags its output with that theme's settings.
 *
 * @package Drupal\apex_typography\Service\Typography
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface TypographyConfigInterface {

  /**
   * Default base font size in pixels for rem conversion.
   */
  public const BASE_FONT_SIZE = ApexTypographyDefaults::BASE_FONT_SIZE;

  /**
   * Default global font size in pixels.
   */
  public const DEFAULT_GLOBAL_FONT_SIZE = ApexTypographyDefaults::GLOBAL_FONT_SIZE;

  /**
   * Default site name font size in pixels (small screen).
   */
  public const DEFAULT_SITE_NAME_FONT_SIZE_SM = ApexTypographyDefaults::SITE_NAME_SM;

  /**
   * Default site name font size in pixels (large screen).
   */
  public const DEFAULT_SITE_NAME_FONT_SIZE_LG = ApexTypographyDefaults::SITE_NAME_LG;

  /**
   * Default page title font size in pixels (small screen).
   */
  public const DEFAULT_PAGE_TITLE_FONT_SIZE_SM = ApexTypographyDefaults::TITLE_SM;

  /**
   * Default page title font size in pixels (large screen).
   */
  public const DEFAULT_PAGE_TITLE_FONT_SIZE_LG = ApexTypographyDefaults::TITLE_LG;

  /**
   * Default line height (unitless).
   */
  public const DEFAULT_LINE_HEIGHT = ApexTypographyDefaults::LINE_HEIGHT;

  /**
   * Default date format.
   */
  public const DEFAULT_DATE_FORMAT = ApexTypographyDefaults::DATE_FORMAT;

  /**
   * Gets the global line height (unitless).
   *
   * @param string $themeName
   *   The machine name of the theme being rendered; its settings are read
   *   through core's theme settings provider.
   *
   * @return float
   *   The line height value (e.g., 1.5).
   */
  public function getLineHeight(string $themeName): float;

  /**
   * Gets the global font size numeric value only.
   *
   * @param string $themeName
   *   The machine name of the theme being rendered; its settings are read
   *   through core's theme settings provider.
   *
   * @return float
   *   The global font size value (without unit).
   */
  public function getGlobalFontSize(string $themeName): float;

  /**
   * Gets the global font size with unit.
   *
   * @param string $themeName
   *   The machine name of the theme being rendered; its settings are read
   *   through core's theme settings provider.
   *
   * @return string
   *   The global font size with unit (e.g., '16px' or '1rem').
   */
  public function getGlobalFontSizeWithUnit(string $themeName): string;

  /**
   * Gets the site name font size for small screens (numeric only).
   *
   * @param string $themeName
   *   The machine name of the theme being rendered; its settings are read
   *   through core's theme settings provider.
   *
   * @return float
   *   The site name font size for small screens.
   */
  public function getSiteNameFontSizeSm(string $themeName): float;

  /**
   * Gets the site name font size for large screens (numeric only).
   *
   * @param string $themeName
   *   The machine name of the theme being rendered; its settings are read
   *   through core's theme settings provider.
   *
   * @return float
   *   The site name font size for large screens.
   */
  public function getSiteNameFontSizeLg(string $themeName): float;

  /**
   * Gets the site name font size for small screens with unit.
   *
   * @param string $themeName
   *   The machine name of the theme being rendered; its settings are read
   *   through core's theme settings provider.
   *
   * @return string
   *   The font size with unit (e.g., '24px' or '1.5rem').
   */
  public function getSiteNameFontSizeSmWithUnit(string $themeName): string;

  /**
   * Gets the site name font size for large screens with unit.
   *
   * @param string $themeName
   *   The machine name of the theme being rendered; its settings are read
   *   through core's theme settings provider.
   *
   * @return string
   *   The font size with unit (e.g., '36px' or '2.25rem').
   */
  public function getSiteNameFontSizeLgWithUnit(string $themeName): string;

  /**
   * Gets the page title font size for small screens (numeric only).
   *
   * @param string $themeName
   *   The machine name of the theme being rendered; its settings are read
   *   through core's theme settings provider.
   *
   * @return float
   *   The page title font size for small screens.
   */
  public function getPageTitleFontSizeSm(string $themeName): float;

  /**
   * Gets the page title font size for large screens (numeric only).
   *
   * @param string $themeName
   *   The machine name of the theme being rendered; its settings are read
   *   through core's theme settings provider.
   *
   * @return float
   *   The page title font size for large screens.
   */
  public function getPageTitleFontSizeLg(string $themeName): float;

  /**
   * Gets the page title font size for small screens with unit.
   *
   * @param string $themeName
   *   The machine name of the theme being rendered; its settings are read
   *   through core's theme settings provider.
   *
   * @return string
   *   The font size with unit (e.g., '24px' or '1.5rem').
   */
  public function getPageTitleFontSizeSmWithUnit(string $themeName): string;

  /**
   * Gets the page title font size for large screens with unit.
   *
   * @param string $themeName
   *   The machine name of the theme being rendered; its settings are read
   *   through core's theme settings provider.
   *
   * @return string
   *   The font size with unit (e.g., '36px' or '2.25rem').
   */
  public function getPageTitleFontSizeLgWithUnit(string $themeName): string;

  /**
   * Gets the node date format.
   *
   * @param string $themeName
   *   The machine name of the theme being rendered; its settings are read
   *   through core's theme settings provider.
   *
   * @return string
   *   The date format machine name.
   */
  public function getDateFormat(string $themeName): string;

  /**
   * Converts pixels to rem units.
   *
   * @param float $px
   *   The pixel value to convert.
   *
   * @return float
   *   The rem value.
   */
  public function pxToRem(float $px): float;

  /**
   * Gets all typography settings as an array.
   *
   * @param string $themeName
   *   The machine name of the theme being rendered; its settings are read
   *   through core's theme settings provider.
   *
   * @return array{
   *   global_font_size: string,
   *   line_height: float,
   *   site_name_font_size_sm: string,
   *   site_name_font_size_lg: string,
   *   title_font_size_sm: string,
   *   title_font_size_lg: string,
   *   date_format: string,
   *   }
   *   Array with keys:
   *   - global_font_size: (string) Global font size with unit.
   *   - line_height: (float) Global line height (unitless).
   *   - site_name_font_size_sm: (string) Site name font size small with unit.
   *   - site_name_font_size_lg: (string) Site name font size large with unit.
   *   - title_font_size_sm: (string) Page title font size small with unit.
   *   - title_font_size_lg: (string) Page title font size large with unit.
   *   - date_format: (string) Date format machine name.
   */
  public function getAllSettings(string $themeName): array;

}
