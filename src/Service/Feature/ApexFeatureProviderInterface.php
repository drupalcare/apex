<?php

declare(strict_types=1);

namespace Drupal\apex\Service\Feature;

/**
 * Contract for APEX feature providers.
 *
 * Each APEX sub-module that wants to be known to the parent registry
 * implements this interface and tags its service with apex.feature_provider.
 * The ApexFeatureRegistry collects all tagged providers automatically via
 * Symfony's tagged iterator — no parent changes needed when adding a new
 * sub-module.
 *
 * Implementation pattern:
 * @code
 * // In apex_{module}/src/Feature/Apex{Module}FeatureProvider.php
 * final class ApexMenuFeatureProvider implements ApexFeatureProviderInterface {
 *   public function getModuleName(): string { return 'apex_menu'; }
 * }
 *
 * // In apex_{module}.services.yml
 * apex_menu.feature_provider:
 *   class: Drupal\apex_menu\Feature\ApexMenuFeatureProvider
 *   tags:
 *     - { name: apex.feature_provider }
 * @endcode
 *
 * @package Drupal\apex\Service\Feature
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface ApexFeatureProviderInterface {

  /**
   * Returns the module machine name.
   *
   * Must match the actual Drupal module machine name exactly.
   *
   * @return string
   *   E.g. 'apex_menu', 'apex_style', 'apex_layout'.
   */
  public function getModuleName(): string;

  /**
   * Returns the human-readable feature label.
   *
   * Contract: Implementors MUST return a plain English source string. The
   * caller is responsible for translation at the output boundary (e.g. wrap
   * in $this->t() or TranslatableMarkup when rendering). This differs from
   * Core's BlockPluginInterface::label() which returns TranslatableMarkup;
   * here the interface enforces string so that providers do not require
   * TranslationInterface and translation is explicitly the consumer's duty.
   *
   * @return string
   *   English source string, e.g. 'Menu Settings', 'Layout Settings'.
   */
  public function getLabel(): string;

  /**
   * Returns the feature description.
   *
   * Contract: Same as getLabel() — plain English source string; the caller
   * is responsible for translation at the output boundary.
   *
   * @return string
   *   English source string, e.g. 'Configure menu animations and behavior.'
   */
  public function getDescription(): string;

  /**
   * Returns the config setting keys this module exclusively owns.
   *
   * Keys must follow the APEX naming convention: {suffix}__{feature}[_{type}]
   * where {suffix} is the word after 'apex_' in the module name.
   *
   * Used by the registry to build a settings ownership map, enabling
   * conflict detection and validation across the ecosystem.
   *
   * @return string[]
   *   E.g. ['menu__type', 'menu__breakpoint', 'menu__mega_layout'].
   */
  public function getSettingsKeys(): array;

  /**
   * Returns the library IDs this module provides.
   *
   * Format: '{module_name}/{library_name}'.
   *
   * @return string[]
   *   E.g. ['apex_menu/menubar', 'apex_menu/mega'].
   */
  public function getLibraries(): array;

  /**
   * Returns module names that must be resolved before this one.
   *
   * Used by the registry for topological sort of form/hook order.
   * Prefer this over magic weight numbers for ordering.
   *
   * @return string[]
   *   Module machine names, e.g. ['apex_layout'].
   *   Return empty array if this module has no ordering dependencies.
   */
  public function getDependencies(): array;

  /**
   * Returns the secondary sort weight for form ordering.
   *
   * Lower values appear earlier. Used only as a tiebreaker when
   * getDependencies() does not fully determine order. Prefer
   * getDependencies() for explicit ordering.
   *
   * Suggested weight ranges by concern:
   * - 10–30: Blueprint, color schemes (top of form)
   * - 30–60: Layout, style, typography
   * - 60–80: Region colors, display, accessibility
   * - 80–100: Sidebar, comment, advanced features
   *
   * @return int
   *   The sort weight.
   */
  public function getFormWeight(): int;

}
