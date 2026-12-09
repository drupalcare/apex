<?php

declare(strict_types=1);

namespace Drupal\apex\Service\Feature;

/**
 * Interface for the APEX Feature Registry.
 *
 * The registry collects all ApexFeatureProviderInterface implementations
 * tagged with apex.feature_provider. It replaces scattered moduleExists()
 * checks across templates and preprocess with a single, canonical source
 * of truth for which APEX sub-modules are active and what they own.
 *
 * Usage in preprocess:
 * @code
 * function _apex_theme_helper_module_availability(array &$variables): void {
 *   $registry = \Drupal::service(ApexFeatureRegistryInterface::class);
 *   $variables['apex_modules'] = $registry->getEnabledFeatures();
 * }
 * @endcode
 *
 * Usage in Twig (replaces individual module_apex_* flags):
 * @code
 * {% if apex_modules.apex_menu %}
 *   {{ attach_library('apex_menu/menubar') }}
 * {% endif %}
 * @endcode
 *
 * @package Drupal\apex\Service\Feature
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface ApexFeatureRegistryInterface {

  /**
   * Returns all registered feature providers keyed by module name.
   *
   * Only includes providers from currently enabled modules. Because
   * Drupal's container only loads services from enabled modules, disabled
   * sub-modules are automatically absent from the tagged iterator — no
   * additional moduleExists() check is needed.
   *
   * @return array<string, ApexFeatureProviderInterface>
   *   Providers keyed by module machine name.
   *   E.g. ['apex_menu' => ApexMenuFeatureProvider, ...].
   */
  public function getAll(): array;

  /**
   * Returns enabled providers keyed by module name.
   *
   * Alias of getAll() with a name that makes intent clear at call sites
   * replacing moduleExists() checks.
   *
   * @return array<string, ApexFeatureProviderInterface>
   *   Providers keyed by module machine name.
   */
  public function getEnabledFeatures(): array;

  /**
   * Returns whether a specific sub-module's provider is registered.
   *
   * @param string $moduleName
   *   The module machine name, e.g. 'apex_menu'.
   *
   * @return bool
   *   TRUE if the module is enabled and has a registered provider.
   */
  public function has(string $moduleName): bool;

  /**
   * Returns the merged settings key ownership map across all providers.
   *
   * Useful for validating that no two modules claim the same settings key
   * and for building a complete inventory of what is configurable.
   *
   * @return array<string, string>
   *   Settings keys mapped to their owning module name.
   *   E.g. ['menu__type' => 'apex_menu', 'style__reading_mode_list' =>
   *   'apex_style'].
   */
  public function getSettingsOwnership(): array;

}
