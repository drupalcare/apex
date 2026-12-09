<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_layout_builder\Kernel;

use Drupal\Core\Layout\LayoutPluginManagerInterface;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\SchemaCheckTestTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Verifies APEX layout plugin settings and theme-settings keys have schema.
 *
 * Two config surfaces are covered:
 * - Each APEX layout plugin's default section settings validate against the
 *   layout_plugin.settings.<plugin_id> schema this module ships.
 * - The three layout_builder__*col_collapse_breakpoint theme-settings keys
 *   validate against apex_theme.settings under strict schema checking.
 */
#[Group('apex_layout_builder')]
#[RunTestsInSeparateProcesses]
final class ApexLayoutBuilderConfigSchemaTest extends KernelTestBase {

  use SchemaCheckTestTrait;

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = [
    'system',
    'block',
    'layout_discovery',
    'layout_builder',
    'apex',
    'apex_theme_settings',
    'apex_layout_builder',
  ];

  /**
   * Every APEX layout plugin's default settings validate against schema.
   *
   * Builds each plugin, reads its actual default configuration, and checks it
   * against the layout_plugin.settings.<plugin_id> schema. A missing key or a
   * type/constraint mismatch surfaces as a schema error.
   */
  public function testLayoutPluginDefaultSettingsHaveSchema(): void {
    /** @var \Drupal\Core\Layout\LayoutPluginManagerInterface $manager */
    $manager = $this->container->get('plugin.manager.core.layout');
    $this->assertInstanceOf(LayoutPluginManagerInterface::class, $manager);

    $typed = $this->container->get('config.typed');

    $pluginIds = [
      'apex_1col',
      'apex_2col',
      'apex_3col',
      'apex_4col',
      'apex_card',
      'apex_card_horizontal',
    ];

    foreach ($pluginIds as $pluginId) {
      $plugin = $manager->createInstance($pluginId, []);
      $config = $plugin->getConfiguration();
      $schemaName = 'layout_plugin.settings.' . $pluginId;

      $this->assertConfigSchema($typed, $schemaName, $config);
    }
  }

  /**
   * The multi-width column_widths default validates against its Choice list.
   */
  public function testColumnWidthsDefaultIsAllowed(): void {
    /** @var \Drupal\Core\Layout\LayoutPluginManagerInterface $manager */
    $manager = $this->container->get('plugin.manager.core.layout');
    $config = $manager->createInstance('apex_2col', [])->getConfiguration();

    $this->assertSame('1-1', $config['column_widths']);
  }

  /**
   * The layout-type collapse-breakpoint theme settings validate on save.
   */
  public function testCollapseBreakpointSettingsHaveSchema(): void {
    $config = $this->config('apex_theme.settings');
    $config
      ->set('layout_builder__2col_collapse_breakpoint', 992)
      ->set('layout_builder__3col_collapse_breakpoint', 768)
      ->set('layout_builder__4col_collapse_breakpoint', 576);
    // Under strict schema checking, save() validates each key; a missing
    // schema entry throws a SchemaIncompleteException.
    $config->save();

    $this->assertSame(992, $config->get('layout_builder__2col_collapse_breakpoint'));
  }

}
