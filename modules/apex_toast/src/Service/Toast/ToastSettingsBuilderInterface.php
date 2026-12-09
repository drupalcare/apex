<?php

declare(strict_types=1);

namespace Drupal\apex_toast\Service\Toast;

/**
 * Interface for building toast notification settings.
 *
 * @package Drupal\apex_toast\Service\Toast
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface ToastSettingsBuilderInterface {

  /**
   * Checks whether toast notifications are enabled.
   *
   * @param string $themeName
   *   The theme machine name.
   *
   * @return bool
   *   TRUE if toast mode is enabled.
   */
  public function isEnabled(string $themeName): bool;

  /**
   * Builds the drupalSettings array for toast JS configuration.
   *
   * @param string $themeName
   *   The theme machine name.
   *
   * @return array<string, string|int|bool>
   *   Settings array with keys: position, delay, maxVisible, animation.
   */
  public function buildJsSettings(string $themeName): array;

}
