<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit\Service;

use Drupal\apex\Service\RegionsProvider;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\ImmutableConfig;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the region metadata provider and its install-YAML fallback.
 *
 * The provider is the canonical source for region metadata; it falls back
 * to the install YAML when active config is empty or stale (pre-update
 * config lacking css_selector). These tests pin that fallback contract.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(RegionsProvider::class)]
#[Group('apex')]
final class RegionsProviderTest extends UnitTestCase {

  /**
   * Builds a provider whose apex.regions config returns the given regions.
   *
   * @param mixed $regionsConfig
   *   The value config('apex.regions').get('regions') should return.
   *
   * @return \Drupal\apex\Service\RegionsProvider
   *   The provider under test.
   */
  private function providerWithRegions(mixed $regionsConfig): RegionsProvider {
    $config = $this->createMock(ImmutableConfig::class);
    $config->method('get')->willReturnCallback(
      static fn(string $key): mixed => $key === 'regions'
        ? $regionsConfig
        : NULL,
    );

    $factory = $this->createMock(ConfigFactoryInterface::class);
    $factory->method('get')->willReturn($config);

    return new RegionsProvider($factory);
  }

  /**
   * Fresh active config (with css_selector) is used as-is, no fallback.
   */
  public function testFreshActiveConfigIsUsed(): void {
    $fresh = [
      'content' => [
        'type' => 'individual',
        'group' => 'main',
        'css_selector' => '.custom-content',
      ],
    ];

    $regions = $this->providerWithRegions($fresh)->getRegions();

    $this->assertSame('.custom-content', $regions['content']['css_selector']);
    $this->assertArrayNotHasKey('apex_page', $regions);
  }

  /**
   * Stale active config (no css_selector) falls back to the install YAML.
   */
  public function testStaleActiveConfigFallsBackToYaml(): void {
    $stale = ['content' => ['type' => 'individual']];

    $regions = $this->providerWithRegions($stale)->getRegions();

    // The canonical YAML data is loaded instead.
    $this->assertArrayHasKey('apex_page', $regions);
    $this->assertSame(
      '.apex-main__slot--content',
      $regions['content']['css_selector'],
    );
  }

  /**
   * Empty and NULL active config both fall back to the install YAML.
   *
   * @param mixed $config
   *   The empty-ish config value.
   */
  #[DataProvider('provideEmptyConfig')]
  public function testEmptyActiveConfigFallsBackToYaml(mixed $config): void {
    $regions = $this->providerWithRegions($config)->getRegions();

    $this->assertArrayHasKey('apex_page', $regions);
    $this->assertArrayHasKey('content', $regions);
    $this->assertNotEmpty($regions);
  }

  /**
   * Data provider for empty active config.
   *
   * @return array<string, array{mixed}>
   *   Test cases.
   */
  public static function provideEmptyConfig(): array {
    return [
      'empty array' => [[]],
      'null' => [NULL],
    ];
  }

  /**
   * GetRegionsByGroup() returns a group's member regions from the metadata.
   */
  public function testGetRegionsByGroup(): void {
    $provider = $this->providerWithRegions([]);

    $this->assertSame(
      ['top_first', 'top_second', 'top_third'],
      $provider->getRegionsByGroup('top'),
    );
  }

  /**
   * GetRegionGroup() resolves a region's parent group, or NULL.
   */
  public function testGetRegionGroup(): void {
    $provider = $this->providerWithRegions([]);

    $this->assertSame('top', $provider->getRegionGroup('top_first'));
    $this->assertSame('main', $provider->getRegionGroup('content'));
    $this->assertNull($provider->getRegionGroup('apex_page'));
  }

  /**
   * GetAllRegions() returns the region machine names.
   */
  public function testGetAllRegions(): void {
    $all = $this->providerWithRegions([])->getAllRegions();

    $this->assertContains('content', $all);
    $this->assertContains('top_first', $all);
    $this->assertContains('footer_first', $all);
  }

  /**
   * GetGroupRegions() returns the container wrappers (type: wrapper).
   *
   * Regression guard: the filter must match apex.regions.yml's
   * `type: wrapper`, not `type === 'group'`, or this returns an empty list.
   */
  public function testGetGroupRegions(): void {
    $groups = $this->providerWithRegions([])->getGroupRegions();

    // The container wrappers declared in apex.regions.yml.
    $this->assertContains('apex_page', $groups);
    $this->assertContains('top_container', $groups);
    $this->assertContains('main_container', $groups);
    $this->assertContains('bottom_container', $groups);
    $this->assertContains('footer_container', $groups);
    // Individual (standalone) regions are not group regions.
    $this->assertNotContains('content', $groups);
    $this->assertNotContains('header', $groups);
  }

  /**
   * IsGroupRegion() is TRUE for wrappers and FALSE for individual regions.
   */
  public function testIsGroupRegion(): void {
    $provider = $this->providerWithRegions([]);

    $this->assertTrue($provider->isGroupRegion('top_container'));
    $this->assertTrue($provider->isGroupRegion('apex_page'));
    $this->assertFalse($provider->isGroupRegion('content'));
    $this->assertFalse($provider->isGroupRegion('header'));
  }

  /**
   * Wrapper classes rebuild buildRegionSelectors() for EVERY configured region.
   *
   * Drift pin: the role/group -> inner-class rule has one owner, so the
   * classes and the selectors must never disagree.
   */
  public function testWrapperClassesRebuildSelectorsForEveryRegion(): void {
    $provider = $this->providerWithRegions([]);
    $companions = ['.apex-skip-link'];

    $regions = $provider->getAllRegions();
    $this->assertNotEmpty($regions);
    foreach ($regions as $region) {
      $classes = $provider->getRegionWrapperClasses($region);
      $base = '.' . implode('.', $classes['region']);
      $rebuilt = [$base];
      if ($classes['inner'] !== NULL) {
        $rebuilt[] = $base . ' > .' . $classes['inner'];
      }
      else {
        $rebuilt = array_merge($rebuilt, $companions);
      }
      $this->assertSame($provider->buildRegionSelectors($region), $rebuilt, $region);
    }
  }

  /**
   * Inner class is slot for grouped slots, container for wrappers, NULL root.
   */
  public function testWrapperClassesInnerByShape(): void {
    $provider = $this->providerWithRegions([]);

    $this->assertSame(['region' => ['apex-page'], 'inner' => NULL], $provider->getRegionWrapperClasses('apex_page'));
    $this->assertSame('apex-container__inner', $provider->getRegionWrapperClasses('top_container')['inner']);
    $this->assertSame('apex-region-slot__inner', $provider->getRegionWrapperClasses('content')['inner']);
  }

  /**
   * A selector that is not a plain class chain is refused, never guessed.
   */
  public function testWrapperClassesRejectsNonClassSelector(): void {
    $provider = $this->providerWithRegions([
      'odd' => ['type' => 'individual', 'css_selector' => '.a > .b'],
    ]);

    $this->expectException(\InvalidArgumentException::class);
    $this->expectExceptionMessage('odd');
    $provider->getRegionWrapperClasses('odd');
  }

  /**
   * A compound selector is split into its class names.
   */
  public function testWrapperClassesSplitsCompoundSelector(): void {
    $provider = $this->providerWithRegions([
      'dual' => ['type' => 'individual', 'css_selector' => '.a.b'],
    ]);

    $this->assertSame(['a', 'b'], $provider->getRegionWrapperClasses('dual')['region']);
  }

}
