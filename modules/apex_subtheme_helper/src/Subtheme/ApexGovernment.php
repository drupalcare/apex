<?php

declare(strict_types=1);

namespace Drupal\apex_subtheme_helper\Subtheme;

use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Menu\MenuLinkTreeInterface;
use Drupal\Core\Menu\MenuTreeParameters;
use Drupal\Core\Url;
use Drupal\apex_theme\Hook\ApexThemeHooks;

/**
 * Code moved from apex_government.theme.
 *
 * Owner rule 2026-11-03: no APEX theme carries a .theme file.
 */
final class ApexGovernment implements SubthemeInterface {

  /**
   * The theme this class serves; equals its service id suffix.
   */
  public const THEME = 'apex_government';

  public function __construct(
    private readonly MenuLinkTreeInterface $menuTree,
  ) {}

  /**
   * {@inheritdoc}
   *
   * Supplies the two pieces of data the front page's task-finder needs;
   * passes variables only. Front page only, so interior requests do not
   * resolve the main menu.
   *
   * @param array<mixed> $variables
   *   The preprocess variables array. Typed wider than the interface because
   *   ApexThemeHooks::applyCacheability() declares `@param-out array<mixed>`.
   */
  public function preprocessPage(array &$variables): void {
    if (empty($variables['is_front'])) {
      return;
    }

    $metadata = CacheableMetadata::createFromRenderArray($variables);

    $variables['apex_government_search_action'] = $this->searchAction($metadata);
    $variables['apex_government_popular_tasks'] = $this->popularTasks($metadata);

    // The base theme's one implementation (apex_theme is installed: this
    // code only runs on an APEX theme).
    ApexThemeHooks::applyCacheability($variables, $metadata);
  }

  /**
   * Resolves the site search URL for the task-finder form action.
   *
   * Engine-agnostic: it does not use core Search, which is moving to contrib.
   * APEX builds search on Search API, whose page is an ordinary View. Core's
   * `search.view` route redirects without forwarding query parameters, which
   * does not apply to a View mounted at `/search`.
   *
   * Resolved through the router, so a site with no search page gets NULL and
   * the finder omits its form instead of rendering one that 404s.
   *
   * @param \Drupal\Core\Cache\CacheableMetadata $metadata
   *   Collects the cacheability of the generated URL.
   *
   * @return string|null
   *   The search page URL, or NULL when the site has no search page.
   */
  private function searchAction(CacheableMetadata $metadata): ?string {
    try {
      $url = Url::fromUserInput('/search');
      if (!$url->isRouted()) {
        return NULL;
      }
      $generated = $url->toString(TRUE);
    }
    catch (\Throwable) {
      return NULL;
    }

    $metadata->addCacheableDependency($generated);

    return $generated->getGeneratedUrl();
  }

  /**
   * Builds the task-finder's popular-task links from the main menu.
   *
   * Top-level, enabled, access-filtered links in menu order. The main menu
   * stands in for the agency's tasks; a dedicated menu is the upgrade path.
   *
   * @param \Drupal\Core\Cache\CacheableMetadata $metadata
   *   Collects the cacheability of the menu and the generated URLs.
   *
   * @return list<array{label: string, url: string}>
   *   Task links, capped at eight.
   */
  private function popularTasks(CacheableMetadata $metadata): array {
    // The component slices to 8 as well; capping here bounds the work so a
    // 200-item main menu does not cost 200 URL generations per render.
    $limit = 8;

    $parameters = new MenuTreeParameters();
    $parameters->setMaxDepth(1)->onlyEnabledLinks();

    $tree = $this->menuTree->load('main', $parameters);
    $tree = $this->menuTree->transform($tree, [
      ['callable' => 'menu.default_tree_manipulators:checkAccess'],
      ['callable' => 'menu.default_tree_manipulators:generateIndexAndSort'],
    ]);

    // checkAccess filters per user; the result varies by permission.
    $metadata->addCacheContexts(['user.permissions']);
    $metadata->addCacheTags(['config:system.menu.main']);

    $tasks = [];

    foreach ($tree as $element) {
      if (count($tasks) >= $limit) {
        break;
      }

      // A denied link's access result still decides what this list shows,
      // so its cacheability is kept before the link is skipped.
      if ($element->access !== NULL) {
        $metadata->addCacheableDependency($element->access);
      }

      if (!$element->access?->isAllowed()) {
        continue;
      }

      $generated = $element->link->getUrlObject()->toString(TRUE);
      $metadata->addCacheableDependency($generated);

      $tasks[] = [
        'label' => (string) $element->link->getTitle(),
        'url' => $generated->getGeneratedUrl(),
      ];
    }

    return $tasks;
  }

}
