<?php

declare(strict_types=1);

namespace Drupal\apex_typography\Service\Typography;

use Drupal\apex\Service\Security\CssDimensionSanitizerInterface;
use Drupal\apex_typography\ApexTypographyDefaults;
use Drupal\Core\Extension\ThemeSettingsProvider;

/**
 * Provides typography configuration service.
 *
 * Retrieves typography settings for the theme the caller names, through
 * core's ThemeSettingsProvider (the canonical runtime reader, see
 * docs/architecture/SOURCE-OF-TRUTH.md). It used to read the site's default
 * theme, so a page rendered in another theme got the default theme's sizes
 * under the rendered theme's cache tag. Font-size values go
 * into inline CSS custom properties, so every value+unit pair passes through
 * the shared CSS dimension sanitizer: unit allowlisted to px/rem, number
 * clamped against the bound for the stored unit (from the same
 * ApexTypographyDefaults range the form uses; "6" is sane in rem and absurd
 * in px).
 *
 * @package Drupal\apex_typography\Service\Typography
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final readonly class TypographyConfig implements TypographyConfigInterface {

  /**
   * Constructs a TypographyConfig service.
   *
   * @param \Drupal\Core\Extension\ThemeSettingsProvider $themeSettingsProvider
   *   Core's theme settings provider.
   * @param \Drupal\apex\Service\Security\CssDimensionSanitizerInterface $cssDimensionSanitizer
   *   The CSS dimension sanitizer (allowlists units, clamps ranges).
   */
  public function __construct(
    private ThemeSettingsProvider $themeSettingsProvider,
    private CssDimensionSanitizerInterface $cssDimensionSanitizer,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function getLineHeight(string $themeName): float {
    // Unitless, so it clamps as a number rather than a length.
    return $this->cssDimensionSanitizer->sanitizeNumber(
      $this->getThemeSetting('typography__line_height', $themeName),
      ApexTypographyDefaults::LINE_HEIGHT_MIN,
      ApexTypographyDefaults::LINE_HEIGHT_MAX,
      self::DEFAULT_LINE_HEIGHT,
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getGlobalFontSize(string $themeName): float {
    $value = $this->getThemeSetting('typography__base_size_value', $themeName);
    return is_numeric($value) ? (float) $value : self::DEFAULT_GLOBAL_FONT_SIZE;
  }

  /**
   * {@inheritdoc}
   */
  public function getGlobalFontSizeWithUnit(string $themeName): string {
    return $this->sanitizeFontSize(
      'typography__base_size',
      $this->getThemeSetting('typography__base_size_value', $themeName),
      $this->getThemeSetting('typography__base_size_unit', $themeName),
      self::DEFAULT_GLOBAL_FONT_SIZE . ApexTypographyDefaults::SIZE_UNIT,
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getSiteNameFontSizeSm(string $themeName): float {
    $value = $this->getThemeSetting('typography__site_name_font_size_sm', $themeName);
    return is_numeric($value) ? (float) $value : self::DEFAULT_SITE_NAME_FONT_SIZE_SM;
  }

  /**
   * {@inheritdoc}
   */
  public function getSiteNameFontSizeLg(string $themeName): float {
    $value = $this->getThemeSetting('typography__site_name_font_size_lg', $themeName);
    return is_numeric($value) ? (float) $value : self::DEFAULT_SITE_NAME_FONT_SIZE_LG;
  }

  /**
   * {@inheritdoc}
   */
  public function getSiteNameFontSizeSmWithUnit(string $themeName): string {
    return $this->sanitizeFontSize(
      'typography__site_name_font_size',
      $this->getThemeSetting('typography__site_name_font_size_sm', $themeName),
      $this->getThemeSetting('typography__site_name_unit', $themeName),
      self::DEFAULT_SITE_NAME_FONT_SIZE_SM . ApexTypographyDefaults::SIZE_UNIT,
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getSiteNameFontSizeLgWithUnit(string $themeName): string {
    return $this->sanitizeFontSize(
      'typography__site_name_font_size',
      $this->getThemeSetting('typography__site_name_font_size_lg', $themeName),
      $this->getThemeSetting('typography__site_name_unit', $themeName),
      self::DEFAULT_SITE_NAME_FONT_SIZE_LG . ApexTypographyDefaults::SIZE_UNIT,
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getPageTitleFontSizeSm(string $themeName): float {
    $value = $this->getThemeSetting('typography__title_font_size_sm', $themeName);
    return is_numeric($value) ? (float) $value : self::DEFAULT_PAGE_TITLE_FONT_SIZE_SM;
  }

  /**
   * {@inheritdoc}
   */
  public function getPageTitleFontSizeLg(string $themeName): float {
    $value = $this->getThemeSetting('typography__title_font_size_lg', $themeName);
    return is_numeric($value) ? (float) $value : self::DEFAULT_PAGE_TITLE_FONT_SIZE_LG;
  }

  /**
   * {@inheritdoc}
   */
  public function getPageTitleFontSizeSmWithUnit(string $themeName): string {
    return $this->sanitizeFontSize(
      'typography__title_font_size',
      $this->getThemeSetting('typography__title_font_size_sm', $themeName),
      $this->getThemeSetting('typography__title_unit', $themeName),
      self::DEFAULT_PAGE_TITLE_FONT_SIZE_SM . ApexTypographyDefaults::SIZE_UNIT,
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getPageTitleFontSizeLgWithUnit(string $themeName): string {
    return $this->sanitizeFontSize(
      'typography__title_font_size',
      $this->getThemeSetting('typography__title_font_size_lg', $themeName),
      $this->getThemeSetting('typography__title_unit', $themeName),
      self::DEFAULT_PAGE_TITLE_FONT_SIZE_LG . ApexTypographyDefaults::SIZE_UNIT,
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getDateFormat(string $themeName): string {
    $value = $this->getThemeSetting('typography__date_format', $themeName);
    return is_string($value) && $value !== '' ? $value : self::DEFAULT_DATE_FORMAT;
  }

  /**
   * {@inheritdoc}
   */
  public function pxToRem(float $px): float {
    return round($px / self::BASE_FONT_SIZE, 4);
  }

  /**
   * {@inheritdoc}
   */
  public function getAllSettings(string $themeName): array {
    return [
      'global_font_size' => $this->getGlobalFontSizeWithUnit($themeName),
      'line_height' => $this->getLineHeight($themeName),
      'site_name_font_size_sm' => $this->getSiteNameFontSizeSmWithUnit($themeName),
      'site_name_font_size_lg' => $this->getSiteNameFontSizeLgWithUnit($themeName),
      'title_font_size_sm' => $this->getPageTitleFontSizeSmWithUnit($themeName),
      'title_font_size_lg' => $this->getPageTitleFontSizeLgWithUnit($themeName),
      'date_format' => $this->getDateFormat($themeName),
    ];
  }

  /**
   * Sanitizes a font-size value+unit pair for inline CSS emission.
   *
   * Non-scalar, non-numeric or disallowed-unit input returns the safe
   * fallback, so hand-edited config never reaches the style block.
   *
   * @param string $name
   *   The font-size setting base name, which selects the bounds category.
   * @param mixed $value
   *   The raw font-size number from theme settings.
   * @param mixed $unit
   *   The raw unit string from theme settings.
   * @param string $fallback
   *   A known-safe "<number><unit>" font size used when input is invalid.
   *
   * @return string
   *   A canonical, allowlisted, clamped CSS length.
   */
  private function sanitizeFontSize(
    string $name,
    mixed $value,
    mixed $unit,
    string $fallback,
  ): string {
    $unit = is_string($unit) && $unit !== ''
      ? $unit
      : ApexTypographyDefaults::SIZE_UNIT;
    $raw = is_scalar($value) ? $value . $unit : $fallback;
    $range = ApexTypographyDefaults::dimensionRange($name);

    return $this->cssDimensionSanitizer->sanitizeLength(
      $raw,
      ['px', 'rem'],
      $range->minFor($unit),
      $range->maxFor($unit),
      $fallback,
    );
  }

  /**
   * Gets a theme setting value for one theme.
   *
   * @param string $name
   *   The setting name.
   * @param string $themeName
   *   The theme machine name.
   *
   * @return mixed
   *   The setting value or NULL if not set.
   */
  private function getThemeSetting(string $name, string $themeName): mixed {
    return $this->themeSettingsProvider->getSetting($name, $themeName);
  }

}
