<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_layout\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\apex\Traits\SettingsSchemaRosterTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Verifies apex_layout's theme-settings keys have config schema.
 *
 * KernelTestBase enables strict config-schema checking, so saving
 * apex_theme.settings with these keys validates each against the schema
 * apex_layout ships. A missing schema entry throws on save.
 */
#[Group('apex_layout')]
#[RunTestsInSeparateProcesses]
final class ApexLayoutConfigSchemaTest extends KernelTestBase {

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
    'apex_layout',
  ];

  /**
   * Every fixed layout theme-settings key validates against schema on save.
   *
   * Values respect each key's declared type and Choice/Range constraints, so
   * the strict-schema save validates both the presence of a schema entry and
   * that the stored value satisfies its constraints.
   */
  public function testLayoutSettingsHaveSchema(): void {
    $values = [
      // Per-region collapse breakpoints (integer).
      'layout__header_collapse_breakpoint' => 992,
      'layout__top_collapse_breakpoint' => 992,
      'layout__main_collapse_breakpoint' => 992,
      'layout__bottom_collapse_breakpoint' => 992,
      'layout__footer_collapse_breakpoint' => 992,
      // Global toggles and selects.
      'layout__collapse_on' => TRUE,
      'layout__mobile_order' => 'main_left_right',
      // Per-region column layouts (Choice-constrained strings).
      'layout__top_2col' => 'apex-grid-1-1',
      'layout__top_3col' => 'apex-grid-1-1-1',
      'layout__main_2col' => 'apex-grid-3-1',
      'layout__main_3col' => 'apex-grid-2-1-1',
      'layout__bottom_2col' => 'apex-grid-1-1',
      'layout__bottom_3col' => 'apex-grid-1-1-1',
      'layout__bottom_4col' => 'apex-grid-1-1-1-1',
      'layout__footer_2col' => 'apex-grid-1-1',
      'layout__footer_3col' => 'apex-grid-1-1-1',
      // Sidebar and per-type enable toggles (boolean).
      'layout__sidebar_collapse_on' => TRUE,
      'layout__sidebar_scroll_toggle_on' => TRUE,
      'layout__per_type_top_on' => TRUE,
      'layout__per_type_main_on' => TRUE,
      'layout__per_type_bottom_on' => TRUE,
      'layout__per_type_footer_on' => TRUE,
    ];

    $config = $this->config('apex_theme.settings');
    foreach ($values as $key => $value) {
      // Scalar gate on a keyed traversal.
      if (!is_string($key)) {
        continue;
      }
      $config->set($key, $value);
    }
    // Under strict schema checking this save() validates every key and every
    // constraint; a missing schema entry throws a SchemaIncompleteException.
    $config->save();

    $this->assertSame('apex-grid-3-1', $config->get('layout__main_2col'));
    $this->assertTrue($config->get('layout__collapse_on'));
  }

  /**
   * The schema roster and the feature registry name the same 22 settings.
   *
   * The schema and `ApexLayoutFeatureProvider::getSettingsKeys()` are two
   * statements of one fact and nothing else compares them, so a key added to
   * one and forgotten in the other surfaces only when a site saves it.
   * `testLayoutSettingsHaveSchema()` names its keys explicitly and cannot see
   * a key the registry advertises that the schema never declares.
   *
   * The comparison, its control and its diagnostics live in
   * `SettingsSchemaRosterTrait`, which does not catch a wrongly typed key.
   */
  public function testTheRosterAndTheFeatureProviderAgree(): void {
    [$configName, $mapping]
      = $this->assertSchemaRosterMatchesFeatureProvider('apex_layout');

    $this->assertSame(
      'apex_apex_layout.theme_settings',
      $configName,
      'The schema file no longer declares the config name this module merges '
      . 'into apex_theme.settings.',
    );
    $this->assertNotEmpty($mapping, 'The mapping is not empty.');
  }

}
