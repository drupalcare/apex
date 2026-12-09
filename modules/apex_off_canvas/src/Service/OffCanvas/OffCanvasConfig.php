<?php

declare(strict_types=1);

namespace Drupal\apex_off_canvas\Service\OffCanvas;

use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Core\Theme\ThemeManagerInterface;

/**
 * Provides off-canvas configuration service.
 *
 * Retrieves off-canvas settings from theme configuration and provides
 * default values when settings are not configured.
 *
 * @package Drupal\apex_off_canvas\Service\OffCanvas
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final readonly class OffCanvasConfig implements OffCanvasConfigInterface {

  /**
   * Constructs an OffCanvasConfig service.
   *
   * @param \Drupal\Core\Theme\ThemeManagerInterface $themeManager
   *   The theme manager service.
   * @param \Drupal\Core\Extension\ThemeSettingsProvider $themeSettingsProvider
   *   The theme settings provider.
   */
  public function __construct(
    private ThemeManagerInterface $themeManager,
    private ThemeSettingsProvider $themeSettingsProvider,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function getPosition(): string {
    return $this->getSetting('off_canvas__position', self::DEFAULT_POSITION);
  }

  /**
   * {@inheritdoc}
   */
  public function getAnimationSpeed(): int {
    return (int) $this->getSetting('off_canvas__animation_speed', self::DEFAULT_ANIMATION_SPEED);
  }

  /**
   * {@inheritdoc}
   */
  public function getZindex(): int {
    return (int) $this->getSetting('off_canvas__zindex', self::DEFAULT_ZINDEX);
  }

  /**
   * {@inheritdoc}
   */
  public function getWidthSmMin(): int {
    return (int) $this->getSetting('off_canvas__width_sm_min', self::DEFAULT_WIDTH_SM_MIN);
  }

  /**
   * {@inheritdoc}
   */
  public function getWidthSmMax(): int {
    return (int) $this->getSetting('off_canvas__width_sm_max', self::DEFAULT_WIDTH_SM_MAX);
  }

  /**
   * {@inheritdoc}
   */
  public function getWidthLgMin(): int {
    return (int) $this->getSetting('off_canvas__width_lg_min', self::DEFAULT_WIDTH_LG_MIN);
  }

  /**
   * {@inheritdoc}
   */
  public function getWidthLgMax(): int {
    return (int) $this->getSetting('off_canvas__width_lg_max', self::DEFAULT_WIDTH_LG_MAX);
  }

  /**
   * {@inheritdoc}
   */
  public function getAllSettings(): array {
    return [
      'position' => $this->getPosition(),
      'animation_speed' => $this->getAnimationSpeed(),
      'zindex' => $this->getZindex(),
      'width_sm_min' => $this->getWidthSmMin(),
      'width_sm_max' => $this->getWidthSmMax(),
      'width_lg_min' => $this->getWidthLgMin(),
      'width_lg_max' => $this->getWidthLgMax(),
    ];
  }

  /**
   * Gets a theme setting value with a default fallback.
   *
   * @param string $name
   *   The setting name.
   * @param mixed $default
   *   The default value if setting is not set.
   *
   * @return mixed
   *   The setting value or default.
   */
  private function getSetting(string $name, mixed $default): mixed {
    $theme = $this->themeManager->getActiveTheme()->getName();
    $value = $this->themeSettingsProvider->getSetting($name, $theme);
    return $value ?? $default;
  }

}
