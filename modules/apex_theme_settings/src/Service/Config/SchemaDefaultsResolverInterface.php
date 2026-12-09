<?php

declare(strict_types=1);

namespace Drupal\apex_theme_settings\Service\Config;

/**
 * Reads default values from the merged APEX config schema.
 *
 * All APEX sub-modules contribute their key definitions, including
 * default_value, to the apex_theme.settings schema type. This is the single
 * read point for those defaults, used by the reset service. The schema is the
 * authoritative source: a needed default is declared in the module's
 * config/schema/{module}.schema.yml.
 *
 * @package Drupal\apex_theme_settings\Service\Config
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface SchemaDefaultsResolverInterface {

  /**
   * Returns schema defaults for all keys matching the given prefix.
   *
   * Keys without an explicit default_value are omitted; callers decide
   * whether to clear them.
   *
   * @param string $prefix
   *   The settings key prefix, e.g. 'preloader__', 'animation__'.
   *
   * @return array<string, mixed>
   *   Schema defaults keyed by setting name.
   *   E.g. ['preloader__style' => 'spinner',
   *   'preloader__min_display_time_value' => 500].
   */
  public function getDefaultsForPrefix(string $prefix): array;

  /**
   * Returns the schema default for a single setting key.
   *
   * @param string $key
   *   The full settings key, e.g. 'preloader__style'.
   *
   * @return mixed
   *   The schema default value, or NULL if no default is defined.
   */
  public function getDefault(string $key): mixed;

}
