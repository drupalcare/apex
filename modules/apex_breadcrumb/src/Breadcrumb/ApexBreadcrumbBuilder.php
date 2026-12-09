<?php

declare(strict_types=1);

namespace Drupal\apex_breadcrumb\Breadcrumb;

use Drupal\apex_breadcrumb\ApexBreadcrumbDefaults;
use Drupal\Component\Render\MarkupInterface;
use Drupal\Component\Utility\Html;
use Drupal\Core\Breadcrumb\Breadcrumb;
use Drupal\Core\Breadcrumb\BreadcrumbBuilderInterface;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Controller\TitleResolverInterface;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Core\Link;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Theme\ThemeManagerInterface;
use Drupal\Core\Url;
use Drupal\Core\Utility\Error;
use Drupal\node\NodeInterface;
use Drupal\taxonomy\TermInterface;
use Drupal\user\UserInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Provides a breadcrumb builder that adds current page titles.
 *
 * This service builds a Home + current-page trail for nodes, users,
 * webforms and views pages. With `breadcrumb__parents_on`, the parent pages
 * come from core's path-based builder, so the trail follows the URL alias and
 * core's access checks. Taxonomy term pages are listed in
 * ApexBreadcrumbDefaults::ENTITY_ROUTES but never reach this builder: core's
 * TermBreadcrumbBuilder applies first at a higher priority. The term name is
 * appended to core's trail instead, by
 * ApexBreadcrumbHooks::systemBreadcrumbAlter(), under the same setting.
 * Settings are read from the active theme's configuration.
 *
 * @package Drupal\apex_breadcrumb\Breadcrumb
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ApexBreadcrumbBuilder implements BreadcrumbBuilderInterface {

  use StringTranslationTrait;

  /**
   * Constructs an ApexBreadcrumbBuilder instance.
   *
   * @param \Drupal\Core\Theme\ThemeManagerInterface $themeManager
   *   The theme manager service.
   * @param \Drupal\Core\Controller\TitleResolverInterface $titleResolver
   *   The title resolver service.
   * @param \Symfony\Component\HttpFoundation\RequestStack $requestStack
   *   The request stack.
   * @param \Drupal\Core\Extension\ThemeSettingsProvider $themeSettingsProvider
   *   The theme settings provider.
   * @param \Psr\Log\LoggerInterface $logger
   *   The apex_breadcrumb logger channel.
   * @param \Drupal\Core\Breadcrumb\BreadcrumbBuilderInterface|null $parentTrailBuilder
   *   Core's path-based builder. Optional so a compiled container from before
   *   this argument keeps working until its next cache rebuild.
   */
  public function __construct(
    private readonly ThemeManagerInterface $themeManager,
    private readonly TitleResolverInterface $titleResolver,
    private readonly RequestStack $requestStack,
    private readonly ThemeSettingsProvider $themeSettingsProvider,
    private readonly LoggerInterface $logger,
    private readonly ?BreadcrumbBuilderInterface $parentTrailBuilder = NULL,
  ) {}

  /**
   * {@inheritdoc}
   *
   * The decision varies by route and by the theme's
   * `breadcrumb__current_page_on` setting. Both are declared on the passed-in
   * cacheable metadata (not only in ::build()) because BreadcrumbManager
   * merges it into whichever builder wins, including core's fallback;
   * otherwise flipping the setting leaves a stale fallback breadcrumb and
   * VariationCache warns "Trying to overwrite a cache redirect".
   *
   * The context is `route`, not `route.name`: `route.name` is a child of
   * `route`, so it would be optimized away on an applying page but survive on
   * a declining one (same as core's TermBreadcrumbBuilder).
   *
   * The `= NULL` is required: core's interface in 11.4 declares the second
   * parameter only inside a comment, so an implementation may add it only
   * with a default. `?CacheableMetadata` satisfies D12's two-parameter form
   * by contravariance. It may lose the default only once the floor is
   * D12-only. See https://www.drupal.org/node/3459277.
   *
   * @param \Drupal\Core\Routing\RouteMatchInterface $route_match
   *   The current route match.
   * @param \Drupal\Core\Cache\CacheableMetadata|null $cacheable_metadata
   *   Cacheability collected across every builder's decision. NULL only
   *   from callers still on the pre-11.3 signature.
   *
   * @return bool
   *   TRUE when APEX should append the current page title.
   */
  public function applies(RouteMatchInterface $route_match, ?CacheableMetadata $cacheable_metadata = NULL): bool {
    $activeThemeName = $this->themeManager->getActiveTheme()->getName();
    // @todo Remove the null safe operator in Drupal 12.0.0, see
    //   https://www.drupal.org/project/drupal/issues/3459277.
    $cacheable_metadata?->addCacheContexts(['route', 'theme']);
    $cacheable_metadata?->addCacheTags(
      ['config:' . $activeThemeName . '.settings'],
    );

    // Only apply if current page title is enabled in theme settings.
    if (!$this->getThemeSetting('breadcrumb__current_page_on')) {
      return FALSE;
    }

    $routeName = $route_match->getRouteName();

    // Supported entity canonical routes (ApexBreadcrumbDefaults::ENTITY_ROUTES,
    // shared with the cache-tag lookup below).
    if (isset(ApexBreadcrumbDefaults::ENTITY_ROUTES[$routeName])) {
      return TRUE;
    }

    // Apply to views pages.
    $route = $route_match->getRouteObject();
    if ($route && $route->getDefault('view_id')) {
      return TRUE;
    }

    return FALSE;
  }

  /**
   * {@inheritdoc}
   */
  public function build(RouteMatchInterface $route_match): Breadcrumb {
    $breadcrumb = new Breadcrumb();

    // Add cache contexts and config cache tag for theme setting changes.
    $breadcrumb->addCacheContexts(['url.path', 'route', 'theme']);
    $activeThemeName = $this->themeManager->getActiveTheme()->getName();
    $breadcrumb->addCacheTags(['config:' . $activeThemeName . '.settings']);

    // Add entity-specific cache tags.
    $this->addEntityCacheTags($breadcrumb, $route_match);

    // Start with the parent pages, or with Home alone. Core returns no links
    // on the front page, so that page keeps the plain Home start too.
    $links = $this->parentLinks($breadcrumb, $route_match)
      ?: [Link::createFromRoute($this->t('Home'), '<front>')];
    foreach ($links as $link) {
      $breadcrumb->addLink($link);
    }

    // Get current page title.
    $title = $this->getCurrentPageTitle($route_match);

    if ($title) {
      // Add the title as the last breadcrumb item (no link).
      $breadcrumb->addLink(Link::createFromRoute($title, '<none>'));
    }

    return $breadcrumb;
  }

  /**
   * Gets the trail above the current page, Home first.
   *
   * @param \Drupal\Core\Breadcrumb\Breadcrumb $breadcrumb
   *   The breadcrumb, which takes on the trail's cacheability.
   * @param \Drupal\Core\Routing\RouteMatchInterface $routeMatch
   *   The current route match.
   *
   * @return \Drupal\Core\Link[]
   *   The links, or an empty array when the page has no parents to show.
   */
  private function parentLinks(Breadcrumb $breadcrumb, RouteMatchInterface $routeMatch): array {
    if ($this->parentTrailBuilder === NULL
      || !$this->getThemeSetting('breadcrumb__parents_on')
      || $this->isOnSystemPath($routeMatch)) {
      return [];
    }
    $trail = $this->parentTrailBuilder->build($routeMatch);
    // Core's access results carry each parent's cache tags and contexts.
    $breadcrumb->addCacheableDependency($trail);
    return $trail->getLinks();
  }

  /**
   * Checks whether an entity page is being viewed on its system path.
   *
   * A URL like /node/5 has no hierarchy: its parent segment is whatever
   * listing happens to live at /node, not a parent of this page.
   *
   * @param \Drupal\Core\Routing\RouteMatchInterface $routeMatch
   *   The current route match.
   *
   * @return bool
   *   TRUE on an entity route reached without a path alias.
   */
  private function isOnSystemPath(RouteMatchInterface $routeMatch): bool {
    $request = $this->requestStack->getCurrentRequest();
    if ($request === NULL || !isset(ApexBreadcrumbDefaults::ENTITY_ROUTES[$routeMatch->getRouteName()])) {
      return FALSE;
    }
    // Compared by ending: a language prefix may sit in front of the path.
    return str_ends_with($request->getPathInfo(), '/' . Url::fromRouteMatch($routeMatch)->getInternalPath());
  }

  /**
   * Adds entity-specific cache tags to the breadcrumb.
   *
   * @param \Drupal\Core\Breadcrumb\Breadcrumb $breadcrumb
   *   The breadcrumb object.
   * @param \Drupal\Core\Routing\RouteMatchInterface $routeMatch
   *   The current route match.
   */
  private function addEntityCacheTags(Breadcrumb $breadcrumb, RouteMatchInterface $routeMatch): void {
    $routeName = $routeMatch->getRouteName();

    // Same map that decided this route applies.
    $parameter = ApexBreadcrumbDefaults::ENTITY_ROUTES[$routeName] ?? NULL;
    $entity = $parameter === NULL
      ? NULL
      : $routeMatch->getParameter($parameter);

    if ($entity && method_exists($entity, 'getCacheTags')) {
      $breadcrumb->addCacheTags($entity->getCacheTags());
    }
  }

  /**
   * Gets a theme setting value.
   *
   * @param string $settingName
   *   The setting name.
   *
   * @return mixed
   *   The setting value, or NULL if not set.
   */
  private function getThemeSetting(string $settingName): mixed {
    $theme = $this->themeManager->getActiveTheme()->getName();
    return $this->themeSettingsProvider->getSetting($settingName, $theme);
  }

  /**
   * Gets the current page title based on route.
   *
   * @param \Drupal\Core\Routing\RouteMatchInterface $routeMatch
   *   The current route match.
   *
   * @return string|null
   *   The page title, or NULL if not applicable.
   */
  private function getCurrentPageTitle(RouteMatchInterface $routeMatch): ?string {
    $routeName = $routeMatch->getRouteName();

    return match ($routeName) {
      'entity.node.canonical' => $this->getNodeTitle($routeMatch),
      'entity.taxonomy_term.canonical' => $this->getTaxonomyTitle($routeMatch),
      'entity.user.canonical' => $this->getUserTitle($routeMatch),
      'entity.webform.canonical' => $this->getWebformTitle($routeMatch),
      default => $this->getViewsTitle($routeMatch) ?? $this->getResolvedTitle($routeMatch),
    };
  }

  /**
   * Gets the title for a node page.
   *
   * @param \Drupal\Core\Routing\RouteMatchInterface $routeMatch
   *   The current route match.
   *
   * @return string|null
   *   The node title, or NULL if not available.
   */
  private function getNodeTitle(RouteMatchInterface $routeMatch): ?string {
    $node = $routeMatch->getParameter('node');
    if ($node instanceof NodeInterface) {
      return $this->sanitizeLabel($node->label());
    }
    return NULL;
  }

  /**
   * Gets the title for a taxonomy term page.
   *
   * @param \Drupal\Core\Routing\RouteMatchInterface $routeMatch
   *   The current route match.
   *
   * @return string|null
   *   The term title, or NULL if not available.
   */
  private function getTaxonomyTitle(RouteMatchInterface $routeMatch): ?string {
    $term = $routeMatch->getParameter('taxonomy_term');
    if ($term instanceof TermInterface) {
      return $this->sanitizeLabel($term->label());
    }
    return NULL;
  }

  /**
   * Gets the title for a user page.
   *
   * @param \Drupal\Core\Routing\RouteMatchInterface $routeMatch
   *   The current route match.
   *
   * @return string|null
   *   The user display name, or NULL if not available.
   */
  private function getUserTitle(RouteMatchInterface $routeMatch): ?string {
    $user = $routeMatch->getParameter('user');
    if ($user instanceof UserInterface) {
      return $this->sanitizeLabel($user->getDisplayName());
    }
    return NULL;
  }

  /**
   * Gets the title for a webform page.
   *
   * @param \Drupal\Core\Routing\RouteMatchInterface $routeMatch
   *   The current route match.
   *
   * @return string|null
   *   The webform title, or NULL if not available.
   */
  private function getWebformTitle(RouteMatchInterface $routeMatch): ?string {
    $webform = $routeMatch->getParameter('webform');
    if ($webform && method_exists($webform, 'label')) {
      return $this->sanitizeLabel($webform->label());
    }
    return NULL;
  }

  /**
   * Gets the title for a views page.
   *
   * @param \Drupal\Core\Routing\RouteMatchInterface $routeMatch
   *   The current route match.
   *
   * @return string|null
   *   The views page title, or NULL if not a views page.
   */
  private function getViewsTitle(RouteMatchInterface $routeMatch): ?string {
    $route = $routeMatch->getRouteObject();
    if (!$route || !$route->getDefault('view_id')) {
      return NULL;
    }

    return $this->getResolvedTitle($routeMatch);
  }

  /**
   * Gets the title using the title resolver.
   *
   * @param \Drupal\Core\Routing\RouteMatchInterface $routeMatch
   *   The current route match.
   *
   * @return string|null
   *   The resolved title, or NULL if not available.
   */
  private function getResolvedTitle(RouteMatchInterface $routeMatch): ?string {
    $request = $this->requestStack->getCurrentRequest();
    $route = $routeMatch->getRouteObject();

    if (!$request || !$route) {
      return NULL;
    }

    try {
      $title = $this->titleResolver->getTitle($request, $route);

      if ($title instanceof MarkupInterface) {
        return Html::decodeEntities((string) $title);
      }

      if (is_string($title) && $title !== '') {
        return Html::decodeEntities($title);
      }
    }
    catch (\Exception $e) {
      // The trail renders without the crumb; a throwing title callback is
      // the route owner's defect, so log it.
      Error::logException($this->logger, $e);
    }

    return NULL;
  }

  /**
   * Sanitizes a label for use in breadcrumb.
   *
   * @param mixed $label
   *   The label to sanitize.
   *
   * @return string|null
   *   The sanitized label, or NULL if invalid.
   */
  private function sanitizeLabel(mixed $label): ?string {
    if ($label instanceof MarkupInterface) {
      $label = (string) $label;
    }

    if (is_array($label)) {
      $label = reset($label);
    }

    if (is_string($label) && $label !== '') {
      return Html::decodeEntities($label);
    }

    return NULL;
  }

}
