<?php

declare(strict_types=1);

namespace Drupal\apex_display\Service\Display;

use Drupal\apex\Service\RegionsProviderInterface;
use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Core\StringTranslation\TranslationInterface;

/**
 * Provides region visibility service.
 *
 * Handles visibility options and calculations for grouped regions
 * (top, bottom, footer) based on theme settings and current page context.
 *
 * @package Drupal\apex_display\Service\Display
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class RegionVisibility implements RegionVisibilityInterface {

  /**
   * Constructs a RegionVisibility service.
   *
   * @param \Drupal\Core\StringTranslation\TranslationInterface $stringTranslation
   *   The string translation service.
   * @param \Drupal\apex\Service\ThemeDetectionServiceInterface $themeDetection
   *   The theme detection service.
   * @param \Drupal\apex\Service\RegionsProviderInterface $regionsProvider
   *   The canonical region metadata provider.
   * @param \Drupal\Core\Extension\ThemeSettingsProvider $themeSettingsProvider
   *   The theme settings provider.
   */
  public function __construct(
    private readonly TranslationInterface $stringTranslation,
    private readonly ThemeDetectionServiceInterface $themeDetection,
    private readonly RegionsProviderInterface $regionsProvider,
    private readonly ThemeSettingsProvider $themeSettingsProvider,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function getVisibilityOptions(): array {
    return [
      self::VISIBLE_ALL => $this->stringTranslation->translate('Visible on all pages'),
      self::VISIBLE_HOME_ONLY => $this->stringTranslation->translate('Visible on Home Page only'),
      self::VISIBLE_EXCEPT_HOME => $this->stringTranslation->translate('Visible on all pages except Home Page'),
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function buildVisibilitySelect(string $region, ?int $defaultValue = NULL): array {
    $regionLabel = ucfirst($region);

    return [
      '#type' => 'select',
      '#title' => $this->stringTranslation->translate('Change the visibility for @region region', ['@region' => $regionLabel]),
      '#options' => $this->getVisibilityOptions(),
      '#default_value' => $defaultValue ?? self::VISIBLE_ALL,
      '#description' => $this->stringTranslation->translate('Control when the @region grouped region is displayed.', ['@region' => $regionLabel]),
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function isRegionVisible(int $visibilitySetting, bool $isFront): bool {
    return match ($visibilitySetting) {
      self::VISIBLE_ALL => TRUE,
      self::VISIBLE_HOME_ONLY => $isFront,
      self::VISIBLE_EXCEPT_HOME => !$isFront,
      default => TRUE,
    };
  }

  /**
   * {@inheritdoc}
   */
  public function getRegionVisibilityStatus(bool $isFront): array {
    $topSetting = $this->readVisibility('display__top_visibility');
    $bottomSetting = $this->readVisibility('display__bottom_visibility');
    $footerSetting = $this->readVisibility('display__footer_visibility');
    $highlightSetting = $this->readVisibility('display__highlight_visibility');
    $heroSetting = $this->readVisibility('display__hero_visibility');

    return [
      'show_top_region' => $this->isRegionVisible($topSetting, $isFront),
      'show_bottom_region' => $this->isRegionVisible($bottomSetting, $isFront),
      'show_footer_region' => $this->isRegionVisible($footerSetting, $isFront),
      'show_highlight_region' => $this->isRegionVisible($highlightSetting, $isFront),
      'show_hero_region' => $this->isRegionVisible($heroSetting, $isFront),
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function getHiddenRegions(bool $isFront): array {
    $status = $this->getRegionVisibilityStatus($isFront);
    $hidden = [];

    if (!$status['show_top_region']) {
      $hidden = array_merge(
        $hidden,
        $this->regionsProvider->getRegionsByGroup('top'),
      );
    }
    if (!$status['show_bottom_region']) {
      $hidden = array_merge(
        $hidden,
        $this->regionsProvider->getRegionsByGroup('bottom'),
      );
    }
    if (!$status['show_footer_region']) {
      $hidden = array_merge(
        $hidden,
        $this->regionsProvider->getRegionsByGroup('footer'),
      );
    }
    if (!$status['show_highlight_region']) {
      $hidden[] = 'highlight';
    }
    if (!$status['show_hero_region']) {
      $hidden[] = 'hero';
    }

    return $hidden;
  }

  /**
   * Reads a visibility setting for the active theme.
   *
   * @param string $key
   *   The theme-settings key.
   *
   * @return int
   *   The stored visibility value, or VISIBLE_ALL when unset.
   */
  private function readVisibility(string $key): int {
    $theme = $this->themeDetection->getActiveThemeName();
    $value = $this->themeSettingsProvider->getSetting($key, $theme);

    return (int) ($value ?? self::VISIBLE_ALL);
  }

}
