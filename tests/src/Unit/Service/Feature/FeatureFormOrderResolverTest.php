<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit\Service\Feature;

use Drupal\apex\Service\Feature\ApexFeatureProviderInterface;
use Drupal\apex\Service\Feature\ApexFeatureRegistryInterface;
use Drupal\apex\Service\Feature\FeatureFormOrderResolver;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the topological ordering of feature providers for the settings form.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(FeatureFormOrderResolver::class)]
#[Group('apex')]
final class FeatureFormOrderResolverTest extends UnitTestCase {

  /**
   * Builds a mock feature provider.
   *
   * @param string $module
   *   The module machine name.
   * @param int $weight
   *   The form weight.
   * @param list<string> $dependencies
   *   The module names this provider depends on.
   *
   * @return \Drupal\apex\Service\Feature\ApexFeatureProviderInterface
   *   The mock provider.
   */
  private function provider(
    string $module,
    int $weight,
    array $dependencies = [],
  ): ApexFeatureProviderInterface {
    $provider = $this->createMock(ApexFeatureProviderInterface::class);
    $provider->method('getModuleName')->willReturn($module);
    $provider->method('getFormWeight')->willReturn($weight);
    $provider->method('getDependencies')->willReturn($dependencies);
    return $provider;
  }

  /**
   * Builds a resolver over the given providers (keyed by module name).
   *
   * @param array<string, ApexFeatureProviderInterface> $providers
   *   The providers.
   *
   * @return \Drupal\apex\Service\Feature\FeatureFormOrderResolver
   *   The resolver under test.
   */
  private function resolver(array $providers): FeatureFormOrderResolver {
    $registry = $this->createMock(ApexFeatureRegistryInterface::class);
    $registry->method('getAll')->willReturn($providers);
    return new FeatureFormOrderResolver($registry);
  }

  /**
   * Maps a resolved provider list to module names.
   *
   * @param list<ApexFeatureProviderInterface> $sorted
   *   The resolved providers.
   *
   * @return list<string>
   *   The module names in order.
   */
  private function names(array $sorted): array {
    return array_map(
      static fn(ApexFeatureProviderInterface $p): string => $p->getModuleName(),
      $sorted,
    );
  }

  /**
   * An empty registry resolves to an empty order.
   */
  public function testEmptyRegistry(): void {
    $this->assertSame([], $this->resolver([])->resolveFormOrder());
  }

  /**
   * With no dependencies, providers order ascending by form weight.
   */
  public function testOrdersByWeightWhenNoDependencies(): void {
    $providers = [
      'a' => $this->provider('a', 30),
      'b' => $this->provider('b', 10),
      'c' => $this->provider('c', 20),
    ];

    $this->assertSame(
      ['b', 'c', 'a'],
      $this->names($this->resolver($providers)->resolveFormOrder()),
    );
  }

  /**
   * A dependency is placed before its dependent, even with a heavier weight.
   */
  public function testDependencyComesBeforeDependent(): void {
    $providers = [
      'a' => $this->provider('a', 100),
      'b' => $this->provider('b', 0, ['a']),
    ];

    $this->assertSame(
      ['a', 'b'],
      $this->names($this->resolver($providers)->resolveFormOrder()),
    );
  }

  /**
   * Dependencies win over weight; weight breaks ties within a level.
   */
  public function testDependencyAndWeightCombined(): void {
    $providers = [
      'a' => $this->provider('a', 10),
      'b' => $this->provider('b', 20, ['a']),
      'c' => $this->provider('c', 5),
    ];

    $this->assertSame(
      ['c', 'a', 'b'],
      $this->names($this->resolver($providers)->resolveFormOrder()),
    );
  }

  /**
   * A dependency on a module absent from the registry is ignored.
   */
  public function testUnknownDependencyIgnored(): void {
    $providers = [
      'a' => $this->provider('a', 10, ['nonexistent']),
    ];

    $this->assertSame(
      ['a'],
      $this->names($this->resolver($providers)->resolveFormOrder()),
    );
  }

  /**
   * A circular dependency throws rather than silently dropping providers.
   */
  public function testCircularDependencyThrows(): void {
    $providers = [
      'a' => $this->provider('a', 0, ['b']),
      'b' => $this->provider('b', 0, ['a']),
    ];

    $this->expectException(\RuntimeException::class);
    $this->resolver($providers)->resolveFormOrder();
  }

}
