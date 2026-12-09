<?php

declare(strict_types=1);

namespace Drupal\apex_share\Service\Share;

/**
 * Interface for the share renderer service.
 *
 * Builds the share buttons render array from a (url, title) pair —
 * entity-agnostic so both the node pseudo-field path and the block
 * path (non-entity routes: Views, custom, homepage) produce the exact
 * same SDC output.
 *
 * @package Drupal\apex_share\Service\Share
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface ShareRendererInterface {

  /**
   * Builds the share buttons render array.
   *
   * @param string $pageUrl
   *   Absolute canonical URL of the page being shared.
   * @param string $pageTitle
   *   Page title (used by the Web Share API and aria-label context).
   * @param array<int, string> $cacheTags
   *   Cache tags contributed by the shared resource.
   * @param array<int, string> $cacheContexts
   *   Cache contexts; defaults to ['url.path', 'theme'].
   * @param string|null $positionOverride
   *   Replaces the theme setting `share__position` when set ('inline',
   *   'float_left', 'float_right', 'bottom_bar'); NULL uses the setting.
   *   Listing view modes pass 'inline' so fixed bars do not stack.
   *
   * @return array<string, mixed>|null
   *   The share buttons render array (`#type => component`,
   *   `#component => 'apex_share:bar'`), or NULL if share buttons
   *   should not be displayed for this page (no enabled platforms).
   */
  public function build(
    string $pageUrl,
    string $pageTitle,
    array $cacheTags = [],
    array $cacheContexts = ['url.path', 'theme'],
    ?string $positionOverride = NULL,
  ): ?array;

}
