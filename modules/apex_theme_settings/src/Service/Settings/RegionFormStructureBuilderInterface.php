<?php

declare(strict_types=1);

namespace Drupal\apex_theme_settings\Service\Settings;

/**
 * Interface for region form structure builder.
 *
 * Builds accordion containers and vertical tabs for individual regions
 * and grouped container regions in the theme settings form.
 *
 * @package Drupal\apex_theme_settings\Service\Settings
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface RegionFormStructureBuilderInterface {

  /**
   * Builds form structure for a single region.
   *
   * Creates an accordion container with vertical tabs for the given region.
   * Conditional tabs are added based on the region type:
   * - overlay_search: trigger, behavior, accessibility, layout, advanced tabs
   * - messages: toast notifications tab
   * - title: typography settings tab
   * - hero/highlight: dedicated accessibility tab
   * - nav_primary/nav_footer/nav_offcanvas: dedicated accessibility tab.
   *
   * @param array<string, mixed> $form
   *   The form array to modify.
   * @param string $regionId
   *   The region machine name (e.g., 'overlay_search', 'messages').
   * @param array{label: string, has_blocks: bool, status: string} $regionInfo
   *   Region info array with keys:
   *   - 'label': (string) The human-readable region label.
   *   - 'has_blocks': (bool) Whether the region has blocks assigned.
   *   - 'status': (string) The region status indicator.
   */
  public function buildSingleRegion(array &$form, string $regionId, array $regionInfo): void;

  /**
   * Builds form structure for a grouped container region.
   *
   * Creates an accordion container with vertical tabs for the container,
   * including region configuration, styling & design, accessibility,
   * and individual region settings tabs for child regions with blocks.
   *
   * @param array<string, mixed> $form
   *   The form array to modify.
   * @param string $containerId
   *   The container machine name (e.g., 'top_container', 'main_container').
   * @param array{label: string|\Drupal\Core\StringTranslation\TranslatableMarkup, regions: array<int|string, array{label: string, has_blocks: bool, status: string}>} $containerInfo
   *   Container info array with keys:
   *   - 'label': (string) The human-readable container label.
   *   - 'regions': (array) Associative array of child regions keyed by
   *     region ID, each containing:
   *     - 'label': (string) The child region label.
   *     - 'has_blocks': (bool) Whether the child region has blocks.
   *     - 'status': (string) The child region status.
   * @param list<string> $regionsWithBlocks
   *   List of region IDs that have blocks assigned.
   */
  public function buildGroupedContainer(array &$form, string $containerId, array $containerInfo, array $regionsWithBlocks): void;

}
