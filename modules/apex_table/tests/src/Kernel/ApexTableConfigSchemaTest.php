<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_table\Kernel;

use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Verifies apex_table's theme-settings keys have config schema.
 *
 * KernelTestBase enables strict config-schema checking, so saving
 * apex_theme.settings with these keys validates each against the schema
 * apex_table ships. A missing schema entry throws on save.
 */
#[Group('apex_table')]
#[RunTestsInSeparateProcesses]
final class ApexTableConfigSchemaTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = [
    'system',
    'apex',
    'apex_theme_settings',
    'apex_table',
  ];

  /**
   * Every table theme setting validates against schema on save.
   */
  public function testTableThemeSettingsHaveSchema(): void {
    $config = $this->config('apex_theme.settings');

    // Global settings — Choice values, colors, and a boolean.
    $config->set('table__style_value', 'bordered');
    $config->set('table__padding_value', 'comfortable');
    $config->set('table__bg_odd', '#ffffff');
    $config->set('table__bg_even', '#f0f0f0');
    $config->set('table__bg_hover', '#e0e0e0');
    $config->set('table__header_bg', '#cccccc');
    $config->set('table__responsive_on', TRUE);

    // System override.
    $config->set('table__system_override_on', TRUE);
    $config->set('table__system_style_value', 'minimal');
    $config->set('table__system_padding_value', 'compact');
    $config->set('table__system_bg_odd', '#111111');
    $config->set('table__system_bg_even', '#222222');
    $config->set('table__system_bg_hover', '#333333');
    $config->set('table__system_header_bg', '#444444');
    $config->set('table__system_responsive_on', FALSE);

    // Content override.
    $config->set('table__content_override_on', TRUE);
    $config->set('table__content_style_value', 'separated');
    $config->set('table__content_padding_value', 'spacious');
    $config->set('table__content_bg_odd', '#555555');
    $config->set('table__content_bg_even', '#666666');
    $config->set('table__content_bg_hover', '#777777');

    // Under strict schema checking this save() validates every key; a
    // missing schema entry would throw a SchemaIncompleteException.
    $config->save();

    $this->assertSame('bordered', $config->get('table__style_value'));
  }

}
