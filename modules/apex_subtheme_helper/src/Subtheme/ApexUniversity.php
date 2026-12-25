<?php

declare(strict_types=1);

namespace Drupal\apex_subtheme_helper\Subtheme;

use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Menu\MenuLinkTreeInterface;
use Drupal\Core\Menu\MenuTreeParameters;
use Drupal\Core\Render\BubbleableMetadata;
use Drupal\Core\Url;
use Drupal\apex_theme\Hook\ApexThemeHooks;

/**
 * Code moved from apex_university.theme.
 *
 * Owner rule 2026-11-03: no APEX theme carries a .theme file.
 */
final class ApexUniversity implements SubthemeInterface {

  /**
   * The theme this class serves; equals its service id suffix.
   */
  public const THEME = 'apex_university';

  public function __construct(
    private readonly MenuLinkTreeInterface $menuTree,
  ) {}

  /**
   * {@inheritdoc}
   *
   * Supplies the two pieces of data the utility rail needs; it passes
   * variables only and attaches no libraries. It runs on every page, not the
   * front page only, because the rail is chrome, not a homepage band (see
   * partials/_composition.html.twig, decision 1). The cost is bounded and the
   * result is cached with the page.
   *
   * @param array<mixed> $variables
   *   The preprocess variables array. Typed wider than the interface because
   *   ApexThemeHooks::applyCacheability() declares `@param-out array<mixed>`.
   */
  public function preprocessPage(array &$variables): void {
    // Bubbleable, not only cacheable: a generated URL such as Log out carries
    // a CSRF token placeholder in its attachments, and dropping it leaves the
    // link without a valid token.
    $metadata = BubbleableMetadata::createFromRenderArray($variables);

    $variables['apex_university_search_action'] = $this->searchAction($metadata);
    $variables['apex_university_utility_links'] = $this->utilityLinks($metadata);

    // The base theme's one implementation (apex_theme is installed: this
    // code only runs on an APEX theme). It applies #cache only, so the
    // attachments are set here; ThemeManager bubbles both from preprocess.
    ApexThemeHooks::applyCacheability($variables, $metadata);
    $variables['#attached'] = $metadata->getAttachments();
  }

  /**
   * Resolves the site search URL for the task-finder form action.
   *
   * Engine-agnostic: it does not touch core Search, which is moving to a
   * contributed project (policy #3476883); APEX builds its search
   * presentation on Search API, whose page is an ordinary View. Core's
   * `search.view` route is a bare redirect that forwards no query parameters,
   * but a Search API view mounted at `/search` receives its own exposed
   * filters.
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
   * Builds the utility rail's links from the account menu.
   *
   * Top-level, enabled, access-filtered links in menu order.
   *
   * The account menu is the source deliberately: the audience segmentation
   * the catalog describes (Current students / Faculty / Alumni) has no source
   * in a stock site, and the main menu is already the primary navigation. The
   * site owner adds those links to the account menu and the rail renders
   * them.
   *
   * @param \Drupal\Core\Cache\CacheableMetadata $metadata
   *   Collects the cacheability of the menu and the generated URLs.
   *
   * @return list<array{label: string, url: string}>
   *   Utility links, capped at six.
   */
  private function utilityLinks(CacheableMetadata $metadata): array {
    // A masthead rail is one line: six fits before it wraps, and the cap
    // bounds URL generation on a large account menu.
    $limit = 6;

    // The account menu is the canonical "links for the person using this
    // site". Named once so the cache tag below cannot disagree.
    $menu_name = 'account';

    $parameters = new MenuTreeParameters();
    $parameters->setMaxDepth(1)->onlyEnabledLinks();

    $tree = $this->menuTree->load($menu_name, $parameters);
    $tree = $this->menuTree->transform($tree, [
      ['callable' => 'menu.default_tree_manipulators:checkAccess'],
      ['callable' => 'menu.default_tree_manipulators:generateIndexAndSort'],
    ]);

    // checkAccess filters per user, and the account menu's own links differ
    // for authenticated and anonymous visitors.
    $metadata->addCacheContexts(['user.permissions']);
    $metadata->addCacheTags(['config:system.menu.' . $menu_name]);

    $links = [];

    foreach ($tree as $element) {
      if (count($links) >= $limit) {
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

      $links[] = [
        'label' => (string) $element->link->getTitle(),
        'url' => $generated->getGeneratedUrl(),
      ];
    }

    return $links;
  }

}
