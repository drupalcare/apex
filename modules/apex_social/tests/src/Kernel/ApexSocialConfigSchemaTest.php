<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_social\Kernel;

use Drupal\Core\Config\Schema\SchemaCheckTrait;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Verifies the Social Icons block settings have complete config schema.
 *
 * Every key the apex_social_icons block plugin saves must have a matching
 * entry in block.settings.apex_social_icons. This asserts that with the
 * same checker Drupal runs on config save (SchemaCheckTrait), so a missing
 * schema entry for any settings key fails the test.
 */
#[Group('apex_social')]
#[RunTestsInSeparateProcesses]
final class ApexSocialConfigSchemaTest extends KernelTestBase {

  use SchemaCheckTrait;

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = [
    'system',
    'block',
    'apex',
    'apex_theme_settings',
    'apex_social',
  ];

  /**
   * The block's default configuration validates against its schema.
   */
  public function testBlockSettingsHaveSchema(): void {
    // Build the plugin's full default configuration (every saved key plus
    // the block_settings base keys id/label/provider/label_display/...).
    $settings = $this->container->get('plugin.manager.block')
      ->createInstance('apex_social_icons')
      ->getConfiguration();

    // Sanity-check the keys under test are actually present.
    $this->assertSame('circle', $settings['social__shape']);
    $this->assertSame('none', $settings['social__fill']);
    $this->assertSame('scale', $settings['social__hover']);
    $this->assertSame('none', $settings['social__entrance']);
    $this->assertFalse($settings['social__tooltip_on']);

    // Validate the whole settings array against the block plugin's schema,
    // exactly as Drupal does on save. Returns TRUE when complete/valid, or
    // an array of error strings (e.g. "missing schema") otherwise.
    $result = $this->checkConfigSchema(
      $this->container->get('config.typed'),
      'block.settings.apex_social_icons',
      $settings,
    );

    $this->assertTrue(
      $result,
      is_array($result)
        ? 'Schema errors: ' . print_r($result, TRUE)
        : 'Block settings schema is incomplete.',
    );
  }

}
