<?php

declare(strict_types=1);

namespace Drupal\apex_patterns\Service\Plugin;

use Drupal\Core\Cache\CacheableMetadata;

/**
 * Builds the library samples that are a real plugin rendered on this site.
 *
 * Block, single directory component and layout samples, and the element
 * pager, which needs the pager manager.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface PluginSampleBuilderInterface {

  /**
   * Whether the plugin or component a registry component names exists.
   *
   * @param array<string, mixed> $component
   *   A registry component.
   *
   * @return bool
   *   TRUE when it exists or the source names no plugin.
   */
  public function pluginExists(array $component): bool;

  /**
   * A block component: the real block, built for the viewer.
   *
   * Blocks that describe the current page (task tabs, page title,
   * breadcrumb) render what they show for THIS page. A block the viewer may not
   * see, one that builds nothing, or one that cannot build here gives NULL.
   *
   * @param array<string, mixed> $component
   *   A registry component with a `block`.
   * @param \Drupal\Core\Cache\CacheableMetadata $cache
   *   Collects cache metadata.
   *
   * @return array<string, mixed>|null
   *   The block's render array, or NULL.
   */
  public function blockSample(array $component, CacheableMetadata $cache): ?array;

  /**
   * A single directory component, rendered with props from its own schema.
   *
   * A variant slug selects the shape (back to top) or the loader style
   * (preloader); any other component renders with its schema defaults.
   *
   * @param array<string, mixed> $component
   *   A registry component with a `component`.
   * @param string|null $variant
   *   The variant slug, or NULL.
   * @param \Drupal\Core\Cache\CacheableMetadata $cache
   *   Collects cache metadata.
   *
   * @return array<string, mixed>|null
   *   A render array or NULL for a variant this component has no prop for.
   */
  public function componentSample(array $component, ?string $variant, CacheableMetadata $cache): ?array;

  /**
   * A layout component: the real layout with a sample paragraph per region.
   *
   * @param array<string, mixed> $component
   *   A registry component with a `layout`.
   * @param \Drupal\Core\Cache\CacheableMetadata $cache
   *   Collects cache metadata.
   *
   * @return array<string, mixed>|null
   *   The layout's render array, or NULL when it cannot be built.
   */
  public function layoutSample(array $component, CacheableMetadata $cache): ?array;

  /**
   * The element pager, over a pretend list of 50 items.
   *
   * @param string|null $variant
   *   The variant slug, or NULL.
   * @param \Drupal\Core\Cache\CacheableMetadata $cache
   *   Collects cache metadata.
   *
   * @return array<string, mixed>|null
   *   A render array, or NULL for the full variant (the base sample is the
   *   full pager) and for the mini variant when this site has no mini_pager
   *   element.
   */
  public function pagerSample(?string $variant, CacheableMetadata $cache): ?array;

}
