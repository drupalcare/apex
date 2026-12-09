<?php

declare(strict_types=1);

namespace Drupal\apex\Service\Config;

/**
 * Reads default values from the merged APEX config schema.
 *
 * Lives in the parent because every sub-module contributes its settings keys
 * (with `default_value`) to the `apex_theme.settings` type and
 * ApexConfigSchemaInfo merges each `apex_<module>.theme_settings` fragment
 * there; also because the modules reading settings through
 * ThemeSettingsAccessTrait depend on `apex`, not `apex_theme_settings`.
 *
 * Schema is the authoritative source of a setting's default, not a PHP
 * constant, a `var()` fallback or a call site's `$default`; a needed default
 * is declared in the module's `config/schema/<module>.schema.yml`.
 *
 * @package Drupal\apex\Service\Config
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface SchemaDefaultsResolverInterface {

  /**
   * Returns schema defaults for all keys matching the given prefix.
   *
   * Only keys with an explicit `default_value` are returned. Keys without one
   * are omitted rather than reported as NULL, because "declared with no
   * default" and "defaulting to NULL" are different states and a caller
   * clearing a key needs to tell them apart.
   *
   * @param string $prefix
   *   The settings key prefix, e.g. 'preloader__', 'animation__'.
   *
   * @return array<string, mixed>
   *   Schema defaults keyed by setting name.
   */
  public function getDefaultsForPrefix(string $prefix): array;

  /**
   * Returns the schema default for a single setting key.
   *
   * @param string $key
   *   The full settings key, e.g. 'preloader__style'.
   *
   * @return mixed
   *   The schema default, or NULL when the key declares none.
   */
  public function getDefault(string $key): mixed;

  /**
   * Whether the key declares a default at all.
   *
   * Separates "declares NULL" from "declares nothing": no default falls
   * through to the caller's own value, a declared one wins even when falsy.
   *
   * @param string $key
   *   The full settings key.
   *
   * @return bool
   *   TRUE when the merged schema declares a default_value for the key.
   */
  public function hasDefault(string $key): bool;

}
