<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_width\Unit\Service\Width;

use Drupal\apex_width\Entity\NodeWidthInterface;
use Drupal\apex_width\Entity\TypeWidthInterface;
use Drupal\apex_width\Service\Width\WidthCalculator;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\node\NodeInterface;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the node > bundle > site width-resolution calculation.
 *
 * Covers the priority hierarchy in calculateWidth(), the site/bundle default
 * and gating logic, unit allowlisting, negative-value clamping, and the
 * value formatting helper. Schema-drift and dimension-sanitization are
 * covered by separate tests.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(WidthCalculator::class)]
#[Group('apex_width')]
final class WidthCalculatorTest extends UnitTestCase {

  /**
   * Every read answers for the theme it is given, gates included.
   *
   * Only apex_theme stores a width and enables per-type; asking for another
   * theme must not see either, so the global falls back to the default and
   * the per-type gate stays shut.
   */
  public function testReadsTheGivenTheme(): void {
    $entity = $this->createMock(TypeWidthInterface::class);
    $entity->method('getWidthValue')->willReturn(720.0);
    $entity->method('getWidthUnit')->willReturn('px');
    $calculator = $this->calculator([
      'width__global_value' => 1000.0,
      'width__global_unit' => 'px',
      'width__per_type_on' => TRUE,
    ], NULL, $entity);

    $this->assertSame(['value' => 1000.0, 'unit' => 'px'], $calculator->getSiteWidth('apex_theme'));
    $this->assertSame(['value' => 720.0, 'unit' => 'px'], $calculator->getBundleWidth('article', 'apex_theme'));
    $this->assertSame(['value' => 1400.0, 'unit' => 'px'], $calculator->getSiteWidth('apex_corporate'));
    $this->assertNull($calculator->getBundleWidth('article', 'apex_corporate'));
  }

  /**
   * GetSiteWidth returns the canonical defaults when nothing is stored.
   */
  public function testSiteWidthDefaults(): void {
    $calculator = $this->calculator([]);

    // ApexWidthDefaults::GLOBAL_VALUE = 1400.0, GLOBAL_UNIT = 'px'.
    $this->assertSame(
      ['value' => 1400.0, 'unit' => 'px'],
      $calculator->getSiteWidth('apex_theme'),
    );
  }

  /**
   * A disallowed unit is replaced by the default unit.
   */
  public function testSiteWidthInvalidUnitFallsBackToPx(): void {
    $calculator = $this->calculator([
      'width__global_value' => 800,
      'width__global_unit' => 'vw',
    ]);

    $this->assertSame(
      ['value' => 800.0, 'unit' => 'px'],
      $calculator->getSiteWidth('apex_theme'),
    );
  }

  /**
   * A negative width value is clamped to zero.
   */
  public function testSiteWidthNegativeValueIsClamped(): void {
    $calculator = $this->calculator([
      'width__global_value' => -5,
      'width__global_unit' => 'rem',
    ]);

    $this->assertSame(
      ['value' => 0.0, 'unit' => 'rem'],
      $calculator->getSiteWidth('apex_theme'),
    );
  }

  /**
   * GetBundleWidth returns NULL when per-type widths are disabled.
   */
  public function testBundleWidthDisabledReturnsNull(): void {
    $entity = $this->createMock(TypeWidthInterface::class);
    $entity->method('getWidthValue')->willReturn(720.0);
    $entity->method('getWidthUnit')->willReturn('px');

    // The disabled toggle short-circuits before the entity is even loaded.
    $calculator = $this->calculator([
      'width__per_type_on' => FALSE,
    ], NULL, $entity);

    $this->assertNull($calculator->getBundleWidth('article', 'apex_theme'));
  }

  /**
   * A configured bundle width resolves from the apex_type_width entity.
   */
  public function testBundleWidthResolvesFromEntity(): void {
    $entity = $this->createMock(TypeWidthInterface::class);
    $entity->method('getWidthValue')->willReturn(720.0);
    $entity->method('getWidthUnit')->willReturn('rem');

    $calculator = $this->calculator([
      'width__per_type_on' => TRUE,
    ], NULL, $entity);

    $this->assertSame(
      ['value' => 720.0, 'unit' => 'rem'],
      $calculator->getBundleWidth('article', 'apex_theme'),
    );
  }

