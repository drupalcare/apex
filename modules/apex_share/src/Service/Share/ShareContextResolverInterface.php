<?php

declare(strict_types=1);

namespace Drupal\apex_share\Service\Share;

/**
 * Resolves (url, title, cacheTags) for the currently-active route.
 *
 * Used by ApexShareBlock:
 *   - Entity routes: entity canonical URL, label and cache tags.
 *   - Other routes: URL::fromRouteMatch(), route title, no tags.
 *   - Admin / API / 404 routes: NULL (block renders nothing).
 *
 * URLs are built with core's URL API so aliases, language prefixes and
 * outbound path processors apply.
 *
 * @package Drupal\apex_share\Service\Share
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface ShareContextResolverInterface {

  /**
   * Resolves share context for the current route.
   *
   * @return array{url: string, title: string, cacheTags: list<string>}|null
   *   Array with:
   *   - `url` — absolute canonical URL;
   *   - `title` — page title string;
   *   - `cacheTags` — list of cache tags to bubble.
   *
   *   NULL when the current route is not shareable (admin, API, 404,
   *   unrouted request).
   */
  public function resolveFromCurrentRoute(): ?array;

}
