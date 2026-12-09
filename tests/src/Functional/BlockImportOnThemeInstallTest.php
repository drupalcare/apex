<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Functional;

use Drupal\block\Entity\Block;
use Drupal\language\Entity\ConfigurableLanguage;
use Drupal\Tests\apex\Traits\ApexThemeInstallTrait;
use Drupal\Tests\BrowserTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests copying a site's blocks into APEX Theme when it is installed.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex')]
#[RunTestsInSeparateProcesses]
final class BlockImportOnThemeInstallTest extends BrowserTestBase {

  use ApexThemeInstallTrait;

  /**
   * The contributed-style source theme.
   */
  private const SOURCE = 'apex_block_import_test_theme';

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['block', 'language'];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * {@inheritdoc}
   *
   * Strict, same as ApexThemeBrowserTestBase.
   */
  protected $strictConfigSchema = TRUE;

  /**
   * A contributed default theme's blocks are copied and mapped.
   */
  public function testImportsFromContribDefaultTheme(): void {
    $this->makeSourceDefault();
    $this->placeSourceBlocks();

    ConfigurableLanguage::createFromLangcode('fr')->save();
    \Drupal::languageManager()->getLanguageConfigOverride('fr', 'block.block.tools')
      ->set('settings.label', 'Outils')
      ->save();

    $this->installApexTheme();

    // Synonym mapping: primary_menu -> nav_primary, footer -> footer_first.
    $this->assertBlock('apex_theme_tools', 'nav_primary', TRUE);
    $this->assertBlock('apex_theme_powered', 'footer_first', TRUE);
    // Core menu blocks become APEX menu blocks typed by region.
    $this->assertMenu('apex_theme_tools', 'apex_menu_block:tools', 'standard');
    $this->assertBlock('apex_theme_adminmenu', 'sidebar_first', TRUE);
    $this->assertMenu('apex_theme_adminmenu', 'apex_menu_block:admin', 'sidebar');
    // ID collision with APEX's shipped apex_theme_copyright gets a suffix.
    $this->assertBlock('apex_theme_copyright_2', 'footer_first', TRUE);
    $this->assertNotNull(Block::load('apex_theme_copyright'), 'APEX lost its own copyright block.');
    // No matching region: copied, disabled, into Content.
    $this->assertBlock('apex_theme_mystery', 'content', FALSE);
    // APEX keeps its own main content block but moves it to the source's
    // position, so the source order survives.
    $this->assertNull(Block::load('apex_theme_main'));
    $this->assertSame(-20, Block::load('apex_theme_content')->getWeight());
    // APEX already provides branding; a broken plugin is skipped.
    $this->assertNull(Block::load('apex_theme_branding'));
    $this->assertNull(Block::load('apex_theme_broken'));
    // The translated title came along.
    $this->assertSame('Outils', \Drupal::languageManager()
      ->getLanguageConfigOverride('fr', 'block.block.apex_theme_tools')
      ->get('settings.label'));

    // Running the hook again copies nothing new.
    $before = count(Block::loadMultiple());
    \Drupal::moduleHandler()->invokeAll('themes_installed', [['apex_theme']]);
    $this->assertCount($before, Block::loadMultiple(), 'A second run duplicated blocks.');
  }

  /**
   * A sub-theme that ships no blocks gets the source theme's core blocks.
   *
   * APEX's own blocks are only skipped when the target already has them; a
   * custom sub-theme without them must still get a main content block. An
   * uninstall forgets the import, so a reinstall imports again.
   */
  public function testSubThemeWithoutBlocksGetsSourceCoreBlocks(): void {
    $this->makeSourceDefault();
    $this->placeSourceBlocks();
    \Drupal::service('module_installer')->install($this->apexThemeModuleDependencies());

    $sub = 'apex_block_import_test_subtheme';
    \Drupal::service('theme_installer')->install([$sub]);
    $this->assertBlockIn($sub . '_main', $sub, 'content');
    $this->assertBlockIn($sub . '_branding', $sub, 'header');
    // APEX Theme itself already has these, so it skipped them.
    $this->assertNull(Block::load('apex_theme_main'));

    \Drupal::service('theme_installer')->uninstall([$sub]);
    $this->assertNull(Block::load($sub . '_main'));
    \Drupal::service('theme_installer')->install([$sub]);
    $this->assertBlockIn($sub . '_main', $sub, 'content');
  }

  /**
   * The importer refuses a target that is not an APEX theme.
   */
  public function testNonApexTargetIsRefused(): void {
    $this->makeSourceDefault();
    $this->placeSourceBlocks();
    \Drupal::service('module_installer')->install(['apex']);

    $report = \Drupal::service('apex.block_importer')->import(self::SOURCE, 'stark');

    $this->assertNotSame([], $report['errors']);
    $this->assertNull(Block::load('stark_powered'));
  }

