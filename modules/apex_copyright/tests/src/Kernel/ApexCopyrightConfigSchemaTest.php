<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_copyright\Kernel;

use Drupal\Core\Config\Schema\SchemaCheckTrait;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Verifies the Copyright block settings have complete config schema.
 *
 * Every key the apex_copyright_block plugin saves must have a matching
 * entry in block.settings.apex_copyright_block. This asserts that with the
 * same checker Drupal runs on config save (SchemaCheckTrait), so a missing
 * schema entry for any settings key fails the test.
 */
#[Group('apex_copyright')]
#[RunTestsInSeparateProcesses]
final class ApexCopyrightConfigSchemaTest extends KernelTestBase {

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
    'apex_copyright',
  ];

  /**
   * The block's default configuration validates against its schema.
   */
  public function testBlockSettingsHaveSchema(): void {
    // Build the plugin's full default configuration (every saved key plus
    // the block_settings base keys id/label/provider/label_display/...).
    $settings = $this->container->get('plugin.manager.block')
      ->createInstance('apex_copyright_block')
      ->getConfiguration();

    // Validate the whole settings array against the block plugin's schema,
    // exactly as Drupal does on save. Returns TRUE when complete/valid, or
    // an array of error strings (e.g. "missing schema") otherwise.
    $result = $this->checkConfigSchema(
      $this->container->get('config.typed'),
      'block.settings.apex_copyright_block',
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
