<?php

declare(strict_types=1);

namespace Drupal\apex_theme_settings\Service\Settings;

/**
 * Interface for APEX module detector service.
 *
 * Detects which APEX sub-modules are enabled and provides
 * information about their capabilities.
 *
 * @package Drupal\apex_theme_settings\Service\Settings
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface ApexModuleDetectorInterface {

  /**
   * Gets the feature provided by a module.
   *
   * Returns translated labels and descriptions ready for UI display.
   *
   * @param string $moduleName
   *   The module name.
   *
   * @return array{
   *   label: \Drupal\Core\StringTranslation\TranslatableMarkup,
   *   description: \Drupal\Core\StringTranslation\TranslatableMarkup,
   *   }
   *   Array with keys:
   *   - label: (TranslatableMarkup) Human-readable feature name
   *   - description: (TranslatableMarkup) What the module provides
   */
  public function getModuleFeature(string $moduleName): array;

}
