<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_font\Traits;

use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex_font\Service\Font\FontAttacherInterface;
use Drupal\apex_font\Service\Font\FontDataProvider;
use Drupal\apex_font\Service\Font\FontDataProviderInterface;
use Drupal\apex_font\Service\Font\FontTypographyBuilder;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Psr\Log\NullLogger;

/**
 * Runs the real FontTypographyBuilder on the shipped font YAML.
 *
 * Only the theme settings are stubbed; the font data is the module's own
 * data/fonts tree, read by the real FontDataProvider.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
trait FontTypographyOutputTrait {

  /**
   * Maps each slot to its theme setting key.
   *
   * @var array<string, string>
   */
  private const SLOT_SETTINGS = [
    FontDataProviderInterface::SLOT_GLOBAL => FontAttacherInterface::SETTING_GLOBAL_FONT,
    FontDataProviderInterface::SLOT_HEADING => FontAttacherInterface::SETTING_HEADING_FONT,
    FontDataProviderInterface::SLOT_SITE_NAME => FontAttacherInterface::SETTING_SITE_NAME_FONT,
    FontDataProviderInterface::SLOT_TITLE => FontAttacherInterface::SETTING_PAGE_TITLE_FONT,
    FontDataProviderInterface::SLOT_SPECIAL => FontAttacherInterface::SETTING_SPECIAL_FONT,
  ];

  /**
   * Builds the inline typography CSS for a set of slot choices.
   *
   * @param array<string, string> $fontsBySlot
   *   Font ids (without the 'apex-' prefix) keyed by slot.
   *
   * @return string
   *   The builder's output.
   */
  private function buildTypography(array $fontsBySlot): string {
    $settings = [];
    foreach ($fontsBySlot as $slot => $fontId) {
      $settings[self::SLOT_SETTINGS[$slot]] = 'apex-' . $fontId;
    }

    $themeDetection = $this->createMock(ThemeDetectionServiceInterface::class);
    $themeDetection->method('getActiveThemeName')->willReturn('apex_theme');

    $themeSettings = $this->createMock(ThemeSettingsProvider::class);
    $themeSettings->method('getSetting')->willReturnCallback(
      static fn (string $key): mixed => $settings[$key] ?? NULL,
    );

    $builder = new FontTypographyBuilder(
      new FontDataProvider(new NullLogger()),
      $themeDetection,
      $themeSettings,
    );

    return $builder->buildTypographyCss();
  }

}
