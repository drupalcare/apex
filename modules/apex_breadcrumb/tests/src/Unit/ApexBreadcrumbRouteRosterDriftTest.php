<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_breadcrumb\Unit;

use Drupal\apex_breadcrumb\ApexBreadcrumbDefaults;
use Drupal\apex_breadcrumb\Breadcrumb\ApexBreadcrumbBuilder;
use Drupal\Core\Cache\Context\CacheContextsManager;
use Drupal\Core\Controller\TitleResolverInterface;
use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\node\NodeInterface;
use Drupal\Core\Theme\ActiveTheme;
use Drupal\Core\Theme\ThemeManagerInterface;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Every route the builder claims is a route the builder fully handles.
 *
 * `ApexBreadcrumbDefaults::ENTITY_ROUTES` maps each route to its route
 * parameter name, so `applies()` and `addEntityCacheTags()` read the same map.
 * The title dispatch calls a different method per entity type and cannot fold
 * in, so this test pins it.
 *
 * The cache-tag half is the dangerous one: a route that reaches `applies()`
 * but lacks tags yields a breadcrumb with none of the entity's cache tags, so
 * a renamed node keeps serving a stale title and nothing errors.
 *
 * The test is driven by the owner map: adding a route to `ENTITY_ROUTES`
 * without teaching the builder fails here.
 *
 * @group apex_breadcrumb
 */
#[CoversClass(ApexBreadcrumbBuilder::class)]
#[Group('apex_breadcrumb')]
final class ApexBreadcrumbRouteRosterDriftTest extends UnitTestCase {

  /**
   * {@inheritdoc}
   *
   * `build()` reaches `\Drupal::service('cache_contexts_manager')` (via
   * `addCacheContexts()`) and `$this->t()`, neither injected, so the `build()`
   * cases need a container.
   */
  protected function setUp(): void {
    parent::setUp();

    $cacheContexts = $this->createMock(CacheContextsManager::class);
    $cacheContexts->method('assertValidTokens')->willReturn(TRUE);

    $container = new ContainerBuilder();
    $container->set('cache_contexts_manager', $cacheContexts);
    $container->set('string_translation', $this->getStringTranslationStub());
    \Drupal::setContainer($container);
  }

  /**
   * Every owned route is claimed by applies() when the feature is on.
   *
   * A roster route that `applies()` refuses is one the module claims to
   * handle and silently does not.
   */
  public function testEveryOwnedRouteIsClaimed(): void {
    $this->assertNotEmpty(
      ApexBreadcrumbDefaults::ENTITY_ROUTES,
      'The owner declares at least one route. An empty roster would make the '
      . 'loop below pass by asserting nothing.',
    );

    foreach (ApexBreadcrumbDefaults::ENTITY_ROUTES as $route => $parameter) {
      if (!is_string($route)) {
        continue;
      }
      $this->assertTrue(
        $this->builder(TRUE)->applies($this->routeMatch($route)),
        "'" . $route . "' is in ApexBreadcrumbDefaults::ENTITY_ROUTES but "
        . 'applies() refuses it, so the module claims a route it does not '
        . 'actually build a breadcrumb for.',
      );
    }
  }

  /**
   * Every owned route names a parameter, so its cache tags can be found.
   *
   * `addEntityCacheTags()` reads the map's value to fetch the entity; an empty
   * name means no entity, no cache tags, and a silently stale breadcrumb.
   */
  public function testEveryOwnedRouteNamesItsParameter(): void {
    foreach (ApexBreadcrumbDefaults::ENTITY_ROUTES as $route => $parameter) {
      if (!is_string($route)) {
        continue;
      }
      $this->assertIsString(
        $parameter,
        "'" . $route . "' has no route-parameter name.",
      );
      $this->assertNotSame(
        '',
        $parameter,
        "'" . $route . "' names an empty route parameter, so "
        . 'addEntityCacheTags() can never resolve its entity and the '
        . 'breadcrumb ships with no cache tags at all.',
      );
    }
  }

  /**
   * The control: a route outside the roster is refused.
   *
   * Else an `applies()` that returned TRUE for everything would pass above.
   */
  public function testARouteOutsideTheRosterIsRefused(): void {
    $this->assertArrayNotHasKey(
      'entity.block.canonical',
      ApexBreadcrumbDefaults::ENTITY_ROUTES,
      'The control route is genuinely outside the roster.',
    );

    $routeMatch = $this->createMock(RouteMatchInterface::class);
    $routeMatch->method('getRouteName')->willReturn('entity.block.canonical');
    $routeMatch->method('getRouteObject')->willReturn(NULL);

    $this->assertFalse(
      $this->builder(TRUE)->applies($routeMatch),
      'applies() claimed a route the owner does not list.',
    );
  }

