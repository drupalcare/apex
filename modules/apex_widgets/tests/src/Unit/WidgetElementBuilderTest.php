<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_widgets\Unit;

use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex_widgets\Service\DateTiles\DateTilesBuilderInterface;
use Drupal\apex_widgets\Service\Entry\EntryPropsBuilderInterface;
use Drupal\apex_widgets\Service\Figure\FigurePropsBuilderInterface;
use Drupal\apex_widgets\Service\Paragraph\WidgetElementBuilder;
use Drupal\apex_widgets\Service\Url\UrlPolicyInterface;
use Drupal\Core\Access\AccessResult;
use Drupal\Core\Cache\Context\CacheContextsManager;
use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\paragraphs\ParagraphInterface;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * A field the viewer may not see keeps the widget from rendering it.
 *
 * Field-level view access (e.g. a field permissions module) is checked
 * before any value is read, and the denial's cacheability travels with the
 * element so a cached render is not served to someone who may see it.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(WidgetElementBuilder::class)]
#[Group('apex_widgets')]
#[Group('apex')]
final class WidgetElementBuilderTest extends UnitTestCase {

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $contexts = $this->createMock(CacheContextsManager::class);
    $contexts->method('assertValidTokens')->willReturn(TRUE);
    $container = new ContainerBuilder();
    $container->set('cache_contexts_manager', $contexts);
    \Drupal::setContainer($container);
  }

  /**
   * Denied rows: no component, and the denial's context is kept.
   */
  public function testDeniedRowsRenderNothing(): void {
    $denied = AccessResult::forbidden()->addCacheContexts(['user.permissions']);
    $element = $this->builder()->build($this->paragraph('wg_spec_bundle', $denied));

    $this->assertArrayNotHasKey('#type', $element);
    $this->assertContains('user.permissions', $element['#cache']['contexts']);
    $this->assertContains('theme', $element['#cache']['contexts']);
  }

  /**
   * A denied "before" value: no half comparison.
   */
  public function testDeniedBeforeRendersNothing(): void {
    $denied = AccessResult::forbidden()->addCacheContexts(['user.permissions']);
    $element = $this->builder()->build($this->paragraph('wg_compare_bundle', $denied));

    $this->assertArrayNotHasKey('#type', $element);
    $this->assertContains('user.permissions', $element['#cache']['contexts']);
  }

  /**
   * The builder under test.
   *
   * @return \Drupal\apex_widgets\Service\Paragraph\WidgetElementBuilder
   *   The builder.
   */
  private function builder(): WidgetElementBuilder {
    return new WidgetElementBuilder(
      $this->createMock(ThemeDetectionServiceInterface::class),
      $this->createMock(FigurePropsBuilderInterface::class),
      $this->createMock(EntryPropsBuilderInterface::class),
      $this->createMock(UrlPolicyInterface::class),
      $this->createMock(DateTilesBuilderInterface::class),
    );
  }

  /**
   * A widget paragraph whose every field answers view access with $access.
   *
   * @param string $bundle
   *   The paragraph type.
   * @param \Drupal\Core\Access\AccessResult $access
   *   The field view access result.
   *
   * @return \Drupal\paragraphs\ParagraphInterface
   *   The paragraph.
   */
  private function paragraph(string $bundle, AccessResult $access): ParagraphInterface {
    $list = $this->createMock(FieldItemListInterface::class);
    $list->method('access')->willReturn($access);
    $list->expects($this->never())->method('first');

    $paragraph = $this->createMock(ParagraphInterface::class);
    $paragraph->method('bundle')->willReturn($bundle);
    $paragraph->method('hasField')->willReturn(TRUE);
    $paragraph->method('get')->willReturn($list);
    return $paragraph;
  }

}
