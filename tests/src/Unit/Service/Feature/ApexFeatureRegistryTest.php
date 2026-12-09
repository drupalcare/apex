<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit\Service\Feature;

use Drupal\apex\Service\Feature\ApexFeatureProviderInterface;
use Drupal\apex\Service\Feature\ApexFeatureRegistry;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the feature registry that backs sub-module discovery.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(ApexFeatureRegistry::class)]
#[Group('apex')]
final class ApexFeatureRegistryTest extends UnitTestCase {

  /**
   * Builds a mock feature provider.
   *
   * @param string $module
   *   The module machine name.
   * @param list<string> $settingsKeys
   *   The settings keys the provider owns.
   *
   * @return \Drupal\apex\Service\Feature\ApexFeatureProviderInterface
   *   The mock provider.
   */
  private function provider(
    string $module,
    array $settingsKeys = [],
  ): ApexFeatureProviderInterface {
    $provider = $this->createMock(ApexFeatureProviderInterface::class);
    $provider->method('getModuleName')->willReturn($module);
    $provider->method('getSettingsKeys')->willReturn($settingsKeys);
    return $provider;
  }

  /**
   * GetAll() returns providers keyed by module machine name, in order.
   */
  public function testGetAllKeyedByModule(): void {
    $registry = new ApexFeatureRegistry([
      $this->provider('apex_menu'),
      $this->provider('apex_layout'),
    ]);

    $this->assertSame(
      ['apex_menu', 'apex_layout'],
      array_keys($registry->getAll()),
    );
  }

  /**
   * GetEnabledFeatures() is equivalent to getAll().
   */
  public function testGetEnabledFeaturesMatchesGetAll(): void {
    $registry = new ApexFeatureRegistry([$this->provider('apex_menu')]);

    $this->assertSame(
      $registry->getAll(),
      $registry->getEnabledFeatures(),
    );
  }

  /**
   * Has() reflects registered vs unregistered modules.
   */
  public function testHas(): void {
    $registry = new ApexFeatureRegistry([$this->provider('apex_menu')]);

    $this->assertTrue($registry->has('apex_menu'));
    $this->assertFalse($registry->has('apex_font'));
  }

  /**
   * An empty registry reports nothing.
   */
  public function testEmptyRegistry(): void {
    $registry = new ApexFeatureRegistry([]);

    $this->assertSame([], $registry->getAll());
    $this->assertFalse($registry->has('apex_menu'));
    $this->assertSame([], $registry->getSettingsOwnership());
  }

  /**
   * GetSettingsOwnership() maps every settings key to its owning module.
   */
  public function testGetSettingsOwnership(): void {
    $registry = new ApexFeatureRegistry([
      $this->provider('apex_menu', ['menu__a', 'menu__b']),
      $this->provider('apex_layout', ['layout__x']),
    ]);

    $this->assertSame(
      [
        'menu__a' => 'apex_menu',
        'menu__b' => 'apex_menu',
        'layout__x' => 'apex_layout',
      ],
      $registry->getSettingsOwnership(),
    );
  }

  /**
   * The tagged iterator is consumed once and cached.
   *
   * A generator can only be traversed once; if the registry re-iterated it
   * the second call would be empty, so stable results prove caching.
   */
  public function testProvidersIteratedOnceAndCached(): void {
    $generator = (function () {
      yield $this->provider('apex_menu');
    })();

    $registry = new ApexFeatureRegistry($generator);

    $this->assertTrue($registry->has('apex_menu'));
    $this->assertTrue($registry->has('apex_menu'));
    $this->assertSame(['apex_menu'], array_keys($registry->getAll()));
  }

}
