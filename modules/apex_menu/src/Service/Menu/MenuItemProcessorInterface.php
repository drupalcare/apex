<?php

declare(strict_types=1);

namespace Drupal\apex_menu\Service\Menu;

use Drupal\Core\Cache\RefinableCacheableDependencyInterface;

/**
 * Interface for menu item processor service.
 *
 * Processes menu items to inject badge, icon, and feature data used by
 * APEX menu templates. Handles recursive tree traversal, entity option
 * loading, badge expiration, auto-badge delegation, and icon extraction.
 *
 * @package Drupal\apex_menu\Service\Menu
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface MenuItemProcessorInterface {

  /**
   * Recursively processes menu items to inject badge and icon data.
   *
   * Walks the menu item tree, loading entity options for each
   * menu_link_content item and attaching badge/icon render data. Returns
   * aggregate stats indicating whether any item in the tree has badges or
   * icons.
   *
   * @param array<string, array<string, mixed>> $items
   *   The menu items array, passed by reference. Each item may contain:
   *   - original_link: (\Drupal\Core\Menu\MenuLinkInterface) The menu link.
   *   - below: (array) Child menu items.
   *   After processing, items may also contain:
   *   - badge: (array) Badge render data with keys type, text, style,
   *     text_size, bg_color, text_color, expires_date, expires_time,
   *     css_class.
   *   - icon: (array) Icon render data with keys svg, position, height,
   *     width, size, color, css_class.
   *   - extra_classes: (array) Additional CSS classes for the li element.
   * @param \Drupal\Core\Cache\RefinableCacheableDependencyInterface $cacheability
   *   The menu's cacheability collector; badge building adds the tags,
   *   contexts and max-age the badges depend on (see
   *   MenuBadgeProviderInterface::buildBadge()).
   *
   * @return array{has_badges: bool, has_icons: bool}
   *   Stats array with keys:
   *   - has_badges: (bool) TRUE if any item has a badge.
   *   - has_icons: (bool) TRUE if any item has an icon.
   */
  public function processItems(array &$items, RefinableCacheableDependencyInterface $cacheability): array;

  /**
   * Scans menu items to detect if any have badges or icons.
   *
   * Performs a lightweight recursive scan of the menu tree, loading entity
   * options to check for apex_badge and apex_icon data without modifying
   * the items. Exits early once both features are detected.
   *
   * @param array<string, array<string, mixed>> $items
   *   The menu items array. Each item may contain:
   *   - original_link: (\Drupal\Core\Menu\MenuLinkInterface) The menu link.
   *   - below: (array) Child menu items.
   * @param \Drupal\Core\Cache\RefinableCacheableDependencyInterface $cacheability
   *   The cacheability collector of whatever prints the result; see
   *   ::processItems().
   *
   * @return array{has_badges: bool, has_icons: bool}
   *   Features array with keys:
   *   - has_badges: (bool) TRUE if any item has a badge.
   *   - has_icons: (bool) TRUE if any item has an icon.
   */
  public function scanForFeatures(array $items, RefinableCacheableDependencyInterface $cacheability): array;

}
