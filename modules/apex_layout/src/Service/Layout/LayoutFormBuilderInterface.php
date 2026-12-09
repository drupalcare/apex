<?php

declare(strict_types=1);

namespace Drupal\apex_layout\Service\Layout;

/**
 * Interface for Layout Form Builder service.
 *
 * Builds form elements for layout theme settings.
 *
 * @package Drupal\apex_layout\Service\Layout
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface LayoutFormBuilderInterface {

  /**
   * Builds the two-column layout select element.
   *
   * @param string $region
   *   The region name (top, main, bottom, footer).
   * @param mixed $defaultValue
   *   The current/default value for the field.
   *
   * @return array<string, mixed>
   *   A form element array for the select field.
   */
  public function buildTwoColumnSelect(string $region, mixed $defaultValue = NULL): array;

  /**
   * Builds the three-column layout select element.
   *
   * @param string $region
   *   The region name.
   * @param mixed $defaultValue
   *   The current/default value for the field.
   *
   * @return array<string, mixed>
   *   A form element array for the select field.
   */
  public function buildThreeColumnSelect(string $region, mixed $defaultValue = NULL): array;

  /**
   * Builds the four-column layout select element.
   *
   * @param string $region
   *   The region name.
   * @param mixed $defaultValue
   *   The current/default value for the field.
   *
   * @return array<string, mixed>
   *   A form element array for the select field.
   */
  public function buildFourColumnSelect(string $region, mixed $defaultValue = NULL): array;

  /**
   * Builds the mobile layout order select element.
   *
   * @param mixed $defaultValue
   *   The current/default value for the field.
   *
   * @return array<string, mixed>
   *   A form element array for the select field.
   */
  public function buildMobileLayoutSelect(mixed $defaultValue = NULL): array;

  /**
   * Builds the enable per-type layout checkbox.
   *
   * @param string $region
   *   The region name.
   * @param mixed $defaultValue
   *   The current/default value for the field.
   *
   * @return array<string, mixed>
   *   A form element array for the checkbox.
   */
  public function buildPerTypeEnableCheckbox(string $region, mixed $defaultValue = NULL): array;

  /**
   * Builds the per-content-type layout override form elements.
   *
   * @param string $region
   *   The region name.
   * @param int $columnCount
   *   The number of columns (2, 3, or 4).
   * @param array<string, mixed> $defaultValues
   *   Associative array of content_type => layout_value.
   * @param string $statesSelector
   *   Full HTML name attribute for the controlling checkbox, e.g.
   *   'apex_settings[global][layout_dimensions][layout__per_type_top_on]'.
   *   Required inside a #tree container so #states matches the input name.
   *
   * @return array<string, mixed>
   *   A form element array with select fields for each content type.
   */
  public function buildPerTypeLayoutSelects(string $region, int $columnCount, array $defaultValues = [], string $statesSelector = ''): array;

  /**
   * Builds a per-content-type accordion with all column layout overrides.
   *
   * Each content type gets its own collapsible details element containing
   * select fields for each requested column count. The whole accordion is
   * conditionally visible when the enable checkbox is checked.
   *
   * @param string $region
   *   The region name (top, main, bottom, footer).
   * @param int[] $columnCounts
   *   Column counts to include per content type, e.g. [2, 3] or [2, 3, 4].
   * @param string $statesSelector
   *   Full HTML name attribute for the controlling checkbox (required inside
   *   a #tree container). Falls back to a short ':input[name=...]' selector.
   *
   * @return array<string, mixed>
   *   A container form element with one details child per content type, each
   *   containing select elements keyed by their theme-settings key
   *   (e.g. layout__top_2col_article).
   */
  public function buildPerTypeLayoutAccordion(string $region, array $columnCounts, string $statesSelector = ''): array;

  /**
   * Builds a complete layout settings fieldset for a container region.
   *
   * Includes all column layout selects (2, 3, 4 col), enable per-type checkbox,
   * and conditionally visible per-type override fields.
   *
   * @param string $region
   *   The container region name (top, main, bottom, footer).
   * @param array<string, mixed> $defaults
   *   Default values with keys:
   *   - layout__{region}_2col: Two-column layout.
   *   - layout__{region}_3col: Three-column layout.
   *   - layout__{region}_4col: Four-column layout.
   *   - layout__per_type_{region}_on: Per-type enable flag.
   *   - layout__{region}_{n}col_{type}: Per-type overrides.
   *
   * @return array<string, mixed>
   *   A complete form fieldset array.
   */
  public function buildRegionLayoutFieldset(string $region, array $defaults = []): array;

}