  /**
   * With no entity for the bundle, the width inherits global (NULL).
   */
  public function testBundleWidthNoEntityInheritsGlobal(): void {
    $calculator = $this->calculator([
      'width__per_type_on' => TRUE,
    ]);

    $this->assertNull($calculator->getBundleWidth('article', 'apex_theme'));
  }

  /**
   * An entity value of 0 means "inherit global" (NULL).
   */
  public function testBundleWidthEntityZeroInheritsGlobal(): void {
    $entity = $this->createMock(TypeWidthInterface::class);
    $entity->method('getWidthValue')->willReturn(0.0);
    $entity->method('getWidthUnit')->willReturn('px');

    $calculator = $this->calculator([
      'width__per_type_on' => TRUE,
    ], NULL, $entity);

    $this->assertNull($calculator->getBundleWidth('article', 'apex_theme'));
  }

  /**
   * With no node, calculateWidth returns the site width tagged 'site'.
   */
  public function testCalculateWidthNoNodeUsesSite(): void {
    $calculator = $this->calculator([]);

    $this->assertSame(
      ['value' => 1400.0, 'unit' => 'px', 'source' => 'site'],
      $calculator->calculateWidth('apex_theme', NULL),
    );
  }

  /**
   * A bundle override beats site when per-node is off.
   */
  public function testCalculateWidthBundleOverridesSite(): void {
    $entity = $this->createMock(TypeWidthInterface::class);
    $entity->method('getWidthValue')->willReturn(720.0);
    $entity->method('getWidthUnit')->willReturn('px');

    $calculator = $this->calculator([
      'width__per_type_on' => TRUE,
      'width__per_node_on' => FALSE,
    ], NULL, $entity);

    $node = $this->createMock(NodeInterface::class);
    $node->method('bundle')->willReturn('article');
    $node->method('id')->willReturn(5);

    $this->assertSame(
      ['value' => 720.0, 'unit' => 'px', 'source' => 'bundle'],
      $calculator->calculateWidth('apex_theme', $node),
    );
  }

  /**
   * A per-node width beats both bundle and site.
   */
  public function testCalculateWidthNodeOverridesBundle(): void {
    $nodeWidth = $this->createMock(NodeWidthInterface::class);
    $nodeWidth->method('getWidthValue')->willReturn(640.0);
    $nodeWidth->method('getWidthUnit')->willReturn('px');
    $widthStorage = $this->createMock(EntityStorageInterface::class);
    $widthStorage->method('loadByProperties')
      ->with(['node_id' => 5])
      ->willReturn([$nodeWidth]);

    $bundleEntity = $this->createMock(TypeWidthInterface::class);
    $bundleEntity->method('getWidthValue')->willReturn(720.0);
    $bundleEntity->method('getWidthUnit')->willReturn('px');

    $calculator = $this->calculator([
      'width__per_type_on' => TRUE,
      'width__per_node_on' => TRUE,
    ], $widthStorage, $bundleEntity);

    $node = $this->createMock(NodeInterface::class);
    $node->method('bundle')->willReturn('article');
    $node->method('id')->willReturn(5);

    $this->assertSame(
      ['value' => 640.0, 'unit' => 'px', 'source' => 'node'],
      $calculator->calculateWidth('apex_theme', $node),
    );
  }

  /**
   * SaveBundleWidth creates a new entity when none exists for the bundle.
   */
  public function testSaveBundleWidthCreatesEntity(): void {
    $entity = $this->createMock(TypeWidthInterface::class);
    $entity->expects($this->once())->method('save');

    $typeStorage = $this->createMock(EntityStorageInterface::class);
    $typeStorage->method('load')->with('article')->willReturn(NULL);
    $typeStorage->expects($this->once())
      ->method('create')
      ->with(['id' => 'article', 'value' => 720.0, 'unit' => 'rem'])
      ->willReturn($entity);

    $this->calculator([], NULL, NULL, $typeStorage)
      ->saveBundleWidth('article', 720.0, 'rem');
  }

  /**
   * SaveBundleWidth updates the existing entity instead of creating one.
   */
  public function testSaveBundleWidthUpdatesExistingEntity(): void {
    $entity = $this->createMock(TypeWidthInterface::class);
    $entity->expects($this->once())->method('setWidthValue')->with(960.0);
    $entity->expects($this->once())->method('setWidthUnit')->with('px');
    $entity->expects($this->once())->method('save');

    $typeStorage = $this->createMock(EntityStorageInterface::class);
    $typeStorage->method('load')->with('article')->willReturn($entity);
    $typeStorage->expects($this->never())->method('create');

    $this->calculator([], NULL, NULL, $typeStorage)
      ->saveBundleWidth('article', 960.0, 'px');
  }

