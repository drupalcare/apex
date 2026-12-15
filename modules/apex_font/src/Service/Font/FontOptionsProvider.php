<?php

declare(strict_types=1);

namespace Drupal\apex_font\Service\Font;

use Drupal\Core\StringTranslation\TranslationInterface;

/**
 * Provides font select options for theme settings forms.
 *
 * Transforms font data into select option arrays suitable for
 * Drupal Form API select elements.
 *
 * @package Drupal\apex_font\Service\Font
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class FontOptionsProvider implements FontOptionsProviderInterface {

  /**
   * Constructs a FontOptionsProvider service.
   *
   * @param \Drupal\apex_font\Service\Font\FontDataProviderInterface $dataProvider
   *   The font data provider service.
   * @param \Drupal\Core\StringTranslation\TranslationInterface $stringTranslation
   *   The string translation service.
   */
  public function __construct(
    private readonly FontDataProviderInterface $dataProvider,
    private readonly TranslationInterface $stringTranslation,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function getGlobalFontOptions(): array {
    return $this->slotOptions(FontDataProviderInterface::SLOT_GLOBAL);
  }

  /**
   * {@inheritdoc}
   */
  public function getHeadingFontOptions(): array {
    // The heading fonts only. A global font for headings has its own select
    // (ThemeSettingsSubscriber::HEADING_GLOBAL_FONT), so the lists never mix.
    return $this->buildOptions($this->dataProvider->getHeadingFonts());
  }

  /**
   * {@inheritdoc}
   */
  public function getSiteNameFontOptions(): array {
    return $this->slotOptions(FontDataProviderInterface::SLOT_SITE_NAME);
  }

  /**
   * {@inheritdoc}
   */
  public function getPageTitleFontOptions(): array {
    // The title slot reads the site-name list (SLOT_LISTS).
    return $this->slotOptions(FontDataProviderInterface::SLOT_TITLE);
  }

  /**
   * {@inheritdoc}
   */
  public function getSpecialFontOptions(): array {
    return $this->slotOptions(FontDataProviderInterface::SLOT_SPECIAL);
  }

  /**
   * {@inheritdoc}
   */
  public function getFontAwesomeOptions(): array {
    $options = [
      'none' => (string) $this->t('None'),
    ];

    foreach ($this->dataProvider->getFontAwesomeVersions() as $key => $versionData) {
      $options[$key] = (string) $this->t('@label', ['@label' => $versionData['label']]);
    }

    return $options;
  }

  /**
   * {@inheritdoc}
   */
  public function getMaterialSymbolsOptions(): array {
    $options = [
      'none' => (string) $this->t('None'),
    ];

    foreach ($this->dataProvider->getMaterialSymbolsStyles() as $key => $styleData) {
      $options[$key] = (string) $this->t('@label', ['@label' => $styleData['label']]);
    }

    return $options;
  }

  /**
   * Builds a slot's select options from the slot's own font list.
   *
   * @param string $slot
   *   One of the FontDataProviderInterface::SLOT_* constants.
   *
   * @return array<string, string>
   *   Select options array with 'None' as first option.
   */
  private function slotOptions(string $slot): array {
    $lists = $this->dataProvider->getSlotFonts($slot);
    return $this->buildOptions($lists[FontDataProvider::slotCategory($slot)] ?? []);
  }

  /**
   * Builds select options from font data.
   *
   * Includes the font's generic family, optical class, and readability
   * grade in the label so users can make informed choices directly
   * from the dropdown.
   *
   * @param array<string, array<string, mixed>> $fonts
   *   The fonts array from data provider.
   *
   * @return array<string, string>
   *   Select options array with 'None' as first option.
   */
  private function buildOptions(array $fonts): array {
    return [
      '' => (string) $this->t('None'),
    ] + $this->fontOptions($fonts);
  }

  /**
   * Builds one select option per font, without the 'None' option.
   *
   * @param array<string, array<string, mixed>> $fonts
   *   The fonts array from data provider.
   *
   * @return array<string, string>
   *   Option value ('apex-<id>') => label.
   */
  private function fontOptions(array $fonts): array {
    $options = [];
    foreach ($fonts as $fontId => $fontData) {
      $key = 'apex-' . $fontId;
      $label = $fontData['label'] ?? $fontId;
      $suffix = $this->buildOptionSuffix($fontData);
      $options[$key] = $suffix !== ''
        ? (string) $this->t('@label — @suffix', ['@label' => $label, '@suffix' => $suffix])
        : (string) $this->t('@label', ['@label' => $label]);
    }

    return $options;
  }

  /**
   * {@inheritdoc}
   */
  public function getFontInfoByCategory(string $category): array {
    $fonts = match ($category) {
      FontDataProviderInterface::CATEGORY_GLOBAL => $this->dataProvider->getGlobalFonts(),
      FontDataProviderInterface::CATEGORY_HEADING => $this->dataProvider->getHeadingFonts(),
      FontDataProviderInterface::CATEGORY_SITE_NAME => $this->dataProvider->getSiteNameFonts(),
      FontDataProviderInterface::CATEGORY_SPECIAL => $this->dataProvider->getSpecialFonts(),
      default => [],
    };

    $info = [];
    foreach ($fonts as $fontId => $fontData) {
      $key = 'apex-' . $fontId;
      $info[$key] = [
        'label' => $fontData['label'] ?? $fontId,
        'generic' => $fontData['generic'] ?? '',
        // The CSS family, its fallback and the Google URL are what the front
        // end uses. The label is a display name and may differ from the
        // family (Big Shoulders Stencil Display Thin), so the preview must
        // not build a family or a URL from it.
        'family' => $fontData['family'] ?? '',
        'fallback' => $fontData['fallback'] ?? '',
        'google_url' => $fontData['google_url'] ?? '',
        'optical_class' => $fontData['optical_class'] ?? '',
        'readability' => $fontData['readability'] ?? '',
        'variable' => $fontData['variable'] ?? FALSE,
        'best_for' => $fontData['best_for'] ?? '',
        'designer' => $fontData['designer'] ?? '',
        'letter_spacing' => $fontData['letter_spacing'] ?? [],
      ];
    }

    return $info;
  }

  /**
   * Builds a descriptive suffix for a font option label.
   *
   * Combines generic family, optical class, and readability grade
   * into a concise suffix like "sans-serif, text (A)".
   *
   * @param array<string, mixed> $fontData
   *   The font definition array.
   *
   * @return string
   *   The descriptive suffix, or empty string if no data available.
   */
  private function buildOptionSuffix(array $fontData): string {
    $parts = [];

    if (isset($fontData['generic']) && is_string($fontData['generic'])) {
      $parts[] = $fontData['generic'];
    }

    if (isset($fontData['optical_class']) && is_string($fontData['optical_class'])) {
      $parts[] = $fontData['optical_class'];
    }

    $suffix = implode(', ', $parts);

    if (isset($fontData['readability']) && is_string($fontData['readability'])) {
      $suffix .= $suffix !== '' ? ' (' . $fontData['readability'] . ')' : $fontData['readability'];
    }

    return $suffix;
  }

  /**
   * Translates a string.
   *
   * @param string $string
   *   The string to translate.
   * @param array<string, mixed> $args
   *   Replacement arguments.
   * @param array<string, mixed> $options
   *   Translation options.
   *
   * @return \Drupal\Core\StringTranslation\TranslatableMarkup
   *   The translated string.
   */
  private function t(string $string, array $args = [], array $options = []) {
    return $this->stringTranslation->translate($string, $args, $options);
  }

}
