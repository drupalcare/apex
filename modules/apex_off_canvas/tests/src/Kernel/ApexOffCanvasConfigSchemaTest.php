<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_off_canvas\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\apex\Traits\SettingsSchemaRosterTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Verifies apex_off_canvas's theme-settings keys have config schema.
 *
 * KernelTestBase enables strict config-schema checking, so saving
 * apex_theme.settings with these keys validates each against the schema
 * apex_off_canvas ships. A missing schema entry throws on save.
 */
#[Group('apex_off_canvas')]
#[RunTestsInSeparateProcesses]
final class ApexOffCanvasConfigSchemaTest extends KernelTestBase {

  use SettingsSchemaRosterTrait;

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = [
    'system',
    'apex',
    'apex_theme_settings',
    'apex_off_canvas',
  ];

  /**
   * The off-canvas theme settings validate against schema on save.
   */
  public function testOffCanvasThemeSettingsHaveSchema(): void {
    $config = $this->config('apex_theme.settings');
    // Each value is schema-valid: a Choice member, integers, a string.
    $config->set('off_canvas__position', 'right');
    $config->set('off_canvas__animation_speed', 300);
    $config->set('off_canvas__zindex', 1000);
    $config->set('off_canvas__width_sm_min', 280);
    $config->set('off_canvas__width_sm_max', 320);
    $config->set('off_canvas__width_lg_min', 320);
    $config->set('off_canvas__width_lg_max', 400);
    $config->set('off_canvas__trigger_svg', '');

    // Under strict schema checking this save() validates every key; a
    // missing schema entry would throw a SchemaIncompleteException.
    $config->save();

    $this->assertSame('right', $config->get('off_canvas__position'));
    $this->assertSame(300, $config->get('off_canvas__animation_speed'));
  }

  /**
   * The schema roster and the feature provider name the same eight settings.
   *
   * Not a duplicate of `OffCanvasSchemaTrait`: that one reads the schema file
   * so three test classes parse it the same way; this one compares the schema
   * against a second, independent statement of the roster, the PHP array the
   * Feature Registry consumes at runtime.
   */
  public function testTheRosterAndTheFeatureProviderAgree(): void {
    [$configName, $mapping]
      = $this->assertSchemaRosterMatchesFeatureProvider('apex_off_canvas');

    $this->assertCount(
      8,
      $mapping,
      'This module has always had exactly eight settings. A change in the '
      . 'count is not necessarily wrong, but it is never accidental — the '
      . 'roster is stated in four places and this is the one that notices.',
    );
    $this->assertNotSame('', $configName, 'The schema names its config.');
  }

}
