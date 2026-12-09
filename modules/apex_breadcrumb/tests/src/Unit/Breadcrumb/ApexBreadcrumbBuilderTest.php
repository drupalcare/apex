<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_breadcrumb\Unit\Breadcrumb;

use Drupal\apex_breadcrumb\Breadcrumb\ApexBreadcrumbBuilder;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Cache\Context\CacheContextsManager;
use Drupal\Core\Controller\TitleResolverInterface;
use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\Theme\ActiveTheme;
use Drupal\Core\Theme\ThemeManagerInterface;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Route;

/**
 * Tests the breadcrumb builder's applies() decision logic.
 *
 * Applies() is the gate that decides whether APEX appends the current page
 * title. It depends on the theme setting plus the route: supported entity
 * canonical routes and views pages qualify, everything else does not.
 * (build() itself constructs core Link/Url value objects that need the
 * routing container, so it is out of unit-test scope.)
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(ApexBreadcrumbBuilder::class)]
#[Group('apex_breadcrumb')]
final class ApexBreadcrumbBuilderTest extends UnitTestCase {

  /**
   * {@inheritdoc}
   *
   * CacheableMetadata::addCacheContexts() validates its tokens through
   * \Drupal::service('cache_contexts_manager'), so applies() cannot collect
   * cacheability without a container even in a unit test.
   */
  protected function setUp(): void {
    parent::setUp();

    $cacheContextsManager = $this->createMock(CacheContextsManager::class);
    $cacheContextsManager->method('assertValidTokens')->willReturn(TRUE);

    $container = new ContainerBuilder();
    $container->set('cache_contexts_manager', $cacheContextsManager);
    \Drupal::setContainer($container);
  }

  /**
   * When the setting is off, applies() is FALSE even on a node route.
   */
  public function testDisabledSettingNeverApplies(): void {
    $builder = $this->builder(enabled: FALSE);
    $route = $this->routeMatch('entity.node.canonical');

    $this->assertFalse($builder->applies($route));
  }

  /**
   * A supported entity canonical route applies when enabled.
   */
  public function testNodeCanonicalApplies(): void {
    $builder = $this->builder(enabled: TRUE);
    $route = $this->routeMatch('entity.node.canonical');

    $this->assertTrue($builder->applies($route));
  }

  /**
   * The user canonical route also applies.
   */
  public function testUserCanonicalApplies(): void {
    $builder = $this->builder(enabled: TRUE);
    $route = $this->routeMatch('entity.user.canonical');

    $this->assertTrue($builder->applies($route));
  }

  /**
   * A non-entity, non-views route does not apply.
   */
  public function testUnsupportedRouteDoesNotApply(): void {
    $builder = $this->builder(enabled: TRUE);
    // Route object with no view_id default.
    $routeObject = $this->createMock(Route::class);
    $routeObject->method('getDefault')->with('view_id')->willReturn(NULL);
    $route = $this->routeMatch('some.random.route', $routeObject);

    $this->assertFalse($builder->applies($route));
  }

  /**
   * A views page (route defines view_id) applies.
   */
  public function testViewsPageApplies(): void {
    $builder = $this->builder(enabled: TRUE);
    $routeObject = $this->createMock(Route::class);
    $routeObject->method('getDefault')->with('view_id')->willReturn('frontpage');
    $route = $this->routeMatch('view.frontpage.page_1', $routeObject);

    $this->assertTrue($builder->applies($route));
  }

  /**
   * The decision declares its own cacheability, on both outcomes.
   *
   * `BreadcrumbManager` merges what every builder collects here into
   * whichever breadcrumb wins, so declaring it only in ::build() would leave
   * the declining case (core's fallback trail) with no dependency on the
   * setting. Both outcomes are asserted.
   */
  #[DataProvider('appliesOutcomes')]
  public function testTheDecisionDeclaresItsOwnCacheability(bool $enabled): void {
    $metadata = new CacheableMetadata();

    $this->builder(enabled: $enabled)
      ->applies($this->routeMatch('entity.node.canonical'), $metadata);

    $this->assertSame(['route', 'theme'], $metadata->getCacheContexts());
    $this->assertSame(
      ['config:apex_theme.settings'],
      $metadata->getCacheTags(),
    );
  }

  /**
   * The two outcomes of applies().
   *
   * @return list<array{bool}>
   *   The breadcrumb__current_page_on value to run under.
   */
  public static function appliesOutcomes(): array {
    return [[TRUE], [FALSE]];
  }

  /**
   * The cacheable metadata argument stays optional.
   *
   * Core 11.3 passes it, but the interface still declares the parameter only
   * in a comment until Drupal 12, so a caller on the old signature must not
   * fatal.
   */
  public function testTheMetadataArgumentIsOptional(): void {
    $this->assertTrue(
      $this->builder(enabled: TRUE)
        ->applies($this->routeMatch('entity.node.canonical')),
    );
  }

  /**
   * Builds a route match returning the given route name and optional route.
   *
   * @param string $routeName
   *   The route machine name.
   * @param \Symfony\Component\Routing\Route|null $routeObject
   *   The route object returned by getRouteObject(), if any.
   *
   * @return \Drupal\Core\Routing\RouteMatchInterface
   *   The mocked route match.
   */
  private function routeMatch(string $routeName, ?Route $routeObject = NULL): RouteMatchInterface {
    $routeMatch = $this->createMock(RouteMatchInterface::class);
    $routeMatch->method('getRouteName')->willReturn($routeName);
    $routeMatch->method('getRouteObject')->willReturn($routeObject);
    return $routeMatch;
  }

  /**
   * Builds the breadcrumb builder with the current-page setting toggled.
   *
   * @param bool $enabled
   *   The breadcrumb__current_page_on theme-setting value.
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
