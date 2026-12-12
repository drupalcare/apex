<?php

declare(strict_types=1);

namespace Drupal\apex_subtheme_helper\Subtheme;

use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Menu\MenuLinkTreeInterface;
use Drupal\Core\Menu\MenuTreeParameters;
use Drupal\Core\Url;
use Drupal\apex_theme\Hook\ApexThemeHooks;

/**
 * Code moved from apex_healthcare.theme.
 *
 * Owner rule 2026-11-03: no APEX theme carries a .theme file.
 */
final class ApexHealthcare implements SubthemeInterface {

  /**
   * The theme this class serves; equals its service id suffix.
   */
  public const THEME = 'apex_healthcare';

  public function __construct(
    private readonly MenuLinkTreeInterface $menuTree,
  ) {}

  /**
   * {@inheritdoc}
   *
   * Supplies the data the front page's service finder needs; passes variables
   * only and attaches no libraries. Front page only, so interior requests do
   * not resolve the main menu.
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

    $variables['apex_healthcare_search_action'] = $this->searchAction($metadata);
    $variables['apex_healthcare_quick_links'] = $this->quickLinks($metadata);

    // The base theme's one implementation (apex_theme is installed: this
    // code only runs on an APEX theme).
    ApexThemeHooks::applyCacheability($variables, $metadata);
  }

  /**
   * Resolves the site search URL for the task-finder form action.
   *
   * Engine-agnostic: core Search is moving to contrib (policy #3476883), so a
   * theme may not assume `search.search_page_repository`, and APEX builds its
   * search on Search API, whose page is an ordinary View. Core's `search.view`
   * route is a bare redirect that forwards no query parameters; a Search API
   * view at `/search` receives its own exposed filters.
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
   * Builds the service finder's quick links from the main menu.
   *
   * Top-level, enabled, access-filtered links in menu order.
   *
   * Rendered under a neutral "Quick links" heading, not the component's
   * default "Popular specialties": listing main-menu items as specialties
   * would state a clinical fact the site never asserted. The label is chosen
   * in partials/_service-finder.html.twig.
   *
   * @param \Drupal\Core\Cache\CacheableMetadata $metadata
   *   Collects the cacheability of the menu and the generated URLs.
   *
   * @return list<array{label: string, url: string}>
   *   Quick links, capped at eight.
   */
  private function quickLinks(CacheableMetadata $metadata): array {
    // The component slices to 8 too; capping here bounds the URL generations.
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

    $links = [];

    foreach ($tree as $element) {
      if (count($links) >= $limit) {
        break;
      }

      if (!$element->access?->isAllowed()) {
        continue;
      }

      $generated = $element->link->getUrlObject()->toString(TRUE);
      $metadata->addCacheableDependency($generated);

      $links[] = [
        'label' => (string) $element->link->getTitle(),
        'url' => $generated->getGeneratedUrl(),
      ];
    }

    return $links;
  }

}
