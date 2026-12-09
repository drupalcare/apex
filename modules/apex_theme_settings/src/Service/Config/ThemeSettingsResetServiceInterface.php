<?php

declare(strict_types=1);

namespace Drupal\apex_theme_settings\Service\Config;

/**
 * Resets APEX theme settings for disabled features to their schema defaults.
 *
 * Runs once on every theme settings form save, after the submitted values
 * are persisted. For each installed APEX module with a master toggle
 * ({prefix}__on) saved as FALSE, every other {prefix}__* key is restored to
 * the default_value in the module's schema; keys without one are cleared.
 * The toggle itself is preserved. Modules without a toggle are always active.
 *
 * Uninstalled modules are handled by SettingsOwnershipValidatorInterface.
 *
 * @package Drupal\apex_theme_settings\Service\Config
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface ThemeSettingsResetServiceInterface {

  /**
   * Resets disabled feature settings to schema defaults for a theme.
   *
   * Runs after the orphaned-key cleanup pass and saves the config once, only
   * when a reset was required. Idempotent.
   *
   * @param string $themeName
   *   The machine name of the theme whose settings were just saved,
   *   e.g. 'apex_theme' or 'my_sub_theme'.
   */
  public function resetDisabledFeatureSettings(string $themeName): void;

}
