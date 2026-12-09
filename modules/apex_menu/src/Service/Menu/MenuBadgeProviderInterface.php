<?php

declare(strict_types=1);

namespace Drupal\apex_menu\Service\Menu;

use Drupal\Core\Cache\CacheableDependencyInterface;
use Drupal\Core\Cache\RefinableCacheableDependencyInterface;
use Drupal\Core\Url;

/**
 * Contract for the module that owns menu-item badge data.
 *
 * The badge twin of MenuIconProviderInterface: `$item['badge']` is written
 * only by MenuItemProcessor, but the value is stored, validated, expired and
 * opted in to by `apex_menu_badge`, so this module asks for the payload
 * instead of reading `link.options['apex_badge']`.
 *
 * The parent declares the contract and never names the sub-module; the wiring
 * is a single `@?` argument in apex_menu.services.yml that resolves to NULL
 * when the sub-module is absent. The automatic badge comes through here too,
 * so the parent holds no badge policy and no guard can be forgotten on one
 * side.
 *
 * The returned array is the `apex_menu_badge:badge` SDC's prop set.
 * Implementations normalize every payload to it (automatic badges included),
 * because the templates read the keys unconditionally.
 *
 * It is a CacheableDependencyInterface because whatever the implementation
 * reads (opt-in list, auto-badge toggle) varies every menu render, including
 * those with no badge; `apex_menu` merges it into every menu so toggling the
 * feature invalidates cached menus.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface MenuBadgeProviderInterface extends CacheableDependencyInterface {

  /**
   * Builds the render-ready badge payload for one menu link.
   *
   * Implementations apply every guard the feature owns — the per-menu opt-in,
   * expiry, the manual/automatic priority — and return NULL when the item must
   * render without a badge. A NULL return is the only way to say "no badge";
   * an empty payload is not a valid answer.
   *
   * @param array<string, mixed> $linkOptions
   *   The menu link's stored `link.options` array, exactly as the entity holds
   *   it. Implementations read their own key out of it.
   * @param string $menuName
   *   Machine name of the menu the link belongs to, for the per-menu opt-in.
   * @param \Drupal\Core\Url|null $url
   *   The link's target, when it could be resolved. Implementations that
   *   derive automatic badges from the linked content need it; NULL simply
   *   means no automatic badge can be determined for this link.
   * @param \Drupal\Core\Cache\RefinableCacheableDependencyInterface $cacheability
   *   The caller's collector for this one render (the pattern of core's
   *   LocalTaskManagerInterface::getTasksBuild()). The implementation adds
   *   every tag, context and max-age the answer depends on, including when
   *   it returns NULL: a time-dependent badge (expiry, "New") must bound the
   *   max-age so the menu is rebuilt when the answer changes.
   *   ::getCacheMaxAge() stays the item-independent part only.
   *
   * @return array{type: string, text: string, style: string, text_size: int, bg_color: string, text_color: string, css_class: string}|null
   *   The `apex_menu_badge:badge` prop set, or NULL when no badge should
   *   render.
   */
  public function buildBadge(
    array $linkOptions,
    string $menuName,
    ?Url $url,
    RefinableCacheableDependencyInterface $cacheability,
  ): ?array;

}
