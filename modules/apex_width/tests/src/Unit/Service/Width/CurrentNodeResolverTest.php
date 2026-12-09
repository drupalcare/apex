<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_width\Unit\Service\Width;

use Drupal\apex_width\Service\Width\CurrentNodeResolver;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\node\NodeInterface;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the one owner of "which node does this page show" for widths.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(CurrentNodeResolver::class)]
#[Group('apex_width')]
final class CurrentNodeResolverTest extends UnitTestCase {

  /**
   * An upcast node is returned as it is, without a load.
   */
  public function testUpcastNodeIsReturned(): void {
    $node = $this->createMock(NodeInterface::class);
    $storage = $this->createMock(EntityStorageInterface::class);
    $storage->expects($this->never())->method('load');

    $this->assertSame($node, $this->resolver($node, $storage)->getCurrentNode());
  }

  /**
   * A plain numeric ID is loaded, as a route without a converter carries.
   */
  public function testNumericIdIsLoaded(): void {
    $node = $this->createMock(NodeInterface::class);
    $storage = $this->createMock(EntityStorageInterface::class);
    $storage->method('load')->with('7')->willReturn($node);

    $this->assertSame($node, $this->resolver('7', $storage)->getCurrentNode());
  }

  /**
   * No parameter, a non-numeric one, or an ID that loads nothing is NULL.
   */
  public function testAnythingElseIsNull(): void {
    $storage = $this->createMock(EntityStorageInterface::class);
    $storage->method('load')->willReturn(NULL);

    $this->assertNull($this->resolver(NULL, $storage)->getCurrentNode());
    $this->assertNull($this->resolver('about', $storage)->getCurrentNode());
    $this->assertNull($this->resolver('99', $storage)->getCurrentNode());
  }

  /**
   * Builds the resolver over a route parameter.
   *
   * @param mixed $parameter
   *   What the route's `node` parameter holds.
   * @param \Drupal\Core\Entity\EntityStorageInterface $storage
   *   The node storage.
   *
   * @return \Drupal\apex_width\Service\Width\CurrentNodeResolver
   *   The service under test.
   */
  private function resolver(mixed $parameter, EntityStorageInterface $storage): CurrentNodeResolver {
    $routeMatch = $this->createMock(RouteMatchInterface::class);
    $routeMatch->method('getParameter')->with('node')->willReturn($parameter);
    $entityTypeManager = $this->createMock(EntityTypeManagerInterface::class);
    $entityTypeManager->method('getStorage')->with('node')->willReturn($storage);

    return new CurrentNodeResolver($routeMatch, $entityTypeManager);
  }

}
