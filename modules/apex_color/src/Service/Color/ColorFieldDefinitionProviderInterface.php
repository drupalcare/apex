<?php

declare(strict_types=1);

namespace Drupal\apex_color\Service\Color;

/**
 * Interface for color field definition provisioning.
 *
 * The single source of truth for color field metadata: names, labels,
 * categories and CSS variable mappings.
 *
 * @package Drupal\apex_color\Service\Color
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface ColorFieldDefinitionProviderInterface {

  /**
   * Gets all color field definitions.
   *
   * @return array<string, string>
   *   Field ID => human-readable label.
   */
  public function getFields(): array;

  /**
   * Gets color field ids organized by category.
   *
   * Ids only: labels are declared once, by getFields().
   *
   * @return array<string, list<string>>
   *   Nested array: category_id => list of field_id, in display order.
   */
  public function getFieldsByCategory(): array;

  /**
   * Gets the category for a specific color field.
   *
   * @param string $fieldId
   *   The color field ID (e.g. 'background', 'link').
   *
   * @return string
   *   The category ID (background, links, menu, buttons).
   */
  public function getFieldCategory(string $fieldId): string;

  /**
   * Gets legend items for category display in the UI.
   *
   * @return array<string, array{label: string, color: string}>
   *   Category ID => legend data with label and indicator
   *   color.
   */
  public function getCategoryLegend(): array;

}
