<?php

declare(strict_types=1);

namespace Drupal\apex_menu_badge;

use Drupal\Core\Cache\RefinableCacheableDependencyInterface;
use Drupal\Core\Url;

/**
 * Interface for the automatic badge service.
 *
 * Automatic badges derive from the linked content: a node created inside the
 * "new" window earns New, one changed inside the "updated" window earns
 * Updated. Nothing else in the module reads node data.
 *
 * The interface lets MenuBadgeManager's unit tests substitute this service;
 * a concrete final class as a constructor argument cannot be.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface AutoBadgeServiceInterface {

  /**
   * Determines an automatic badge for a URL based on linked content.
   *
   * @param \Drupal\Core\Url $url
   *   The URL to analyze.
   * @param \Drupal\Core\Cache\RefinableCacheableDependencyInterface $cacheability
   *   Collector for this render: receives the linked node's cache tags and,
   *   while a time window is open, the max-age at which the answer changes.
   *
   * @return array{type: string, text: string, style: string, css_class: string, auto: bool}|null
   *   Badge data if an automatic badge applies, NULL otherwise. The array is
   *   shorter than the `apex_menu_badge:badge` prop set; MenuBadgeManager
   *   normalizes it before it reaches a template.
   */
  public function getAutoBadgeForUrl(Url $url, RefinableCacheableDependencyInterface $cacheability): ?array;

  /**
   * Gets an automatic badge for a node based on its age.
   *
   * @param int $nodeId
   *   The node ID.
   * @param \Drupal\Core\Cache\RefinableCacheableDependencyInterface $cacheability
   *   Collector for this render; see ::getAutoBadgeForUrl().
   *
   * @return array{type: string, text: string, style: string, css_class: string, auto: bool}|null
   *   Badge data if applicable, NULL otherwise.
   */
  public function getAutoBadgeForNode(int $nodeId, RefinableCacheableDependencyInterface $cacheability): ?array;

}
