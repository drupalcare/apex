<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_theme_settings\Unit\Service\Settings;

use Drupal\apex\Service\Feature\ApexFeatureRegistryInterface;
use Drupal\apex_theme_settings\Service\Settings\AccordionTitleBuilderInterface;
use Drupal\apex_theme_settings\Service\Settings\ModuleInfoMessageBuilderInterface;
use Drupal\apex_theme_settings\Service\Settings\RegionFormStructureBuilderInterface;
use Drupal\apex_theme_settings\Service\Settings\ThemeSettingsBuilder;
use Drupal\apex_theme_settings\Service\Settings\ThemeSettingsHelperInterface;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * The order of the top-level settings accordions is stable and region-aware.
 *
 * Backlog TS-2. getCoordinatorSectionKeysInOrder() is derived from one plan:
 * coordinator sections first, then the theme's regions top to bottom (only
 * those present), then custom sub-theme regions, then the feature accordions.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(ThemeSettingsBuilder::class)]
#[Group('apex_theme_settings')]
final class ThemeSettingsBuilderSectionOrderTest extends UnitTestCase {

  /**
   * A theme with no regions still gets the coordinator and feature sections.
   */
  public function testEmptyThemeGetsCoordinatorAndFeatureSectionsOnly(): void {
    $this->assertSame(
      ['blueprint', 'global', 'apex_page', 'comments', 'back_to_top', 'preloader', 'performance'],
      $this->builder([])->getCoordinatorSectionKeysInOrder('apex_theme'),
    );
  }

  /**
   * Present regions follow the plan order, not the helper order.
   *
   * They slot between the coordinator and feature groups.
   */
  public function testRegionsFollowThePlanNotTheHelperOrder(): void {
    $keys = $this->builder([
      'singles' => ['copyright' => [], 'hero' => [], 'header' => []],
      'containers' => ['footer_container' => [], 'main_container' => []],
    ])->getCoordinatorSectionKeysInOrder('apex_theme');

    $this->assertSame([
      'blueprint', 'global', 'apex_page',
      'header', 'hero', 'main_container', 'footer_container', 'copyright',
      'comments', 'back_to_top', 'preloader', 'performance',
    ], $keys);
  }

  /**
   * Custom regions sit after the known regions and before the features.
   */
  public function testCustomRegionsSitBetweenRegionsAndFeatures(): void {
    $keys = $this->builder([
      'singles' => ['my_sidebar' => [], 'copyright' => []],
      'containers' => [],
    ])->getCoordinatorSectionKeysInOrder('apex_theme');

    $this->assertSame([
      'blueprint', 'global', 'apex_page',
      'copyright', 'my_sidebar',
      'comments', 'back_to_top', 'preloader', 'performance',
    ], $keys);
  }

  /**
   * The same fixture gives the same order on every call, with one region read.
   */
  public function testOrderIsStableAndRegionDataIsMemoized(): void {
    $helper = $this->createMock(ThemeSettingsHelperInterface::class);
    $helper->expects($this->once())->method('getOrganizedRegions')
      ->willReturn(['singles' => ['hero' => []], 'containers' => []]);
    $builder = $this->builderWithHelper($helper);

    $first = $builder->getCoordinatorSectionKeysInOrder('apex_theme');
    $second = $builder->getCoordinatorSectionKeysInOrder('apex_theme');

    $this->assertSame($first, $second);
    $this->assertContains('hero', $first);
  }

  /**
   * Builds a builder over a fixed region fixture.
   *
   * @param array<mixed, mixed> $regionData
   *   Organized region data.
   */
  private function builder(array $regionData): ThemeSettingsBuilder {
    $helper = $this->createStub(ThemeSettingsHelperInterface::class);
    $helper->method('getOrganizedRegions')->willReturn($regionData);

    return $this->builderWithHelper($helper);
  }

  /**
   * Builds a builder around the given helper.
   */
  private function builderWithHelper(ThemeSettingsHelperInterface $helper): ThemeSettingsBuilder {
    return new ThemeSettingsBuilder(
      $helper,
      $this->createStub(ModuleInfoMessageBuilderInterface::class),
      $this->createStub(AccordionTitleBuilderInterface::class),
      $this->createStub(ApexFeatureRegistryInterface::class),
      $this->createStub(RegionFormStructureBuilderInterface::class),
      $this->createStub(ThemeSettingsProvider::class),
    );
  }

}
