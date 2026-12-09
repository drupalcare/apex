<?php

declare(strict_types=1);

namespace Drupal\apex_widgets\Service\Pager;

use Drupal\Core\Cache\CacheableMetadata;

/**
 * Finds the pages before and after the current one in a menu.
 *
 * @package Drupal\apex_widgets\Service\Pager
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface MenuPagerSourceInterface {

  /**
   * The previous and next links around the current page.
   *
   * @param string $menu
   *   The menu machine name.
   * @param string $scope
   *   `siblings` or `tree` (ApexWidgetsDefaults::PAGER_SCOPES).
   * @param \Drupal\Core\Cache\CacheableMetadata $cacheMetadata
   *   Receives everything the answer depends on: the menu, the active
   *   trail, each link's access and each generated URL.
   *
   * @return array{previous: array{url: string, title: string}|null, next: array{url: string, title: string}|null}
   *   Each side is NULL at that end of the order, or when the current page
   *   is not in the menu.
   */
  public function neighbours(string $menu, string $scope, CacheableMetadata $cacheMetadata): array;

}
