<?php

declare(strict_types=1);

namespace Drupal\apex_form\Service\Form;

/**
 * Builds the "Filter links" box for the side navigation regions.
 *
 * The box narrows a region to the links whose text matches what is typed.
 * Which regions can have one is ApexFormDefaults::FILTER_REGIONS.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface RegionFilterBuilderInterface {

  /**
   * Whether the filter box is switched on for a region.
   *
   * @param string $region
   *   The region machine name.
   * @param string $themeName
   *   The theme whose settings are read.
   *
   * @return bool
   *   TRUE when the region supports a box and its setting is on.
   */
  public function isOn(string $region, string $themeName): bool;

  /**
   * Builds the box's render array for one region.
   *
   * A Drupal search element, so core prints its own form-item wrapper,
   * label and classes, plus a status line read by screen readers. The box
   * starts hidden; the behavior shows it, so a page without JavaScript never
   * shows a box that does nothing.
   *
   * @param string $region
   *   The region machine name.
   * @param string $themeName
   *   The theme whose settings decided the box; used for cache tags.
   *
   * @return array<string, mixed>
   *   The render array.
   */
  public function build(string $region, string $themeName): array;

}
