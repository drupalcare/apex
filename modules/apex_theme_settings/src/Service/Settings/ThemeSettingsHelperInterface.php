<?php

declare(strict_types=1);

namespace Drupal\apex_theme_settings\Service\Settings;

/**
 * Interface for theme settings helper service.
 *
 * Provides helper methods for APEX theme settings management including
 * region classification, block status detection, and content type retrieval.
 *
 * @package Drupal\apex_theme_settings\Service\Settings
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface ThemeSettingsHelperInterface {

  /**
   * Regions that should never show settings (utility/hidden).
   *
   * These never get an accordion in the theme settings form.
   */
  public const HIDDEN_REGIONS = [
    'hidden',
  ];

  /**
   * Gets list of regions that have blocks assigned.
   *
   * @param string $themeName
   *   The theme machine name.
   *
   * @return list<string>
   *   Array of region machine names that have blocks.
   */
  public function getRegionsWithBlocks(string $themeName): array;

  /**
   * Counts enabled regions per container.
   *
   * A region is considered "enabled" if it has at least one active block.
   *
   * @param string $themeName
   *   The theme machine name.
   *
   * @return array<string, int>
   *   Array with container keys (top, main, bottom, footer) and counts.
   */
  public function countEnabledRegionsPerContainer(string $themeName): array;

  /**
   * Gets the status of a specific region.
   *
   * @param string $region
   *   The region machine name.
   * @param string $themeName
   *   The theme machine name.
   *
   * @return string
   *   One of: 'enabled', 'disabled', or 'empty'.
   */
  public function getRegionStatus(string $region, string $themeName): string;

  /**
   * Checks if a region has at least one enabled block.
   *
   * @param string $region
   *   The region machine name.
   * @param string $themeName
   *   The theme machine name.
   *
   * @return bool
   *   TRUE if region has enabled blocks, FALSE otherwise.
   */
  public function regionHasEnabledBlocks(string $region, string $themeName): bool;

  /**
   * Builds a render array for the region status dashboard card.
   *
   * Returns a compact card grid showing enabled region counts per
   * container with a link to block management. Intended for inline
   * rendering within the theme settings form.
   *
   * @param string $themeName
   *   The theme machine name.
   *
   * @return array<string, mixed>
   *   A render array for the status dashboard.
   */
  public function buildStatusDashboard(string $themeName): array;

  /**
   * Gets all regions defined in a theme's info.yml.
   *
   * This dynamically reads regions from the theme, supporting sub-themes
   * that may have added or removed regions.
   *
   * @param string $themeName
   *   The theme machine name.
   *
   * @return array<int|string, string|\Drupal\Core\StringTranslation\TranslatableMarkup>
   *   Associative array of region machine names to labels. Keys are
   *   int|string because a numeric region name arrives as an int key; labels
   *   come from core's Theme::listVisibleRegions().
   */
  public function getThemeRegions(string $themeName): array;

  /**
   * Gets organized region data with block status.
   *
   * Returns regions organized into containers and singles, with
   * information about which regions have blocks.
   *
   * @param string $themeName
   *   The theme machine name.
   *
   * @return array{
   *   all: array<int|string, string>,
   *   with_blocks: list<string>,
   *   containers: array<string, array{
   *     label: string|\Drupal\Core\StringTranslation\TranslatableMarkup,
   *     regions: array<int|string, array{
   *       label: string,
   *       has_blocks: bool,
   *       status: string,
   *     }>,
   *   }>,
   *   singles: array<string, array{
   *     label: string,
   *     has_blocks: bool,
   *     status: string,
   *   }>,
   *   }
   *   Array with keys:
   *   - all: All regions with labels
   *   - with_blocks: Regions that have blocks assigned
   *   - containers: Grouped container regions
   *   - singles: Single (non-grouped) regions
   */
  public function getOrganizedRegions(string $themeName): array;

}
