<?php

declare(strict_types=1);

namespace Drupal\apex_toast\Service\Toast;

use Drupal\apex_toast\ApexToastDefaults;
use Drupal\Core\Extension\ThemeSettingsProvider;

/**
 * Builds toast notification configuration from theme settings.
 *
 * Validates and normalizes all values before passing to JS. Invalid
 * or out-of-range settings fall back to safe defaults.
 *
 * @package Drupal\apex_toast\Service\Toast
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ToastSettingsBuilder implements ToastSettingsBuilderInterface {

  /**
   * Constructs the ToastSettingsBuilder.
   *
   * @param \Drupal\Core\Extension\ThemeSettingsProvider $themeSettingsProvider
   *   The theme settings provider.
   */
  public function __construct(
    private readonly ThemeSettingsProvider $themeSettingsProvider,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function isEnabled(string $themeName): bool {
    return (bool) $this->setting('toast__enabled_on', $themeName);
  }

  /**
   * {@inheritdoc}
   */
  public function buildJsSettings(string $themeName): array {
    $position = (string) ($this->setting('toast__position_value', $themeName) ?? '');
    $animation = (string) ($this->setting('toast__animation_value', $themeName) ?? '');
    $delay = (int) ($this->setting('toast__delay_value', $themeName) ?? ApexToastDefaults::DELAY);
    $maxVisible = (int) ($this->setting('toast__max_visible_value', $themeName) ?? ApexToastDefaults::MAX_VISIBLE);
    $delayRange = ApexToastDefaults::DELAY_RANGE;
    $visibleRange = ApexToastDefaults::MAX_VISIBLE_RANGE;

    return [
      'position' => in_array($position, ApexToastDefaults::POSITIONS, TRUE) ? $position : ApexToastDefaults::POSITION,
      'delay' => max($delayRange['min'], min($delayRange['max'], $delay)),
      'maxVisible' => max($visibleRange['min'], min($visibleRange['max'], $maxVisible)),
      'animation' => in_array($animation, ApexToastDefaults::ANIMATIONS, TRUE) ? $animation : ApexToastDefaults::ANIMATION,
    ];
  }

  /**
   * Reads a theme setting for the given theme.
   *
   * @param string $key
   *   The theme-settings key.
   * @param string $themeName
   *   The theme machine name.
   *
   * @return mixed
   *   The stored setting value, or NULL when unset.
   */
  private function setting(string $key, string $themeName): mixed {
    return $this->themeSettingsProvider->getSetting($key, $themeName);
  }

}
