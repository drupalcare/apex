<?php

declare(strict_types=1);

namespace Drupal\apex_menu\Service\Menu;

/**
 * Builds flat props from Drupal menu-item data for the apex_menu:item SDC.
 *
 * Pure projection. Converts the enriched Drupal menu tree (after
 * MenuItemProcessor has injected badge/icon/extra_classes) plus
 * render-time context (menu_type, menu_name, menu_level, loop_index,
 * etc.) into the flat prop shape the SDC expects. Keeps render-shape
 * concerns out of MenuItemProcessor (which stays enrichment-only) and
 * out of Twig (which stays presentational).
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface MenuItemPropsBuilderInterface {

  /**
   * Builds props for a single menu item.
   *
   * @param array<string, mixed> $item
   *   Drupal menu-tree item array. Expected keys: url (URL), title
   *   (string|Markup|render array), is_expanded (bool), in_active_trail
   *   (bool), attributes (Attribute), extra_classes (array<string>),
   *   icon (array|null), badge (array|null), original_link
   *   (MenuLinkInterface|null).
   * @param array<string, mixed> $context
   *   Render-time context. Required keys: menu_name (string),
   *   menu_level (int), loop_index (int), item_classes_prefix
   *   ('separate'|'combined'), has_data_parent (bool),
   *   toggler_selector_value (string), aria_id (string),
   *   svg_icon_markup (string), current_path_string (string — used for
   *   aria-current="page" detection).
   *
   * @return array<string, mixed>
   *   Flat props array matching apex_menu:item SDC schema.
   */
  public function fromLink(array $item, array $context): array;

}