  /**
   * SaveBundleWidth normalizes an invalid unit to the default on create.
   */
  public function testSaveBundleWidthInvalidUnitFallsBack(): void {
    $entity = $this->createMock(TypeWidthInterface::class);

    $typeStorage = $this->createMock(EntityStorageInterface::class);
    $typeStorage->method('load')->willReturn(NULL);
    $typeStorage->expects($this->once())
      ->method('create')
      ->with(['id' => 'article', 'value' => 800.0, 'unit' => 'px'])
      ->willReturn($entity);

    // ApexWidthDefaults::GLOBAL_UNIT = 'px' is the fallback for a bad unit.
    $this->calculator([], NULL, NULL, $typeStorage)
      ->saveBundleWidth('article', 800.0, 'vw');
  }

  /**
   * DeleteBundleWidth deletes the entity when one exists.
   */
  public function testDeleteBundleWidthDeletesEntity(): void {
    $entity = $this->createMock(TypeWidthInterface::class);
    $entity->expects($this->once())->method('delete');

    $typeStorage = $this->createMock(EntityStorageInterface::class);
    $typeStorage->method('load')->with('article')->willReturn($entity);

    $this->calculator([], NULL, NULL, $typeStorage)
      ->deleteBundleWidth('article');
  }

  /**
   * DeleteBundleWidth is a no-op when no entity exists for the bundle.
   */
  public function testDeleteBundleWidthNoopWhenAbsent(): void {
    $typeStorage = $this->createMock(EntityStorageInterface::class);
    $typeStorage->method('load')->with('article')->willReturn(NULL);
    $typeStorage->expects($this->never())->method('delete');

    $this->calculator([], NULL, NULL, $typeStorage)
      ->deleteBundleWidth('article');
  }

  /**
   * Builds the calculator around a theme-settings map.
   *
   * @param array<string, mixed> $settings
   *   The `apex_theme.settings` key => value map.
   * @param \Drupal\Core\Entity\EntityStorageInterface|null $widthStorage
   *   Optional apex_node_width storage; defaults to an empty result.
   * @param \Drupal\apex_width\Entity\TypeWidthInterface|null $typeWidth
   *   Optional apex_type_width entity returned by storage->load(); defaults to
   *   NULL (no entity, so the bundle width inherits global). Ignored when
   *   $typeWidthStorage is supplied.
   * @param \Drupal\Core\Entity\EntityStorageInterface|null $typeWidthStorage
   *   Optional apex_type_width storage mock, for the write-side tests that
   *   assert on create/save/delete. When omitted a load-only storage returning
   *   $typeWidth is used.
   *
   * @return \Drupal\apex_width\Service\Width\WidthCalculator
   *   The service under test.
   */
  private function calculator(
    array $settings,
    ?EntityStorageInterface $widthStorage = NULL,
    ?TypeWidthInterface $typeWidth = NULL,
    ?EntityStorageInterface $typeWidthStorage = NULL,
  ): WidthCalculator {
    // Only apex_theme has settings, so a read of any other theme gets NULL.
    $themeSettings = $this->createMock(ThemeSettingsProvider::class);
    $themeSettings->method('getSetting')->willReturnCallback(
      static fn(string $key, ?string $theme = NULL): mixed => $theme === 'apex_theme' ? ($settings[$key] ?? NULL) : NULL,
    );

    $widthStorage ??= $this->createMock(EntityStorageInterface::class);

    if ($typeWidthStorage === NULL) {
      $typeWidthStorage = $this->createMock(EntityStorageInterface::class);
      $typeWidthStorage->method('load')->willReturn($typeWidth);
    }

    $entityTypeManager = $this->createMock(EntityTypeManagerInterface::class);
    $entityTypeManager->method('getStorage')->willReturnCallback(
      static fn(string $id): EntityStorageInterface => match ($id) {
        'apex_type_width' => $typeWidthStorage,
        default => $widthStorage,
      },
    );

    return new WidthCalculator(
      $entityTypeManager,
      $themeSettings,
    );
  }

}
