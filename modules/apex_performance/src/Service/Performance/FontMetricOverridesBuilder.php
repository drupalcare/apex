<?php

declare(strict_types=1);

namespace Drupal\apex_performance\Service\Performance;

use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex_font\Service\Font\FontAttacherInterface;
use Drupal\apex_font\Service\Font\FontDataProviderInterface;
use Drupal\Core\Extension\ThemeSettingsProvider;

/**
 * Builds @font-face fallback CSS with metric overrides.
 *
 * Generates CSS `@font-face` declarations for system fallback fonts
 * with `size-adjust`, `ascent-override`, and `descent-override` to
 * eliminate Cumulative Layout Shift (CLS) caused by font swapping.
 *
 * Reads per-font Capsize metrics from the YAML font definitions and
 * generates a separate fallback @font-face for each active font category,
 * using the exact metrics for the selected font.
 *
 * @package Drupal\apex_performance\Service\Performance
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 *
 * @see https://developer.chrome.com/blog/font-fallbacks
 */
final class FontMetricOverridesBuilder implements FontMetricOverridesBuilderInterface {

  /**
   * Font categories and their CSS fallback variable names.
   *
   * @var array<string, string>
   */
  private const FALLBACK_VARIABLES = [
    'global' => '--apex-font-global-fallback',
    'heading' => '--apex-font-heading-fallback',
    'site-name' => '--apex-font-site-name-fallback',
    'title' => '--apex-font-title-fallback',
    'special' => '--apex-font-special-fallback',
  ];

  /**
   * Maps font category to its theme setting key.
   *
   * @var array<string, string>
   */
  private const CATEGORY_SETTINGS = [
    'global' => FontAttacherInterface::SETTING_GLOBAL_FONT,
    'heading' => FontAttacherInterface::SETTING_HEADING_FONT,
    'site-name' => FontAttacherInterface::SETTING_SITE_NAME_FONT,
    'title' => FontAttacherInterface::SETTING_PAGE_TITLE_FONT,
    'special' => FontAttacherInterface::SETTING_SPECIAL_FONT,
  ];

  /**
   * Maps font category to its FontDataProvider category constant.
   *
   * The page title reads the same definitions as the site name; it uses
   * CATEGORY_PAGE_TITLE so this map agrees with FontTypographyBuilder's.
   *
   * @var array<string, string>
   */
  private const DATA_CATEGORIES = [
    'global' => FontDataProviderInterface::CATEGORY_GLOBAL,
    'heading' => FontDataProviderInterface::CATEGORY_HEADING,
    'site-name' => FontDataProviderInterface::CATEGORY_SITE_NAME,
    'title' => FontDataProviderInterface::CATEGORY_PAGE_TITLE,
    'special' => FontDataProviderInterface::CATEGORY_SPECIAL,
  ];

  /**
   * Constructs the FontMetricOverridesBuilder.
   *
   * @param \Drupal\apex_performance\Service\Performance\PerformanceSettingsReaderInterface $settings
   *   The performance settings reader.
   * @param \Drupal\apex_font\Service\Font\FontDataProviderInterface $dataProvider
   *   The font data provider for YAML metric lookups.
   * @param \Drupal\apex\Service\ThemeDetectionServiceInterface $themeDetection
   *   The theme detection service.
   * @param \Drupal\Core\Extension\ThemeSettingsProvider $themeSettingsProvider
   *   The theme settings provider.
   */
  public function __construct(
    private readonly PerformanceSettingsReaderInterface $settings,
    private readonly FontDataProviderInterface $dataProvider,
    private readonly ThemeDetectionServiceInterface $themeDetection,
    private readonly ThemeSettingsProvider $themeSettingsProvider,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function buildOverrideCss(): string {
    if (!$this->settings->isFontMetricOverridesEnabled()) {
      return '';
    }

    $themeName = $this->themeDetection->getActiveThemeName();
    $fontFaces = [];
    $rootVars = [];

    foreach (self::CATEGORY_SETTINGS as $category => $settingKey) {
      $settingValue = $this->themeSettingsProvider
        ->getSetting($settingKey, $themeName);
      if (empty($settingValue) || !is_string($settingValue)) {
        continue;
      }

      // Extract font ID from setting value (e.g., 'apex-roboto' -> 'roboto').
      if (!str_starts_with($settingValue, 'apex-')) {
        continue;
      }
      $fontId = substr($settingValue, 5);

      $dataCategory = self::DATA_CATEGORIES[$category];
      $metrics = $this->dataProvider->getMetricOverrides($fontId, $dataCategory);
      if ($metrics === NULL) {
        continue;
      }

      $sizeAdjust = $metrics['size_adjust'] ?? NULL;
      $ascent = $metrics['ascent_override'] ?? NULL;
      $descent = $metrics['descent_override'] ?? NULL;

      if ($sizeAdjust === NULL || $ascent === NULL || $descent === NULL) {
        continue;
      }

      // Determine the fallback system font based on generic family.
      $fontDef = $this->dataProvider->getFontDefinition($fontId, $dataCategory);
      $generic = $fontDef['generic'] ?? 'sans-serif';
      $fallbackName = 'apex-fallback-' . $category;
      $systemFont = match ($generic) {
        'serif' => 'Times New Roman',
        default => 'Arial',
      };

      // Build per-category @font-face with exact metrics.
      $fontFaces[] = '@font-face{'
        . 'font-family:"' . $fallbackName . '";'
        . 'src:local("' . $systemFont . '");'
        . 'size-adjust:' . $sizeAdjust . '%;'
        . 'ascent-override:' . $ascent . '%;'
        . 'descent-override:' . $descent . '%'
        . '}';

      // Override category fallback variable to use metric-adjusted font.
      $varName = self::FALLBACK_VARIABLES[$category];
      $rootVars[] = $varName . ':"' . $fallbackName . '",' . $generic;
    }

    if ($fontFaces === []) {
      return '';
    }

    $css = implode('', $fontFaces);
    $css .= ':root{' . implode(';', $rootVars) . '}';

    return $css;
  }

}
