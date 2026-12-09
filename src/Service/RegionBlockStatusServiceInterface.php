<?php

declare(strict_types=1);

namespace Drupal\apex\Service;

use Drupal\Core\Cache\CacheableMetadata;

/**
 * Interface for Region Block Status service.
 *
 * Provides block status information for APEX theme regions, including
 * counting enabled blocks per container and generating admin status messages.
 *
 * @package Drupal\apex\Service
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface RegionBlockStatusServiceInterface {

  /**
   * Region status: has at least one enabled block.
   */
  public const STATUS_ENABLED = 'enabled';

  /**
   * Region status: has blocks but all are disabled.
   */
  public const STATUS_DISABLED = 'disabled';

  /**
   * Region status: no blocks assigned.
   */
  public const STATUS_EMPTY = 'empty';

  /**
   * Counts enabled regions per container.
   *
   * A region is considered "enabled" if it has at least one active block.
   *
   * @param string|null $themeName
   *   The theme machine name. If NULL, uses active theme.
   *
   * @return array<string, int>
   *   Array with container keys and counts:
   *   - top: Number of enabled regions in top container.
   *   - main: Number of enabled regions in main container.
   *   - bottom: Number of enabled regions in bottom container.
   *   - footer: Number of enabled regions in footer container.
   */
  public function countEnabledRegionsPerContainer(?string $themeName = NULL): array;

  /**
   * Gets the status of a specific region.
   *
   * @param string $region
   *   The region machine name.
   * @param string|null $themeName
   *   The theme machine name. If NULL, uses active theme.
   *
   * @return string
   *   One of: 'enabled', 'disabled', or 'empty'.
   */
  public function getRegionStatus(string $region, ?string $themeName = NULL): string;

  /**
   * Gets status for all regions.
   *
   * @param string|null $themeName
   *   The theme machine name. If NULL, uses active theme.
   *
   * @return array<string, string>
   *   Array of region_name => status.
   */
  public function getAllRegionStatuses(?string $themeName = NULL): array;

  /**
   * Checks if a region has any blocks (enabled or disabled).
   *
   * @param string $region
   *   The region machine name.
   * @param string|null $themeName
   *   The theme machine name. If NULL, uses active theme.
   *
   * @return bool
   *   TRUE if region has any blocks, FALSE if empty.
   */
  public function regionHasBlocks(string $region, ?string $themeName = NULL): bool;

  /**
   * Checks if a region has at least one enabled block.
   *
   * This checks block entity status only (database-level).
   * It does NOT evaluate runtime visibility conditions.
   * Use regionHasVisibleBlocks() for runtime checks.
   *
   * @param string $region
   *   The region machine name.
   * @param string|null $themeName
   *   The theme machine name. If NULL, uses active theme.
   *
   * @return bool
   *   TRUE if region has enabled blocks, FALSE otherwise.
   */
  public function regionHasEnabledBlocks(
    string $region,
    ?string $themeName = NULL,
  ): bool;

  /**
   * Checks if a region has visible blocks on the current request.
   *
   * Unlike regionHasEnabledBlocks(), this evaluates all runtime
   * visibility conditions (path, role, content type, custom
   * conditions) via Drupal's block access system. The result
   * reflects what the current user would actually see on the
   * current page.
   *
   * Cache metadata from the access checks is collected into
   * the provided CacheableMetadata object so callers can
   * bubble it properly.
   *
   * @param string $region
   *   The region machine name.
   * @param \Drupal\Core\Cache\CacheableMetadata|null $cacheability
   *   Optional. If provided, cache metadata from block access
   *   checks is merged into this object. Callers should
   *   apply it to their render array for correct cache
   *   invalidation.
   * @param string|null $themeName
   *   The theme machine name. If NULL, uses active theme.
   *
   * @return bool
   *   TRUE if at least one block in the region is accessible
   *   to the current user on the current page.
   */
  public function regionHasVisibleBlocks(
    string $region,
    ?CacheableMetadata $cacheability = NULL,
    ?string $themeName = NULL,
  ): bool;

  /**
   * Gets visibility status for all theme regions.
   *
   * Evaluates runtime visibility for every region, returning
   * a map suitable for passing to page templates.
   *
   * @param \Drupal\Core\Cache\CacheableMetadata|null $cacheability
   *   Optional. Collects cache metadata from all access
   *   checks.
   * @param string|null $themeName
   *   The theme machine name. If NULL, uses active theme.
   *
   * @return array<string, bool>
   *   Array of region_name => TRUE if visible blocks exist.
   */
  public function getVisibleRegions(
    ?CacheableMetadata $cacheability = NULL,
    ?string $themeName = NULL,
  ): array;

}
