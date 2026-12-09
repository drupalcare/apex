<?php

declare(strict_types=1);

namespace Drupal\apex_display\Service\Display;

/**
 * Interface for region visibility service.
 *
 * Provides visibility options and calculations for regions
 * (top, bottom, footer, highlight, hero) based on theme settings
 * and current page context.
 *
 * @package Drupal\apex_display\Service\Display
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface RegionVisibilityInterface {

  /**
   * Visibility option: Show on all pages.
   */
  public const VISIBLE_ALL = 0;

  /**
   * Visibility option: Show on homepage only.
   */
  public const VISIBLE_HOME_ONLY = 1;

  /**
   * Visibility option: Show on all pages except home.
   */
  public const VISIBLE_EXCEPT_HOME = 2;

  /**
   * Gets the visibility options for the dropdown.
   *
   * @return array<int, \Drupal\Core\StringTranslation\TranslatableMarkup>
   *   Array of visibility options keyed by value.
   */
  public function getVisibilityOptions(): array;

  /**
   * Builds a visibility select form element for a region.
   *
   * @param string $region
   *   The region name (e.g., 'top', 'bottom', 'footer').
   * @param int|null $defaultValue
   *   The default value for the select.
   *
   * @return array<string, mixed>
   *   A Drupal form element array.
   */
  public function buildVisibilitySelect(string $region, ?int $defaultValue = NULL): array;

  /**
   * Determines if a region should be visible based on settings.
   *
   * @param int $visibilitySetting
   *   The visibility setting value (0, 1, or 2).
   * @param bool $isFront
   *   Whether the current page is the front page.
   *
   * @return bool
   *   TRUE if the region should be visible, FALSE otherwise.
   */
  public function isRegionVisible(int $visibilitySetting, bool $isFront): bool;

  /**
   * Gets visibility status for all regions.
   *
   * @param bool $isFront
   *   Whether the current page is the front page.
   *
   * @return array{show_top_region: bool, show_bottom_region: bool, show_footer_region: bool, show_highlight_region: bool, show_hero_region: bool}
   *   Array with keys:
   *   - show_top_region: (bool) Whether to show top region.
   *   - show_bottom_region: (bool) Whether to show bottom region.
   *   - show_footer_region: (bool) Whether to show footer region.
   *   - show_highlight_region: (bool) Whether to show highlight region.
   *   - show_hero_region: (bool) Whether to show the hero region.
   */
  public function getRegionVisibilityStatus(bool $isFront): array;

  /**
   * Resolves the page regions that must be hidden on the current page.
   *
   * Expands each visibility setting into region machine names using the
   * canonical region metadata: top, bottom and footer expand to their member
   * columns; highlight and hero map to themselves.
   *
   * @param bool $isFront
   *   Whether the current page is the front page.
   *
   * @return list<string>
   *   Region machine names whose render arrays should be removed.
   */
  public function getHiddenRegions(bool $isFront): array;

}
