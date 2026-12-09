<?php

declare(strict_types=1);

namespace Drupal\apex_breadcrumb;

/**
 * Canonical default values for every apex_breadcrumb theme setting.
 *
 * Single source of truth: the config schema `default_value` and the
 * `?? FALSE` fallbacks in
 * {@see \Drupal\apex_breadcrumb\EventSubscriber\ThemeSettingsSubscriber}
 * both resolve to the constants declared here. The schema YAML cannot
 * reference PHP, so ApexBreadcrumbDefaultsDriftTest asserts each schema
 * `default_value` equals the matching constant.
 *
 * @package Drupal\apex_breadcrumb
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ApexBreadcrumbDefaults {

  /**
   * Show the current page title in the breadcrumb trail.
   */
  public const CURRENT_PAGE_ON = FALSE;

  /**
   * Show the parent pages from the URL path in the breadcrumb trail.
   */
  public const PARENTS_ON = FALSE;

  /**
   * Enable horizontal scrolling for long breadcrumbs.
   */
  public const SCROLL_ON = FALSE;

  /**
   * The entity canonical routes this builder handles, mapped to their param.
   *
   * The single roster, used by `ApexBreadcrumbBuilder::applies()` and
   * `addEntityCacheTags()`. The value is the route parameter name, so a route
   * cannot be handled without its cache tags; a route missing from the tag
   * map would silently serve a stale title from cache after a rename.
   *
   * The title dispatch calls a different method per entity type, so it stays
   * a `match` and is pinned instead: `ApexBreadcrumbRouteRosterDriftTest`
   * drives every key here through the public `applies()`.
   *
   * @var array<string, string>
   */
  public const ENTITY_ROUTES = [
    'entity.node.canonical' => 'node',
    'entity.taxonomy_term.canonical' => 'taxonomy_term',
    'entity.user.canonical' => 'user',
    'entity.webform.canonical' => 'webform',
  ];

  /**
   * Maps each config schema key to its canonical default value.
   *
   * The drift test iterates this map.
   *
   * @var array<string, bool>
   */
  public const SCHEMA_DEFAULTS = [
    'breadcrumb__current_page_on' => self::CURRENT_PAGE_ON,
    'breadcrumb__parents_on' => self::PARENTS_ON,
    'breadcrumb__scroll_on' => self::SCROLL_ON,
  ];

}
