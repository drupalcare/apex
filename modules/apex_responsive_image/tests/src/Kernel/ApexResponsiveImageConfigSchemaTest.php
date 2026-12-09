<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_responsive_image\Kernel;

use Drupal\apex_responsive_image\Entity\ApexResponsiveImageMode;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Verifies the apex_responsive_image_mode config entity has schema.
 *
 * KernelTestBase enables strict config-schema checking. apex_responsive_image
 * ships schema under the wildcard key
 * apex_responsive_image.responsive_image_mode.* (a config entity type).
 * Saving one entity validates every exported property against that schema; a
 * missing or wrong schema entry throws a SchemaIncompleteException on save.
 */
#[Group('apex_responsive_image')]
#[RunTestsInSeparateProcesses]
final class ApexResponsiveImageConfigSchemaTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = [
    'system',
    'node',
    'image',
    'apex',
    'apex_layout',
    'apex_width',
    'apex_theme_settings',
    'apex_responsive_image',
  ];

  /**
   * A responsive image mode config entity validates against schema on save.
   */
  public function testConfigEntityHasSchema(): void {
    $mode = ApexResponsiveImageMode::create([
      'id' => 'test_mode',
      'label' => 'Test Mode',
      'mappings' => [
        ['image_style' => 'large'],
        ['image_style' => 'medium'],
      ],
      'fallback_image_style' => 'thumbnail',
    ]);
    // Under strict schema checking this save() validates every exported
    // property; a missing schema entry would throw.
    $mode->save();

    $loaded = ApexResponsiveImageMode::load('test_mode');
    $this->assertNotNull($loaded);
    $this->assertSame('thumbnail', $loaded->get('fallback_image_style'));
  }

}
