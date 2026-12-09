<?php

declare(strict_types=1);

namespace Drupal\apex_color\Service\Color;

/**
 * Interface for color attribute provider service.
 *
 * Provides access to color attribute definitions including groups,
 * labels, CSS variables, and default values.
 *
 * @package Drupal\apex_color\Service\Color
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface ColorAttributeProviderInterface {

  /**
   * Gets all color groups with their attributes.
   *
   * Derived from `apex_color.fields`, which owns the grouping: one group per
   * category in `fields_by_category`, in that order, labeled and colored from
   * `category_legend`. `color` is passed through because
   * `category_legend.<key>.color` owns the swatch colors.
   *
   * @return array<string, array{label: string, weight: int, color: string, fields: list<string>}>
   *   Category ID => group definition:
   *   - label: the human-readable category label.
   *   - weight: display order, derived from the category's position.
   *   - color: the legend swatch color as a validated hex string, or ''
   *     when the category declares none or declares an invalid one.
   *   - fields: the color attribute keys belonging to the category.
   */
  public function getColorGroups(): array;

  /**
   * Gets flat list of all attributes.
   *
   * @return array<string, string>
   *   Array of attribute_key => attribute_definition.
   */
  public function getAllAttributes(): array;

  /**
   * Gets attribute keys only.
   *
   * @return list<string>
   *   Array of attribute keys (e.g., ['background', 'text', 'heading', ...]).
   */
  public function getAttributeKeys(): array;

  /**
   * Gets attribute definition by key.
   *
   * @param string $attributeKey
   *   The attribute key (e.g., 'background', 'text', 'link').
   *
   * @return array{label: string, key: string}|null
   *   Attribute definition or NULL if not found.
   */
  public function getAttribute(string $attributeKey): ?array;

  /**
   * Gets flat map of attribute keys to labels.
   *
   * @return array<string, string>
   *   Array of attribute_key => label.
   */
  public function getColorAttributeLabels(): array;

  /**
   * Gets region groups for organizing the panel.
   *
   * @return array<string, list<string>>
   *   An associative array of group names to region IDs.
   */
  public function getRegionGroups(): array;

  /**
   * Gets all region definitions.
   *
   * @return array<string, string>
   *   An associative array of region ID => label.
   */
  public function getRegions(): array;

}
