<?php

declare(strict_types=1);

namespace Drupal\apex_font\Service\Font;

use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\Core\Extension\ThemeSettingsProvider;

/**
 * Builds per-font typography CSS from YAML font definitions.
 *
 * Generates CSS custom properties for letter-spacing and line-height from the
 * selected fonts' YAML data.
 *
 * Letter-spacing: the YAML letter_spacing.body / .heading values.
 *
 * Line-height adjustment: reference / x_height_ratio, clamped to
 * [0.92, 1.08].
 *
 * @package Drupal\apex_font\Service\Font
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class FontTypographyBuilder implements FontTypographyBuilderInterface {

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
  ];

  /**
   * Maps category to its FontDataProvider category constant.
   *
   * The page title reads the site-name font definitions via
   * CATEGORY_PAGE_TITLE (one shared display-font catalog). Kept in step with
   * FontMetricOverridesBuilder::DATA_CATEGORIES.
   *
   * @var array<string, string>
   */
  private const DATA_CATEGORIES = [
    'global' => FontDataProviderInterface::CATEGORY_GLOBAL,
    'heading' => FontDataProviderInterface::CATEGORY_HEADING,
    'site-name' => FontDataProviderInterface::CATEGORY_SITE_NAME,
    'title' => FontDataProviderInterface::CATEGORY_PAGE_TITLE,
  ];

  /**
   * Maps category to its CSS letter-spacing variable name.
   *
   * @var array<string, string>
   */
  private const SPACING_VARIABLES = [
    'global' => '--apex-font-body-spacing',
    'heading' => '--apex-font-heading-spacing',
    'site-name' => '--apex-font-site-name-spacing',
    'title' => '--apex-font-title-spacing',
  ];

  /**
   * Categories whose font family is written here, not by application CSS.
   *
   * The other categories ship a per-font style sheet that writes their family
   * property; the page title ships none (see
   * FontDataProviderInterface::CATEGORY_PAGE_TITLE).
   *
   * @var array<string, string>
   */
  private const FAMILY_VARIABLES = [
    'title' => '--apex-font-title',
  ];

  /**
   * Constructs the FontTypographyBuilder.
   *
   * @param \Drupal\apex_font\Service\Font\FontDataProviderInterface $dataProvider
   *   The font data provider for YAML lookups.
   * @param \Drupal\apex\Service\ThemeDetectionServiceInterface $themeDetection
   *   The theme detection service.
   * @param \Drupal\Core\Extension\ThemeSettingsProvider $themeSettingsProvider
   *   The theme settings provider.
   */
  public function __construct(
    private readonly FontDataProviderInterface $dataProvider,
    private readonly ThemeDetectionServiceInterface $themeDetection,
    private readonly ThemeSettingsProvider $themeSettingsProvider,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function buildTypographyCss(): string {
    $themeName = $this->themeDetection->getActiveThemeName();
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
      $fontDef = $this->dataProvider->getFontDefinition($fontId, $dataCategory);
      if ($fontDef === NULL) {
        continue;
      }

      // Letter-spacing: use body spacing for global, heading spacing for
      // others.
      $spacingKey = $category === 'global' ? 'body' : 'heading';
      $letterSpacing = $fontDef['letter_spacing'][$spacingKey] ?? 'normal';

      $varName = self::SPACING_VARIABLES[$category];
      $rootVars[$varName] = $letterSpacing;

      // Font family, for categories with no application CSS. The *-fallback
      // property is owned by apex_performance's FontMetricOverridesBuilder.
      // The label is written unescaped into a CSS string; it is safe because
      // FontDataProvider drops any font whose label fails LABEL_PATTERN.
      if (isset(self::FAMILY_VARIABLES[$category])) {
        $label = $fontDef['label'] ?? '';
        if (is_string($label) && $label !== '') {
          $rootVars[self::FAMILY_VARIABLES[$category]] = "'" . $label . "'";
        }
      }

      // Line-height adjustment: only from the global (body) font.
      if ($category === 'global') {
        $xHeightRatio = $fontDef['x_height_ratio'] ?? NULL;
        if ($xHeightRatio !== NULL && $xHeightRatio > 0) {
          $adjust = self::REFERENCE_X_HEIGHT / (float) $xHeightRatio;
          $adjust = max(self::LH_ADJUST_MIN, min(self::LH_ADJUST_MAX, $adjust));
          $rootVars['--apex-font-lh-adjust'] = (string) round($adjust, 4);
        }
      }
    }

    if ($rootVars === []) {
      return '';
    }

    $declarations = [];
    foreach ($rootVars as $name => $value) {
      $declarations[] = $name . ':' . $value;
    }

    return ':root{' . implode(';', $declarations) . '}';
  }

}
