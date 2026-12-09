<?php

declare(strict_types=1);

namespace Drupal\apex_schemes\Service\Form;

/**
 * Interface for building the region color grid form section.
 *
 * Builds the accordion-based color editing UI for all APEX
 * regions. Each region gets a collapsible panel with 15 color
 * fields organized in a responsive grid.
 *
 * @package Drupal\apex_schemes\Service\Form
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface RegionColorFormBuilderInterface {

  /**
   * Builds the region colors form section.
   *
   * Returns a complete render array containing accordion
   * controls, region groups, color legend per region, and
   * 15 color picker fields per region.
   *
   * @param array<string, array<string, string>> $existingRegions
   *   Existing region color values from the entity:
   *   [region_id => [field_id => color_value]].
   *
   * @return array<string, mixed>
   *   A Form API render array for the regions section.
   */
  public function buildRegionsSection(
    array $existingRegions,
  ): array;

}
