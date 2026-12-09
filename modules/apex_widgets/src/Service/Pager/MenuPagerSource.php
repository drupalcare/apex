<?php

declare(strict_types=1);

namespace Drupal\apex_widgets\Service\Pager;

use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Menu\MenuActiveTrailInterface;
use Drupal\Core\Menu\MenuLinkInterface;
use Drupal\Core\Menu\MenuLinkTreeInterface;
use Drupal\Core\Menu\MenuTreeParameters;

/**
 * Previous/next through a menu, built on core's menu tree (rule 26).
 *
 * Reuse check (rule 30), 2026-10-07 (WIDGET-CATALOGUE.md W04): core Book,
 * which had previous/next navigation, is gone from 11.4; there are 0 pagers
 * in paragraphs_bundles, the VVJ formats or apex. The menu tree service
 * already knows order, enabled state and access, so this only flattens it.
 *
 * Only links the visitor may access are stepped through: core's checkAccess
 * manipulator replaces the others with inaccessible placeholders, which
 * are skipped, and their access cacheability is kept.
 *
 * @package Drupal\apex_widgets\Service\Pager
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class MenuPagerSource implements MenuPagerSourceInterface {

  /**
   * Constructs the source.
   *
   * @param \Drupal\Core\Menu\MenuLinkTreeInterface $linkTree
   *   Loads and transforms menu trees.
   * @param \Drupal\Core\Menu\MenuActiveTrailInterface $activeTrail
   *   Finds the current page's link.
   */
  public function __construct(
    private readonly MenuLinkTreeInterface $linkTree,
    private readonly MenuActiveTrailInterface $activeTrail,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function neighbours(string $menu, string $scope, CacheableMetadata $cacheMetadata): array {
    $none = ['previous' => NULL, 'next' => NULL];
    $cacheMetadata->addCacheContexts(['route.menu_active_trails:' . $menu]);
    $cacheMetadata->addCacheTags(['config:system.menu.' . $menu]);

    $active = $this->activeTrail->getActiveLink($menu);
    if (!$active instanceof MenuLinkInterface) {
      return $none;
    }

    $parameters = (new MenuTreeParameters())->onlyEnabledLinks();
    if ($scope !== 'tree') {
      $parent = $active->getParent();
      if ($parent !== '') {
        $parameters->setRoot($parent)->excludeRoot();
      }
      $parameters->setMaxDepth(1);
    }
    $tree = $this->linkTree->transform($this->linkTree->load($menu, $parameters), [
      ['callable' => 'menu.default_tree_manipulators:checkAccess'],
      ['callable' => 'menu.default_tree_manipulators:generateIndexAndSort'],
    ]);

    $order = [];
    $this->flatten($tree, $order, $cacheMetadata);
    $position = array_search($active->getPluginId(), array_keys($order), TRUE);
    if ($position === FALSE) {
      return $none;
    }
    $links = array_values($order);
    return [
      'previous' => $position > 0 ? $this->link($links[$position - 1], $cacheMetadata) : NULL,
      'next' => isset($links[$position + 1]) ? $this->link($links[$position + 1], $cacheMetadata) : NULL,
    ];
  }

  /**
   * Accessible links in reading order: each link, then its children.
   *
   * @param array<string, \Drupal\Core\Menu\MenuLinkTreeElement> $tree
   *   A sorted tree.
   * @param array<string, \Drupal\Core\Menu\MenuLinkInterface> $order
   *   Collects the links, keyed by plugin id.
   * @param \Drupal\Core\Cache\CacheableMetadata $cacheMetadata
   *   Collects each link's access cacheability.
   */
  private function flatten(array $tree, array &$order, CacheableMetadata $cacheMetadata): void {
    foreach ($tree as $element) {
      if ($element->access !== NULL) {
        $cacheMetadata->addCacheableDependency($element->access);
      }
      if ($element->access === NULL || !$element->access->isAllowed()) {
        continue;
      }
      $order[$element->link->getPluginId()] = $element->link;
      $this->flatten($element->subtree, $order, $cacheMetadata);
    }
  }

  /**
   * One pager link.
   *
   * @param \Drupal\Core\Menu\MenuLinkInterface $link
   *   The menu link.
   * @param \Drupal\Core\Cache\CacheableMetadata $cacheMetadata
   *   Collects the generated URL's cacheability.
   *
   * @return array{url: string, title: string}
   *   The URL string and the link title.
   */
  private function link(MenuLinkInterface $link, CacheableMetadata $cacheMetadata): array {
    $generated = $link->getUrlObject()->toString(TRUE);
    $cacheMetadata->addCacheableDependency($generated);
    return ['url' => $generated->getGeneratedUrl(), 'title' => (string) $link->getTitle()];
  }

}
