<?php

declare(strict_types=1);

namespace Drupal\apex_layout\Service\Layout;

/**
 * Interface for Layout Calculator service.
 *
 * Calculates the layout CSS class for container regions from the number of
 * visible sub-regions and theme settings, with per-content-type overrides.
 *
 * @package Drupal\apex_layout\Service\Layout
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface LayoutCalculatorInterface {

  /**
   * Cache ID prefix for layout calculations.
   */
  public const CACHE_PREFIX = 'apex_layout:';

  /**
   * Cache tag for layout invalidation.
   */
  public const CACHE_TAG = 'apex_layout';

  /**
   * The container group names for layout calculations.
   *
   * These are the parent group IDs whose child regions participate
   * in layout calculations.
   *
   * @var string[]
   */
  public const CONTAINER_GROUPS = ['top', 'main', 'bottom', 'footer'];

  /**
   * Maps each container to its child regions for layout calculations.
   *
   * Must match the regions rendered inside each container template partial.
   * Standalone regions such as content_above and content_below are excluded
   * even if apex.regions.yml groups them.
   *
   * @var array<string, string[]>
   */
  public const CONTAINER_CHILDREN = [
    'top' => ['top_first', 'top_second', 'top_third'],
    'main' => ['sidebar_first', 'content', 'sidebar_second'],
    'bottom' => ['bottom_first', 'bottom_second', 'bottom_third', 'bottom_fourth'],
    'footer' => ['footer_first', 'footer_second', 'footer_third'],
  ];

  /**
   * Calculates the layout class for a container region.
   *
   * Determines the appropriate CSS layout class based on:
   * 1. Number of sub-regions with content
   * 2. Theme settings for column proportions
   * 3. Per-content-type overrides (if enabled)
   * 4. Smart defaults for main region sidebars.
   *
   * @param string $container
   *   The container region name (top, main, bottom, footer).
   * @param array<string, mixed> $page
   *   The page render array containing region content.
   * @param string|null $contentType
   *   The current content type for per-type overrides, or NULL.
   *
   * @return string
   *   The CSS layout class (e.g., 'apex-col-2-1', 'apex-col-1-1-1').
   */
  public function calculateLayout(string $container, array $page, ?string $contentType = NULL): string;

  /**
   * Counts the number of sub-regions with content in a container.
   *
   * @param string $container
   *   The container region name.
   * @param array<string, mixed> $page
   *   The page render array.
   *
   * @return int
   *   The number of sub-regions with renderable content.
   */
  public function countActiveRegions(string $container, array $page): int;

  /**
   * Checks if a specific region has renderable content.
   *
   * @param string $region
   *   The region machine name.
   * @param array<string, mixed> $page
   *   The page render array.
   *
   * @return bool
   *   TRUE if the region has content, FALSE otherwise.
   */
  public function regionHasContent(string $region, array $page): bool;

  /**
   * Gets the configured layout setting for a region and column count.
   *
   * @param string $container
   *   The container region name.
   * @param int $columnCount
   *   The number of columns (2, 3, or 4).
   * @param string|null $contentType
   *   Optional content type for per-type override.
   *
   * @return string|null
   *   The configured layout class, or NULL if using default.
   */
  public function getConfiguredLayout(string $container, int $columnCount, ?string $contentType = NULL): ?string;

  /**
   * Gets the mobile layout order setting.
   *
   * @return string|null
   *   The mobile layout order value, or NULL if not set.
   */
  public function getMobileLayoutOrder(): ?string;

  /**
   * Checks if per-content-type layout overrides are enabled for a container.
   *
   * @param string $container
   *   The container region name.
   *
   * @return bool
   *   TRUE if per-type overrides are enabled, FALSE otherwise.
   */
  public function isPerTypeLayoutEnabled(string $container): bool;

  /**
   * Converts a layout class name to a CSS grid-template-columns value.
   *
   * The value is the --apex-grid-dynamic custom property, set inline on the
   * grid container so one CSS rule handles all grid layouts.
   *
   * Returns empty string for single-column layouts (apex-grid-1), and for any
   * value that is not a generated `apex-grid-<n>[-<n>...]` class. The result
   * reaches an inline `style` attribute and the class comes from settings a
   * config import can set freely, so the shape is validated.
   *
   * @param string $layoutClass
   *   The layout class (e.g., 'apex-grid-2-1', 'apex-grid-3').
   *
   * @return string
   *   The CSS grid-template-columns value, or empty string for single column.
   *   Examples:
   *   - 'apex-grid-2-1' → 'minmax(0,2fr) minmax(0,1fr)'
   *   - 'apex-grid-3'   → 'repeat(3,minmax(0,1fr))'
   *   - 'apex-grid-1'   → ''
   */
  public function classToGridColumns(string $layoutClass): string;

  /**
   * Clears the layout calculation cache.
   *
   * @return void
   *   This method returns nothing.
   */
  public function clearCache(): void;

}
