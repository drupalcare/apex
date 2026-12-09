<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_block\Kernel;

use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Verifies apex_block's theme-settings keys have config schema.
 *
 * KernelTestBase enables strict config-schema checking, so saving
 * apex_theme.settings with these keys validates each against the schema
 * apex_block ships. A missing schema entry throws on save.
 */
#[Group('apex_block')]
#[RunTestsInSeparateProcesses]
final class ApexBlockConfigSchemaTest extends KernelTestBase {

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
    'apex_block',
  ];

  /**
   * The block title-visibility theme settings validate against schema on save.
   */
  public function testBlockThemeSettingsHaveSchema(): void {
    $config = $this->config('apex_theme.settings');
    // Each value below is schema-valid: a boolean and two Choice members.
    $config->set('block__title_visibility_on', TRUE);
    $config->set('block__default_visibility', 'visually_hidden');
    $config->set('block__default_tag', 'h3');
    // Under strict schema checking this save() validates every key; a
    // missing schema entry would throw a SchemaIncompleteException.
    $config->save();

    $this->assertSame('visually_hidden', $config->get('block__default_visibility'));
  }

}