  /**
   * A core default theme leaves APEX with only its own blocks.
   */
  public function testCoreDefaultThemeImportsNothing(): void {
    $this->drupalPlaceBlock('system_powered_by_block', [
      'theme' => 'stark',
      'region' => 'footer',
      'id' => 'powered',
    ]);

    $this->installApexTheme();

    $this->assertNull(Block::load('apex_theme_powered'));
    $this->assertSame([], \Drupal::state()->get('apex.block_imports', []));
  }

  /**
   * A configuration sync never triggers an import.
   */
  public function testConfigSyncImportsNothing(): void {
    $this->makeSourceDefault();
    $this->placeSourceBlocks();

    \Drupal::service('module_installer')->install($this->apexThemeModuleDependencies());
    $installer = \Drupal::service('config.installer');
    $installer->setSourceStorage(\Drupal::service('config.storage'));
    $installer->setSyncing(TRUE);
    \Drupal::service('theme_installer')->install(['apex_theme']);
    $installer->setSyncing(FALSE);

    $this->assertNull(Block::load('apex_theme_powered'));
  }

  /**
   * Installs the source theme and makes it the default.
   */
  private function makeSourceDefault(): void {
    \Drupal::service('theme_installer')->install([self::SOURCE]);
    $this->config('system.theme')->set('default', self::SOURCE)->save();
  }

  /**
   * Places one block for each import case in the source theme.
   */
  private function placeSourceBlocks(): void {
    $place = [
      'tools' => ['system_menu_block:tools', 'primary_menu'],
      'adminmenu' => ['system_menu_block:admin', 'sidebar_left'],
      'main' => ['system_main_block', 'content'],
      'powered' => ['system_powered_by_block', 'footer'],
      'copyright' => ['system_powered_by_block', 'footer'],
      'mystery' => ['system_powered_by_block', 'mystery_zone'],
      'branding' => ['system_branding_block', 'header'],
    ];
    foreach ($place as $id => [$plugin, $region]) {
      $this->drupalPlaceBlock($plugin, [
        'theme' => self::SOURCE,
        'region' => $region,
        'id' => $id,
        'weight' => $id === 'main' ? -20 : 0,
      ]);
    }

    // A block whose plugin no longer exists, as left by an uninstalled module.
    \Drupal::configFactory()->getEditable('block.block.broken')->setData([
      'langcode' => 'en',
      'status' => TRUE,
      'dependencies' => ['theme' => [self::SOURCE]],
      'id' => 'broken',
      'theme' => self::SOURCE,
      'region' => 'sidebar_left',
      'weight' => 0,
      'provider' => NULL,
      'plugin' => 'apex_test_missing_plugin',
      'settings' => [
        'id' => 'apex_test_missing_plugin',
        'label' => 'Broken',
        'label_display' => '0',
        'provider' => 'apex',
      ],
      'visibility' => [],
    ])->save();
  }

  /**
   * Asserts a block exists, enabled, in a theme and region.
   *
   * @param string $id
   *   The block ID.
   * @param string $theme
   *   The expected theme.
   * @param string $region
   *   The expected region.
   */
  private function assertBlockIn(string $id, string $theme, string $region): void {
    $block = Block::load($id);
    $this->assertNotNull($block, "Block {$id} was not created.");
    $this->assertSame($theme, $block->getTheme());
    $this->assertSame($region, $block->getRegion(), "Block {$id} is in the wrong region.");
    $this->assertTrue($block->status(), "Block {$id} is disabled.");
  }

  /**
   * Asserts a copied menu block became the APEX menu of the given type.
   *
   * @param string $id
   *   The block ID.
   * @param string $plugin
   *   The expected plugin ID.
   * @param string $type
   *   The expected APEX menu type.
   */
  private function assertMenu(string $id, string $plugin, string $type): void {
    $block = Block::load($id);
    $this->assertNotNull($block, "Block {$id} was not created.");
    $this->assertSame($plugin, $block->getPluginId());
    $settings = $block->get('settings');
    $this->assertSame($type, $settings['menu__type'] ?? NULL, "Block {$id} has the wrong menu type.");
    $this->assertArrayHasKey('menu__level', $settings);
  }

  /**
   * Asserts a copied block's region and status.
   *
   * @param string $id
   *   The block ID.
   * @param string $region
   *   The expected region.
   * @param bool $enabled
   *   Whether the block should be enabled.
   */
  private function assertBlock(string $id, string $region, bool $enabled): void {
    $block = Block::load($id);
    $this->assertNotNull($block, "Block {$id} was not created.");
    $this->assertSame('apex_theme', $block->getTheme());
    $this->assertSame($region, $block->getRegion(), "Block {$id} is in the wrong region.");
    $this->assertSame($enabled, $block->status(), "Block {$id} has the wrong status.");
  }

}
