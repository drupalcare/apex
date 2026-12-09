<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_share\Unit\Service\Share;

use Drupal\apex_share\Service\Share\ShareContextResolver;
use Drupal\Core\Controller\TitleResolverInterface;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\Url;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\HttpFoundation\ParameterBag;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Route;

/**
 * Tests the share-context resolver's route/entity decision logic.
 *
 * Pins the exact (url, title, cacheTags) triple derived from a content
 * entity route and the NULL short-circuits for the routes where sharing
 * makes no sense (no route, admin, non-HTML format).
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(ShareContextResolver::class)]
#[Group('apex_share')]
final class ShareContextResolverTest extends UnitTestCase {

  /**
   * A missing route object resolves to NULL.
   */
  public function testNullRouteReturnsNull(): void {
    $routeMatch = $this->createMock(RouteMatchInterface::class);
    $routeMatch->method('getRouteObject')->willReturn(NULL);

    $resolver = new ShareContextResolver(
      $routeMatch,
      new RequestStack(),
      $this->createMock(TitleResolverInterface::class),
    );

    $this->assertNull($resolver->resolveFromCurrentRoute());
  }

  /**
   * An admin route resolves to NULL.
   */
  public function testAdminRouteReturnsNull(): void {
    $route = new Route('/admin/thing', [], [], ['_admin_route' => TRUE]);
    $routeMatch = $this->createMock(RouteMatchInterface::class);
    $routeMatch->method('getRouteObject')->willReturn($route);

    $resolver = new ShareContextResolver(
      $routeMatch,
      new RequestStack(),
      $this->createMock(TitleResolverInterface::class),
    );

    $this->assertNull($resolver->resolveFromCurrentRoute());
  }

  /**
   * A non-HTML (_format: json) route resolves to NULL.
   */
  public function testNonHtmlFormatReturnsNull(): void {
    $route = new Route('/api/thing', [], ['_format' => 'json']);
    $routeMatch = $this->createMock(RouteMatchInterface::class);
    $routeMatch->method('getRouteObject')->willReturn($route);

    $resolver = new ShareContextResolver(
      $routeMatch,
      new RequestStack(),
      $this->createMock(TitleResolverInterface::class),
    );

    $this->assertNull($resolver->resolveFromCurrentRoute());
  }

  /**
   * A content-entity route yields the entity's URL, label, and cache tags.
   */
  public function testEntityRouteResolvesUrlTitleAndCacheTags(): void {
    $url = $this->createMock(Url::class);
    $url->method('toString')->willReturn('https://example.com/node/42');

    $entity = $this->createMock(ContentEntityInterface::class);
    $entity->method('toUrl')->with('canonical', ['absolute' => TRUE])
      ->willReturn($url);
    $entity->method('label')->willReturn('My Node');
    $entity->method('getCacheTags')->willReturn(['node:42']);

    $route = new Route('/node/{node}');
    $routeMatch = $this->createMock(RouteMatchInterface::class);
    $routeMatch->method('getRouteObject')->willReturn($route);
    $routeMatch->method('getParameters')
      ->willReturn(new ParameterBag(['node' => $entity]));

    $requestStack = new RequestStack();
    $requestStack->push(new Request());

    $resolver = new ShareContextResolver(
      $routeMatch,
      $requestStack,
      $this->createMock(TitleResolverInterface::class),
    );

    $this->assertSame(
      [
        'url' => 'https://example.com/node/42',
        'title' => 'My Node',
        'cacheTags' => ['node:42'],
      ],
      $resolver->resolveFromCurrentRoute(),
    );
  }

}
