<?php

declare(strict_types=1);

namespace Drupal\apex\Service\Cache;

use Drupal\Core\Asset\AssetCollectionOptimizerInterface;
use Drupal\Core\Asset\AssetQueryStringInterface;
use Drupal\Core\Cache\CacheBackendInterface;
use Drupal\Core\Cache\CacheTagsInvalidatorInterface;
use Drupal\Core\Template\TwigEnvironment;
use Drupal\Core\Theme\Registry;
use Psr\Log\LoggerInterface;

/**
 * Provides APEX cache management functionality.
 *
 * Uses the correct Drupal 11 services for each cache type.
 *
 * @package Drupal\apex\Service\Cache
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class CacheManager implements CacheManagerInterface {

  /**
   * Constructs a CacheManager service.
   *
   * @param \Drupal\Core\Asset\AssetCollectionOptimizerInterface $cssOptimizer
   *   The CSS asset collection optimizer.
   * @param \Drupal\Core\Asset\AssetCollectionOptimizerInterface $jsOptimizer
   *   The JS asset collection optimizer.
   * @param \Drupal\Core\Asset\AssetQueryStringInterface $assetQueryString
   *   Core's owner of the asset cache-busting query string.
   * @param \Drupal\Core\Template\TwigEnvironment $twig
   *   The Drupal Twig environment.
   * @param \Drupal\Core\Theme\Registry $themeRegistry
   *   The theme registry.
   * @param \Drupal\Core\Cache\CacheBackendInterface $renderCache
   *   The render cache backend.
   * @param \Drupal\Core\Cache\CacheTagsInvalidatorInterface $cacheTagsInvalidator
   *   The cache tags invalidator.
   * @param \Psr\Log\LoggerInterface $logger
   *   The logger channel.
   */
  public function __construct(
    private readonly AssetCollectionOptimizerInterface $cssOptimizer,
    private readonly AssetCollectionOptimizerInterface $jsOptimizer,
    private readonly AssetQueryStringInterface $assetQueryString,
    private readonly TwigEnvironment $twig,
    private readonly Registry $themeRegistry,
    private readonly CacheBackendInterface $renderCache,
    private readonly CacheTagsInvalidatorInterface $cacheTagsInvalidator,
    private readonly LoggerInterface $logger,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function flushCssJs(): void {
    // Delete all aggregated CSS files.
    $this->cssOptimizer->deleteAll();

    // Delete all aggregated JS files.
    $this->jsOptimizer->deleteAll();

    // Bump the asset query string through core's service. Never hand-write a
    // core state key (`asset.css_js_query_string` sits behind
    // AssetQueryString since 10.1): state accepts any key, so a stale name is
    // a silent no-op instead of a fatal.
    $this->assetQueryString->reset();

    $this->logger->notice('APEX CacheManager: Flushed CSS/JS caches');
  }

  /**
   * {@inheritdoc}
   */
  public function flushTwig(): void {
    // Invalidate compiled Twig templates.
    // This clears templates and forces rebuild on next request.
    $this->twig->invalidate();

    $this->logger->notice('APEX CacheManager: Flushed Twig cache');
  }

  /**
   * {@inheritdoc}
   */
  public function flushThemeRegistry(): void {
    // Reset theme registry to rescan hook_theme(), templates, preprocessors.
    $this->themeRegistry->reset();

    $this->logger->notice('APEX CacheManager: Reset theme registry');
  }

  /**
   * {@inheritdoc}
   */
  public function flushRender(): void {
    // Delete all render cache entries.
    $this->renderCache->deleteAll();

    $this->logger->notice('APEX CacheManager: Flushed render cache');
  }

  /**
   * {@inheritdoc}
   */
  public function flushAll(): void {
    $this->flushCssJs();
    $this->flushTwig();
    $this->flushRender();

    $this->logger->notice('APEX CacheManager: Flushed all frontend caches');
  }

  /**
   * {@inheritdoc}
   */
  public function invalidateTags(array $tags): void {
    if (empty($tags)) {
      return;
    }

    $this->cacheTagsInvalidator->invalidateTags($tags);

    $this->logger->notice('APEX CacheManager: Invalidated cache tags: @tags', [
      '@tags' => implode(', ', $tags),
    ]);
  }

}