  /**
   * The second control: the toggle outranks the roster.
   *
   * A roster member must not be claimed while the feature is off.
   */
  public function testNoOwnedRouteIsClaimedWhileTheFeatureIsOff(): void {
    foreach (array_keys(ApexBreadcrumbDefaults::ENTITY_ROUTES) as $route) {
      if (!is_string($route)) {
        continue;
      }
      $this->assertFalse(
        $this->builder(FALSE)->applies($this->routeMatch($route)),
        "'" . $route . "' is claimed even with breadcrumb__current_page_on "
        . 'off. The roster must never outrank the toggle.',
      );
    }
  }

  /**
   * Build() puts the entity's cache tags on the breadcrumb it returns.
   *
   * The tag can only come from the code under test: a live
   * `X-Drupal-Cache-Tags` header would carry `node:N` anyway, from core's
   * `EntityViewBuilder` (`EntityViewBuilder.php:188`). The control below
   * shows the absence.
   */
  public function testTheEntityCacheTagsReachTheBreadcrumb(): void {
    $route = 'entity.node.canonical';
    $parameter = ApexBreadcrumbDefaults::ENTITY_ROUTES[$route] ?? NULL;
    $this->assertIsString($parameter, 'The node route is in the roster.');

    $breadcrumb = $this->builder(TRUE)->build(
      $this->routeMatchWithEntity($route, $parameter),
    );

    $this->assertContains(
      'node:7',
      $breadcrumb->getCacheTags(),
      "build() returned a breadcrumb with no node:7 tag. It was built FROM "
      . 'that node, so editing the node leaves the stale title serving until '
      . 'something unrelated invalidates the page.',
    );
  }

  /**
   * The control: no entity under that name means no entity tag.
   *
   * Else a builder that tagged everything unconditionally would pass above.
   */
  public function testNoEntityTagIsAddedWhenTheParameterResolvesToNothing(): void {
    $breadcrumb = $this->builder(TRUE)->build(
      $this->routeMatchWithEntity('entity.node.canonical', 'not_the_parameter'),
    );

    $this->assertNotContains(
      'node:7',
      $breadcrumb->getCacheTags(),
      'A node tag appeared even though no node was reachable under the '
      . 'parameter name, so the tag is not coming from the entity.',
    );
    $this->assertContains(
      'config:apex_theme.settings',
      $breadcrumb->getCacheTags(),
      'The unconditional config tag is still there, proving the control '
      . 'differs on the entity tag alone and not because build() failed.',
    );
  }

  /**
   * Returns a route match whose entity is reachable under one parameter name.
   *
   * @param string $route
   *   The route name to report.
   * @param string $reachableAs
   *   The single parameter name that resolves to the entity.
   *
   * @return \Drupal\Core\Routing\RouteMatchInterface
   *   The mocked route match.
   */
  private function routeMatchWithEntity(
    string $route,
    string $reachableAs,
  ): RouteMatchInterface {
    $entity = $this->createMock(NodeInterface::class);
    $entity->method('getCacheTags')->willReturn(['node:7']);

    $routeMatch = $this->createMock(RouteMatchInterface::class);
    $routeMatch->method('getRouteName')->willReturn($route);
    $routeMatch->method('getRouteObject')->willReturn(NULL);
    $routeMatch->method('getParameter')->willReturnCallback(
      static fn(string $name): mixed
        => $name === $reachableAs ? $entity : NULL,
    );

    return $routeMatch;
  }

  /**
   * Returns a route match reporting one route name.
   *
   * @param string $route
   *   The route name to report.
   *
   * @return \Drupal\Core\Routing\RouteMatchInterface
   *   The mocked route match.
   */
  private function routeMatch(string $route): RouteMatchInterface {
    $routeMatch = $this->createMock(RouteMatchInterface::class);
    $routeMatch->method('getRouteName')->willReturn($route);
    $routeMatch->method('getRouteObject')->willReturn(NULL);

    return $routeMatch;
  }

  /**
   * Returns the builder with the feature toggle in a known state.
   *
   * @param bool $enabled
   *   The `breadcrumb__current_page_on` theme-setting value.
   *
   * @return \Drupal\apex_breadcrumb\Breadcrumb\ApexBreadcrumbBuilder
   *   The service under test.
   */
  private function builder(bool $enabled): ApexBreadcrumbBuilder {
    $activeTheme = $this->createMock(ActiveTheme::class);
    $activeTheme->method('getName')->willReturn('apex_theme');
    $themeManager = $this->createMock(ThemeManagerInterface::class);
    $themeManager->method('getActiveTheme')->willReturn($activeTheme);

    $settings = $this->createMock(ThemeSettingsProvider::class);
    $settings->method('getSetting')->willReturnCallback(
      static fn(string $key, ?string $theme = NULL): mixed
        => $key === 'breadcrumb__current_page_on' ? $enabled : NULL,
    );

    return new ApexBreadcrumbBuilder(
      $themeManager,
      $this->createMock(TitleResolverInterface::class),
      $this->createMock(RequestStack::class),
      $settings,
      $this->createMock(LoggerInterface::class),
    );
  }

}
