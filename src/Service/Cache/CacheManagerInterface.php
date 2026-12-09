<?php

declare(strict_types=1);

namespace Drupal\apex\Service\Cache;

/**
 * Interface for APEX cache management service.
 *
 * Provides methods to selectively flush different types of Drupal caches.
 * This allows fine-grained control over cache clearing without using drush cr.
 *
 * @package Drupal\apex\Service\Cache
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface CacheManagerInterface {

  /**
   * Flushes CSS and JavaScript aggregation caches.
   *
   * This clears:
   * - Aggregated CSS files (asset optimizer)
   * - Aggregated JS files (asset optimizer)
   * - Asset query string (forces browser re-fetch via ?v=xyz)
   *
   * Use after modifying CSS/JS files or when generated CSS changes.
   */
  public function flushCssJs(): void;

  /**
   * Flushes Twig template cache.
   *
   * This clears compiled Twig templates and forces rebuild on next request.
   * Use after modifying .html.twig files.
   */
  public function flushTwig(): void;

  /**
   * Resets theme registry.
   *
   * This forces Drupal to re-scan:
   * - hook_theme() implementations
   * - Template files
   * - Preprocessors.
   *
   * Use when adding new templates or theme hooks.
   */
  public function flushThemeRegistry(): void;

  /**
   * Flushes render cache only.
   *
   * This clears:
   * - Rendered entity/block/page caches.
   *
   * Use when content needs to be re-rendered without full rebuild.
   */
  public function flushRender(): void;

  /**
   * Flushes all frontend caches (CSS/JS, Twig, Render).
   *
   * Convenience method to clear all display-related caches.
   * Use when multiple types of changes occurred.
   */
  public function flushAll(): void;

  /**
   * Invalidates specific cache tags.
   *
   * @param string[] $tags
   *   Array of cache tags to invalidate.
   */
  public function invalidateTags(array $tags): void;

}
