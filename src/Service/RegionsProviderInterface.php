<?php

declare(strict_types=1);

namespace Drupal\apex\Service;

/**
 * Interface for regions configuration provider.
 *
 * Provides access to region configuration data for the APEX theme,
 * including region types, groups, labels, CSS selectors, UI groups,
 * and color attribute definitions.
 *
 * The canonical source for region metadata: sub-modules use this interface
 * instead of hardcoding region lists, selectors, labels or color mappings.
 *
 * @package Drupal\apex\Service
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface RegionsProviderInterface {

  /**
   * Gets all regions with their full configuration.
   *
   * Every key is optional because this returns active config verbatim
   * (`apex.regions`), which a site can edit and leave incomplete;
   * `RegionsProvider::loadRegions()` detects that and falls back to the
   * shipped YAML. Consumers must apply the recursive domain guard.
   *
   * @return array<array-key, array{label?: string, type?: 'individual'|'wrapper', group?: string|null, css_selector?: string, ui_group?: string, role?: string, ai_hint?: string}>
   *   Associative array keyed by region machine name, with values containing:
   *   - label: The human-readable region label.
   *   - type: 'individual' (a Drupal region) or 'wrapper' (CSS-only
   *     container; these are what getGroupRegions() returns).
   *   - group: The parent container name, or NULL when standalone.
   *   - css_selector: The CSS selector for the region.
   *   - ui_group: The UI group for admin forms.
   *   - role: Behavioral role for scheme-engine element rule lookup.
   *   - ai_hint: Design purpose and color guidance for AI prompts.
   */
  public function getRegions(): array;

  /**
   * Gets all defined region machine names.
   *
   * @return list<string>
   *   Array of region machine names.
   */
  public function getAllRegions(): array;

  /**
   * Gets regions that are container/group regions.
   *
   * Group regions are the container wrappers that hold other regions
   * (e.g., top_container, main_container, footer_container). They carry
   * `type: wrapper` in apex.regions.yml.
   *
   * @return list<string>
   *   Array of group region machine names.
   */
  public function getGroupRegions(): array;

  /**
   * Gets regions that are individual/standalone regions.
   *
   * Individual regions are not containers but standalone content areas.
   *
   * @return list<string>
   *   Array of individual region machine names.
   */
  public function getIndividualRegions(): array;

  /**
   * Gets regions belonging to a specific group.
   *
   * @param string $group
   *   The group machine name (e.g., 'top', 'main', 'footer').
   *
   * @return list<string>
   *   Array of region machine names belonging to the group.
   */
  public function getRegionsByGroup(string $group): array;

  /**
   * Returns every container group mapped to the regions it contains.
   *
   * Derived from `apex.regions.yml`, which is the canonical roster: a region
   * declares the container it belongs to via its own `group` key, and a region
   * with `group: null` is standalone and appears in no container.
   *
   * Consumers derive this map; they do not re-declare it.
   *
   * @return array<string, list<string>>
   *   Container group name ('top', 'main', 'bottom', 'footer') mapped to its
   *   region machine names, in the order the roster declares them.
   */
  public function getContainerRegions(): array;

  /**
   * Returns every individual region that sits in no container.
   *
   * Derived from `apex.regions.yml`: a region is standalone when it is
   * `type: individual` and its own `group` key is empty. Wrapper regions
   * (the containers themselves, and `apex_page`) are never standalone.
   *
   * The counterpart of ::getContainerRegions(); consumers derive, they do
   * not re-declare.
   *
   * @return list<string>
   *   The standalone region machine names, in roster order.
   */
  public function getStandaloneRegions(): array;

  /**
   * Gets the list of color attribute keys.
   *
   * @return list<string>
   *   Array of color attribute keys (e.g., ['background', 'text', 'link']).
   */
  public function getColorAttributeKeys(): array;

  /**
   * Gets the color attributes with their CSS variable mappings.
   *
   * @return array<string, string>
   *   Associative array of attribute key => CSS variable name.
   *   Example: ['background' => '--r-background', 'text' => '--r-text'].
   */
  public function getColorAttributes(): array;

  /**
   * Gets the CSS variable name for a color attribute key.
   *
   * @param string $attributeKey
   *   The color attribute key (e.g., 'background', 'text', 'link_hover').
   *
   * @return string
   *   The CSS variable name (e.g., '--r-background', '--r-text',
   *   '--r-link-hover').
   *   Falls back to '--' + hyphenated key if not found in mapping.
   */
  public function getColorAttributeCssVar(string $attributeKey): string;

  /**
   * Checks if a region is a group/container region.
   *
   * @param string $region
   *   The region machine name.
   *
   * @return bool
   *   TRUE if the region is a group region, FALSE otherwise.
   */
  public function isGroupRegion(string $region): bool;

  /**
   * Gets the parent group for a region.
   *
   * @param string $region
   *   The region machine name.
   *
   * @return string|null
   *   The parent group name, or NULL if no parent or region not found.
   */
  public function getRegionGroup(string $region): ?string;

  /**
   * Gets the human-readable label for a region.
   *
   * @param string $region
   *   The region machine name.
   *
   * @return string
   *   The region label, or the machine name if not found.
   */
  public function getRegionLabel(string $region): string;

  /**
   * Gets all region labels keyed by machine name.
   *
   * @return array<string, string>
   *   Associative array of region machine name => label.
   */
  public function getRegionLabels(): array;

  /**
   * Gets the CSS selector for a region.
   *
   * @param string $region
   *   The region machine name.
   *
   * @return string
   *   The CSS selector, or a fallback selector generated from the machine name.
   */
  public function getRegionSelector(string $region): string;

  /**
   * Builds the architecture-aware selector set for one region.
   *
   * Returns the same selectors the scheme engine emits, so scheme,
   * region-colors, and region-backgrounds all target identical elements.
   *
   * Shapes:
   * - `cascade_root` role (apex_page): just the base selector.
   * - Wrappers / singles: base + `> .apex-container__inner`.
   * - Slots in multi containers: base + `> .apex-region-slot__inner`.
   *
   * @param string $region
   *   The region machine name.
   *
   * @return array<int, string>
   *   The selector list for the region (1 or 2 entries).
   */
  public function buildRegionSelectors(string $region): array;

  /**
   * Gets the classes the theme prints for a region's wrapper markup.
   *
   * Lets a caller (for example a component library) render content inside a
   * real region wrapper so the region's `--r-*` tokens apply, without parsing
   * selector strings. Derived from the same source as buildRegionSelectors():
   * `'.' . implode('.', region)` rebuilds its first selector, and appending
   * ` > .inner` (when inner is set) rebuilds its second.
   *
   * @param string $region
   *   The region machine name.
   *
   * @return array{region: list<string>, inner: string|null}
   *   - region: class names of the region element (no leading dots).
   *   - inner: class of the painted inner child, or NULL for the cascade root.
   *
   * @throws \InvalidArgumentException
   *   When the region's selector is not a plain class chain.
   */
  public function getRegionWrapperClasses(string $region): array;

  /**
   * Gets all region CSS selectors keyed by machine name.
   *
   * @return array<string, string>
   *   Associative array of region machine name => CSS selector.
   */
  public function getRegionSelectors(): array;

  /**
   * Gets regions belonging to a specific UI group.
   *
   * @param string $uiGroup
   *   The UI group machine name (e.g., 'header_area', 'footer_area').
   *
   * @return list<string>
   *   Array of region machine names belonging to the UI group.
   */
  public function getRegionsByUiGroup(string $uiGroup): array;

  /**
   * Gets all UI groups with their labels.
   *
   * @return array<string, string>
   *   Associative array of UI group machine name => label.
   *   Example: ['header_area' => 'Header Area', 'top_area' => 'Top Area'].
   */
  public function getUiGroups(): array;

  /**
   * Gets regions organized by UI group for admin form display.
   *
   * @return array<string, list<string>>
   *   Associative array of UI group label => array of region machine names.
   *   Example: ['Header Area' => ['apex_page', 'overlay_search', ...]].
   */
  public function getRegionsByUiGroupLabeled(): array;

}
