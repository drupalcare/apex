<?php

declare(strict_types=1);

namespace Drupal\apex_font\Service\Font;

use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\Core\Extension\ThemeSettingsProvider;

/**
 * Builds per-font typography CSS from YAML font definitions.
 *
 * Generates CSS custom properties for each selected font's family, fallback,
 * letter-spacing and line-height from the selected fonts' YAML data, and the
 * utility class of each selected font. The output is injected inline in the
 * apex.base cascade layer by ApexFontHooks.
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
   * Maps font slot to its theme setting key, in output order.
   *
   * Which font list each slot reads is FontDataProviderInterface::SLOT_LISTS,
   * resolved through FontDataProviderInterface::resolveSlotFont().
   *
   * @var array<string, string>
   */
  private const CATEGORY_SETTINGS = [
    FontDataProviderInterface::SLOT_GLOBAL => FontAttacherInterface::SETTING_GLOBAL_FONT,
    FontDataProviderInterface::SLOT_HEADING => FontAttacherInterface::SETTING_HEADING_FONT,
    FontDataProviderInterface::SLOT_SITE_NAME => FontAttacherInterface::SETTING_SITE_NAME_FONT,
    FontDataProviderInterface::SLOT_TITLE => FontAttacherInterface::SETTING_PAGE_TITLE_FONT,
    FontDataProviderInterface::SLOT_SPECIAL => FontAttacherInterface::SETTING_SPECIAL_FONT,
  ];

  /**
   * Maps font slot to its CSS letter-spacing variable name.
   *
   * The special slot has none.
   *
   * @var array<string, string>
   */
  private const SPACING_VARIABLES = [
    FontDataProviderInterface::SLOT_GLOBAL => '--apex-font-body-spacing',
    FontDataProviderInterface::SLOT_HEADING => '--apex-font-heading-spacing',
    FontDataProviderInterface::SLOT_SITE_NAME => '--apex-font-site-name-spacing',
    FontDataProviderInterface::SLOT_TITLE => '--apex-font-title-spacing',
  ];

  /**
   * Slots whose selected font also gets its utility class.
   *
   * The page title has none: its font is reached through the site-name
   * font's class.
   *
   * @var list<string>
   */
  private const CLASS_SLOTS = [
    FontDataProviderInterface::SLOT_GLOBAL,
    FontDataProviderInterface::SLOT_HEADING,
    FontDataProviderInterface::SLOT_SITE_NAME,
    FontDataProviderInterface::SLOT_SPECIAL,
  ];

  /**
   * A font ID that may be written as a CSS class selector.
   */
  private const FONT_ID_PATTERN = '/^[a-z0-9-]+\z/';

  /**
   * A family name that may be written without quotes (a CSS identifier).
   */
  private const BARE_FAMILY_PATTERN = '/^[A-Za-z][A-Za-z0-9-]*\z/';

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
    $classRules = [];

    foreach (self::CATEGORY_SETTINGS as $slot => $settingKey) {
      // @phpstan-ignore function.alreadyNarrowedType
      if (!is_string($slot)) {
        continue;
      }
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

      $resolved = $this->dataProvider->resolveSlotFont($fontId, $slot);
      if ($resolved === NULL) {
        continue;
      }
      $fontDef = $resolved['definition'];

      // Letter-spacing: use body spacing for global, heading spacing for
      // others.
      $spacingKey = $slot === FontDataProviderInterface::SLOT_GLOBAL ? 'body' : 'heading';
      $letterSpacing = $fontDef['letter_spacing'][$spacingKey] ?? 'normal';

      if (isset(self::SPACING_VARIABLES[$slot])) {
        $rootVars[self::SPACING_VARIABLES[$slot]] = $letterSpacing;
      }

      // Line-height adjustment: only from the global (body) font.
      if ($slot === FontDataProviderInterface::SLOT_GLOBAL) {
        $xHeightRatio = $fontDef['x_height_ratio'] ?? NULL;
        if ($xHeightRatio !== NULL && $xHeightRatio > 0) {
          $adjust = self::REFERENCE_X_HEIGHT / (float) $xHeightRatio;
          $adjust = max(self::LH_ADJUST_MIN, min(self::LH_ADJUST_MAX, $adjust));
          $rootVars['--apex-font-lh-adjust'] = (string) round($adjust, 4);
        }
      }

      // Family and fallback, as the YAML `family` and `fallback` keys hold
      // them. Both are written unescaped into CSS, so they are checked here
      // against the same rules FontDataProvider applies at load time:
      // LABEL_PATTERN for the family, GENERIC_FAMILIES for the fallback.
      // apex_performance's FontMetricOverridesBuilder may override the
      // fallback property unlayered with a metric-adjusted face.
      $family = $fontDef['family'] ?? NULL;
      $fallback = $fontDef['fallback'] ?? NULL;
      // The family block runs last in the loop, so this skip drops nothing
      // else.
      if (!FontDataProvider::isAllowedLabel($family)
        || !in_array($fallback, FontDataProvider::GENERIC_FAMILIES, TRUE)) {
        continue;
      }
      $familyVar = '--apex-font-' . $slot;
      $fallbackVar = $familyVar . '-fallback';
      $rootVars[$familyVar] = "'" . $family . "'";
      $rootVars[$fallbackVar] = $fallback;

      // Utility class, one per distinct font: the first slot in
      // CATEGORY_SETTINGS order names its fallback variable.
      if (in_array($slot, self::CLASS_SLOTS, TRUE)
        && !isset($classRules[$fontId])
        && preg_match(self::FONT_ID_PATTERN, $fontId) === 1) {
        $familyToken = preg_match(self::BARE_FAMILY_PATTERN, $family) === 1
          ? $family
          : "'" . $family . "'";
        $classRules[$fontId] = '.' . $fontId . '{font-family:' . $familyToken
          . ', var(' . $fallbackVar . ', ' . $fallback . ')}';
      }
    }

    if ($rootVars === []) {
      return '';
    }

    $declarations = [];
    foreach ($rootVars as $name => $value) {
      $declarations[] = $name . ':' . $value;
    }

    return ':root{' . implode(';', $declarations) . '}' . implode('', $classRules);
  }

}
