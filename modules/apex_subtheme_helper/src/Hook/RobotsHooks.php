<?php

declare(strict_types=1);

// cspell:ignore robotstxt

namespace Drupal\apex_subtheme_helper\Hook;

use Drupal\Core\Cache\Cache;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\Url;
use Drupal\apex_subtheme_helper\SubthemeDetectionInterface;

/**
 * Crawler hints for a site built from an APEX sub-theme recipe.
 *
 * - robots.txt names the default simple_sitemap with the host serving the
 *   request (a stored value cannot know the host);
 * - the login form and the human sitemap page get "noindex, follow".
 *
 * Every hook acts only while a sub-theme this module serves is in use
 * (SubthemeDetectionInterface::isServedSubthemeInUse()), and stands
 * aside when a module that prints the same output is enabled, so no line or
 * tag is printed twice. No dependency on robotstxt, simple_sitemap or metatag
 * is declared: without the module the hook is never invoked.
 */
final class RobotsHooks {

  /**
   * Modules that print their own robots.txt Sitemap line.
   *
   * Hatchout_site and its former name fw_site (Hatchout-built sites),
   * apex_author (demo sites) and fwc_docs (docs sites) each implement
   * hook_robotstxt() with the same line.
   *
   * @var list<string>
   */
  public const SITEMAP_LINE_MODULES = ['hatchout_site', 'fw_site', 'apex_author', 'fwc_docs'];

  /**
   * Modules that set robots on routed screens on Hatchout-built sites.
   *
   * Hatchout_site, and fw_site on a site built before that module's rename.
   *
   * @var list<string>
   */
  public const ROUTE_ROBOTS_MODULES = ['hatchout_site', 'fw_site'];

  /**
   * The robots.txt setting that may already carry a Sitemap line.
   */
  public const ROBOTSTXT_CONFIG = 'robotstxt.settings';

  /**
   * The route of the default sitemap that simple_sitemap serves.
   */
  public const SITEMAP_ROUTE = 'simple_sitemap.sitemap_default';

  /**
   * The robots value for the screens below: out of the index, links followed.
   */
  public const NOINDEX = 'noindex, follow';

  /**
   * Routes that render no entity and must stay out of the index.
   *
   * User.login is the login form; sitemap.page is the sitemap module's human
   * sitemap (/sitemap-list on the APEX sites, measured 2026-12-02).
   *
   * @var list<string>
   */
  public const NOINDEX_ROUTES = ['user.login', 'sitemap.page'];

  /**
   * Constructs the hook class.
   *
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   Reads the stored robots.txt text.
   * @param \Drupal\Core\Routing\RouteMatchInterface $routeMatch
   *   Names the screen being rendered.
   * @param \Drupal\Core\Extension\ModuleHandlerInterface $moduleHandler
   *   Answers which related modules are enabled.
   * @param \Drupal\apex_subtheme_helper\SubthemeDetectionInterface $subthemeDetection
   *   Answers whether a sub-theme this module serves is in use.
   */
  public function __construct(
    private readonly ConfigFactoryInterface $configFactory,
    private readonly RouteMatchInterface $routeMatch,
    private readonly ModuleHandlerInterface $moduleHandler,
    private readonly SubthemeDetectionInterface $subthemeDetection,
  ) {}

  /**
   * Implements hook_robotstxt().
   *
   * The caller (RobotsTxtController::content()) trims the lines and drops
   * empty ones, so no blank separator is returned. Nothing is returned without
   * simple_sitemap (a Sitemap line that 404s is worse than none), when the
   * stored text already has a Sitemap line, or when another module prints one.
   * The response carries the "robotstxt" cache tag and is cached per URL, and
   * the URL includes the host, so the absolute URL needs no extra metadata.
   *
   * @return list<string>
   *   The lines to append.
   */
  #[Hook('robotstxt')]
  public function robotsTxt(): array {
    if (!$this->subthemeDetection->isServedSubthemeInUse() || !$this->moduleHandler->moduleExists('simple_sitemap')) {
      return [];
    }
    foreach (self::SITEMAP_LINE_MODULES as $module) {
      if ($this->moduleHandler->moduleExists($module)) {
        return [];
      }
    }
    $text = $this->configFactory->get(self::ROBOTSTXT_CONFIG)->get('content');
    if (is_string($text) && preg_match('/^[ \t]*sitemap[ \t]*:/im', $text) === 1) {
      return [];
    }
    $url = Url::fromRoute(self::SITEMAP_ROUTE, [], ['absolute' => TRUE])
      ->toString(TRUE)
      ->getGeneratedUrl();
    return [
      '# The sitemap, named so a crawler does not have to guess at it.',
      'Sitemap: ' . $url,
    ];
  }

  /**
   * Implements hook_metatags_alter().
   *
   * Metatag prints the robots tag, so the page carries one tag, never two.
   * A robots value metatag already holds for the route is kept.
   *
   * @param array<string, mixed>|null $metatags
   *   The tags about to be rendered, altered in place.
   * @param array<string, mixed> $context
   *   Metatag's context.
   */
  #[Hook('metatags_alter')]
  public function metatagsAlter(?array &$metatags, array &$context): void {
    if ($metatags === NULL || !$this->routeRobotsApplies()) {
      return;
    }
    if (in_array($this->routeMatch->getRouteName(), self::NOINDEX_ROUTES, TRUE) && empty($metatags['robots'])) {
      $metatags['robots'] = self::NOINDEX;
    }
  }

  /**
   * Implements hook_page_attachments().
   *
   * Hook_metatags_alter() cannot attach cache metadata, so the page records
   * here that its robots tag varies by route.
   *
   * @param array<string, mixed> $attachments
   *   The page attachments.
   */
  #[Hook('page_attachments')]
  public function pageAttachments(array &$attachments): void {
    if (!$this->routeRobotsApplies()) {
      return;
    }
    $attachments['#cache']['contexts'] = Cache::mergeContexts($attachments['#cache']['contexts'] ?? [], ['route']);
  }

  /**
   * Whether the noindex rule is this module's to apply on this request.
   */
  private function routeRobotsApplies(): bool {
    if (!$this->subthemeDetection->isServedSubthemeInUse()) {
      return FALSE;
    }
    foreach (self::ROUTE_ROBOTS_MODULES as $module) {
      if ($this->moduleHandler->moduleExists($module)) {
        return FALSE;
      }
    }
    return TRUE;
  }

}
