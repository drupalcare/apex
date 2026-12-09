<?php

declare(strict_types=1);

namespace Drupal\apex_theme_settings\Service\Settings;

/**
 * Interface for the settings ownership validator.
 *
 * Validates that all settings keys stored in APEX theme configurations
 * are claimed by a registered and enabled feature provider. Provides
 * cleanup operations for orphaned keys left by disabled or uninstalled
 * sub-modules.
 *
 * Orphaned key: a settings key in theme config that follows the APEX
 * naming convention ({module_suffix}__{feature}) but has no owning
 * provider in the current feature registry (i.e. its module is disabled).
 *
 * @package Drupal\apex_theme_settings\Service\Settings
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface SettingsOwnershipValidatorInterface {

  /**
   * Validates settings key ownership across all APEX-based themes.
   *
   * Logs a warning for each APEX theme with keys not claimed by an enabled
   * feature provider. The cache-rebuild entry point; modifies nothing.
   *
   * @return array<string, string[]>
   *   Map of theme machine name to list of orphaned settings keys found.
   *   Empty array when no orphaned keys exist.
   */
  public function validateAll(): array;

  /**
   * Returns orphaned settings keys for a single theme.
   *
   * A key is considered orphaned when:
   * - It contains the double-underscore separator (APEX convention).
   * - It is not present in the current registry ownership map.
   *
   * @param string $themeName
   *   The theme machine name (e.g. 'apex_theme').
   *
   * @return string[]
   *   List of orphaned key names. Empty when none found.
   */
  public function getOrphanedKeys(string $themeName): array;

  /**
   * Removes all orphaned settings keys from a single theme's configuration.
   *
   * @param string $themeName
   *   The theme machine name.
   *
   * @return int
   *   Number of keys removed.
   */
  public function cleanOrphanedKeys(string $themeName): int;

  /**
   * Removes settings keys owned by the given modules from all APEX themes.
   *
   * Apex_{foo} owns all keys starting with {foo}__. Does not need the module
   * in the feature registry, so it works in hook_modules_uninstalled() where
   * its services are already gone.
   *
   * @param string[] $moduleNames
   *   Module machine names being uninstalled (e.g. ['apex_preloader']).
   */
  public function removeSettingsForModules(array $moduleNames): void;

}
