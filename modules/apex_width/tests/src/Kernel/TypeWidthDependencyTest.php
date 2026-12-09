<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_width\Kernel;

use Drupal\apex_width\Entity\TypeWidth;
use Drupal\KernelTests\KernelTestBase;
use Drupal\node\Entity\NodeType;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Pins that a TypeWidth depends on the node type it is keyed by.
 *
 * The entity id is a node bundle. Without a declared dependency, deleting the
 * node type left an orphan width behind.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_width')]
#[RunTestsInSeparateProcesses]
final class TypeWidthDependencyTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'node',
    'apex',
    'apex_theme_settings',
    'apex_width',
  ];

  /**
   * Deleting the node type deletes its width; other widths survive.
   */
  public function testDeletingTheNodeTypeDeletesItsWidth(): void {
    NodeType::create(['type' => 'page', 'name' => 'Page'])->save();
    NodeType::create(['type' => 'story', 'name' => 'Story'])->save();
    foreach (['page', 'story'] as $bundle) {
      TypeWidth::create(['id' => $bundle, 'value' => 80.0, 'unit' => 'rem'])->save();
    }

    $width = TypeWidth::load('page');
    self::assertInstanceOf(TypeWidth::class, $width);
    self::assertContains('node.type.page', $width->getDependencies()['config'] ?? []);

    NodeType::load('page')?->delete();

    self::assertNull(TypeWidth::load('page'), 'The width goes with its node type.');
    self::assertNotNull(TypeWidth::load('story'), 'Control: the other type keeps its width.');
  }

}
