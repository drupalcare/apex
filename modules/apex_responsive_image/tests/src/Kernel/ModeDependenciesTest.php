<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_responsive_image\Kernel;

use Drupal\apex_responsive_image\Entity\ApexResponsiveImageMode;
use Drupal\Core\Entity\Entity\EntityViewDisplay;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\image\Entity\ImageStyle;
use Drupal\KernelTests\KernelTestBase;
use Drupal\node\Entity\NodeType;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Pins the dependencies of the mode entity and of its field formatter.
 *
 * A mode depends on every image style it maps; deleting one style prunes the
 * mapping and keeps the mode. The formatter depends on its mode.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_responsive_image')]
#[RunTestsInSeparateProcesses]
final class ModeDependenciesTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'file',
    'node',
    'image',
    'apex',
    'apex_layout',
    'apex_width',
    'apex_theme_settings',
    'apex_responsive_image',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installEntitySchema('file');
    $this->installConfig(['field', 'node']);
    foreach (['ri_a', 'ri_b', 'ri_fb'] as $id) {
      ImageStyle::create(['name' => $id, 'label' => $id])->save();
    }
  }

  /**
   * Saving recomputes the style dependencies; removal prunes, never deletes.
   */
  public function testModeDependsOnItsStylesAndPrunesOnRemoval(): void {
    ApexResponsiveImageMode::create([
      'id' => 'm',
      'label' => 'M',
      'mappings' => [['image_style' => 'ri_a'], ['image_style' => 'ri_b']],
      'fallback_image_style' => 'ri_fb',
    ])->save();

    $mode = ApexResponsiveImageMode::load('m');
    self::assertInstanceOf(ApexResponsiveImageMode::class, $mode);
    $config = $mode->getDependencies()['config'] ?? [];
    foreach (['image.style.ri_a', 'image.style.ri_b', 'image.style.ri_fb'] as $name) {
      self::assertContains($name, $config, $name);
    }

    ImageStyle::load('ri_a')?->delete();

    $mode = ApexResponsiveImageMode::load('m');
    self::assertNotNull($mode, 'The mode survives losing one style.');
    self::assertSame([['image_style' => 'ri_b']], $mode->getMappings());
    self::assertSame('ri_fb', $mode->getFallbackImageStyle(), 'Control: the fallback is untouched.');

    ImageStyle::load('ri_fb')?->delete();
    $mode = ApexResponsiveImageMode::load('m');
    self::assertNotNull($mode);
    self::assertSame('', $mode->getFallbackImageStyle(), 'The fallback clears with its style.');
  }

  /**
   * A display using the formatter depends on the mode it names.
   */
  public function testFormatterDependsOnItsMode(): void {
    ApexResponsiveImageMode::create([
      'id' => 'm',
      'label' => 'M',
      'mappings' => [['image_style' => 'ri_a']],
      'fallback_image_style' => 'ri_fb',
    ])->save();
    NodeType::create(['type' => 'page', 'name' => 'Page'])->save();
    FieldStorageConfig::create([
      'field_name' => 'field_pic',
      'entity_type' => 'node',
      'type' => 'image',
    ])->save();
    FieldConfig::create([
      'field_name' => 'field_pic',
      'entity_type' => 'node',
      'bundle' => 'page',
    ])->save();

    $display = EntityViewDisplay::create([
      'targetEntityType' => 'node',
      'bundle' => 'page',
      'mode' => 'default',
      'status' => TRUE,
    ])->setComponent('field_pic', [
      'type' => 'apex_responsive_image',
      'settings' => ['apex_responsive_image_mode' => 'm', 'image_link' => ''],
    ]);
    $display->save();

    $config = EntityViewDisplay::load('node.page.default')?->getDependencies()['config'] ?? [];
    self::assertContains('apex_responsive_image.responsive_image_mode.m', $config);
  }

}
