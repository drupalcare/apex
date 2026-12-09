<?php

declare(strict_types=1);

namespace Drupal\apex_menu\Service\Menu;

use Drupal\Core\Cache\CacheableDependencyInterface;

/**
 * Contract for the module that owns menu-item icon data.
 *
 * `$item['icon']` is written only by MenuItemProcessor, but the value is
 * stored, validated, sanitized and opted in to by `apex_menu_icon`, so this
 * module asks for the payload instead of reading `link.options['apex_icon']`.
 *
 * The parent declares the contract and never names the sub-module; the wiring
 * is a single `@?` argument in apex_menu.services.yml that resolves to NULL
 * when the sub-module is absent. The opt-in and SVG sanitization must be
 * applied by the owner, because the `apex_menu_icon:icon` SDC prints
 * `{{ svg|raw }}` on the promise that the SVG is sanitized upstream.
 *
 * The returned array is the `apex_menu_icon:icon` SDC's prop set.
 *
 * It is a CacheableDependencyInterface because whatever the implementation
 * reads (opt-in list, settings) varies every menu render, including those
 * with no icon; `apex_menu` merges it into every menu so toggling the feature
 * invalidates cached menus.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface MenuIconProviderInterface extends CacheableDependencyInterface {

  /**
   * Builds the render-ready icon payload for one menu link.
   *
   * Implementations apply every guard the feature owns — the per-menu opt-in,
   * SVG sanitization, and the "no icon" cases — and return NULL when the item
   * must render without an icon. A NULL return is the only way to say "no
   * icon"; an empty payload is not a valid answer.
   *
   * @param array<string, mixed> $linkOptions
   *   The menu link's stored `link.options` array, exactly as the entity
   *   holds it. Implementations read their own key out of it.
   * @param string $menuName
   *   Machine name of the menu the link belongs to, for the per-menu opt-in.
   *
   * @return array{svg: string, position: string, height: int, width: int, color: string}|null
   *   The `apex_menu_icon:icon` prop set, or NULL when no icon should render.
   */
  public function buildIcon(array $linkOptions, string $menuName): ?array;

}
