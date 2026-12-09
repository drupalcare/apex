<?php

declare(strict_types=1);

namespace Drupal\apex_theme_settings\Service\Settings;

/**
 * Maps an APEX module machine name to the settings-key prefix it owns.
 *
 * `apex_{foo}` owns every `{theme}.settings` key beginning `{foo}__`. Two
 * services act on that mapping and must agree exactly, so it has one owner:
 *
 *  - SettingsOwnershipValidator deletes keys under the prefix when the module
 *    is uninstalled, and treats a key under no live prefix as orphaned.
 *  - ThemeSettingsResetService restores keys under the prefix to schema
 *    defaults when the module's master toggle is saved off.
 *
 * The derivation has no exceptions.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class SettingsKeyPrefix {

  /**
   * Returns the settings key prefix an APEX module owns.
   *
   * @param string $moduleName
   *   The module machine name, e.g. 'apex_preloader'.
   *
   * @return string|null
   *   The prefix, e.g. 'preloader__', or NULL when the module is not an
   *   APEX module and therefore owns no prefix in this namespace.
   */
  public static function forModule(string $moduleName): ?string {
    if (!str_starts_with($moduleName, 'apex_')) {
      return NULL;
    }

    return substr($moduleName, strlen('apex_')) . '__';
  }

}
