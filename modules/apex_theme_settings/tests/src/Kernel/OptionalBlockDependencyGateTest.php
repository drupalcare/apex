<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_theme_settings\Kernel;

use Drupal\Component\Serialization\Yaml;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\apex\Traits\ApexThemeInstallTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The themes_installed importer honors config/optional dependencies.
 *
 * THE DEFECT THIS CLOSES, measured 2026-09-11 on a from-scratch install of
 * `apex` + `apex_theme` on dd.local.
 *
 * `ApexThemeSettingsHooks::themesInstalled()` imported EVERY file in
 * `apex_theme/config/optional` unconditionally, which is precisely what
 * `config/optional` is defined not to be. It bypasses
 * `ConfigInstaller::installOptionalConfig()` and therefore every dependency
 * check core would have made.
 *
 * The visible cost: `block.block.apex_theme_searchoverlay` names the
 * `apex_search` module and was created on sites without it, pointing at the
 * `apex_search_form` plugin, which then does not exist. The search overlay
 * rendered `role="search"` with `aria-label="Search form"` and ZERO form
 * elements -- an empty panel with only a close button, and an accessibility
 * claim that was not true. Nothing errored, because Drupal hides broken-block
 * markup from anonymous users.
 *
 * WHY IT LOOKED LIKE A CORE BUG FOR SO LONG, which is the part worth keeping:
 * - The twelve vertical sub-themes ship a byte-identical file and were ALWAYS
 *   correctly skipped -- because this hook fires for `apex_theme` alone. That
 *   asymmetry from identical files is what made it look like core.
 * - Core's `ConfigInstaller::validateDependencies()`, invoked by reflection on
 *   that exact file, returns FALSE. Core WOULD have skipped it. Nothing was
 *   ever asking core.
 * - Core's Olivero ships the same shape -- `block.block.
 *   olivero_search_form_narrow.yml`, `module: - search`, in the THEME's own
 *   `config/optional` -- and is correctly skipped when `search` is absent,
 *   including via `drush theme:enable`. So the shipped structure was right
 *   and the importer was wrong. The placement does NOT belong in the module
 *   that provides the plugin: core puts 30 such placements theme-side and the
 *   core `search` module ships none.
 *
 * THE HOOK IS STILL NEEDED, so this test pins both directions. Core's
 * `block_themes_installed()` clones the previous default theme's blocks as
 * disabled placeholders before optional config is processed, and those
 * placeholders then block the real records. The hook overwrites them. Gating
 * it must not stop it doing that -- so the test asserts the other placements
 * still land, enabled and in their regions.
 *
 * @see \Drupal\apex_theme_settings\Hook\ApexThemeSettingsHooks::themesInstalled()
 */
#[Group('apex_theme_settings')]
#[RunTestsInSeparateProcesses]
final class OptionalBlockDependencyGateTest extends KernelTestBase {

  use ApexThemeInstallTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'block',
    'apex',
    'apex_theme_settings',
    // apex_theme's own hard dependencies. ThemeInstaller refuses to install a
    // theme whose module dependencies are absent, so this list is not
    // decoration: without it the theme never installs, the hook never fires,
    // and every assertion below passes for the wrong reason. `apex_search` is
    // DELIBERATELY not here -- it is the one being gated.
    'apex_layout',
    'apex_width',
    'apex_typography',
    'apex_color',
    'apex_color_editor',
    'apex_font',
    'apex_schemes',
    'apex_style',
    'apex_form',
    'apex_menu',
    'apex_display',
    'apex_a11y',
    'apex_breadcrumb',
    'apex_off_canvas',
    'apex_overlay_search',
    'apex_overlay_login',
    'apex_copyright',
    'apex_social',
    'apex_back_to_top',
    'apex_block',
  ];

  /**
   * The block whose module dependency is deliberately not installed.
   */
  private const GATED_BLOCK = 'block.block.apex_theme_searchoverlay';

  /**
   * The module that block depends on, which this test never installs.
   */
  private const GATING_MODULE = 'apex_search';

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->skipUnlessApexThemeAvailable();
    $this->installConfig(['system']);
    $this->container->get('theme_installer')->install(['apex_theme']);
  }

  /**
   * The control: the gating module really is absent, and the theme is present.
   *
   * Without this, a test where the theme failed to install would report the
   * gated block as absent and pass having proved nothing.
   */
  public function testTheGatingModuleIsAbsentAndTheThemeIsInstalled(): void {
    self::assertFalse(
      $this->container->get('module_handler')->moduleExists(self::GATING_MODULE),
      sprintf(
        'This test is only meaningful while %s is NOT installed; it is. Every '
        . 'assertion below would pass for the wrong reason.',
        self::GATING_MODULE,
      ),
    );
    self::assertTrue(
      $this->container->get('theme_handler')->themeExists('apex_theme'),
      'apex_theme did not install, so the themes_installed hook never ran.',
    );
  }

  /**
   * A shipped optional block whose module is absent is not created.
   */
  public function testTheGatedBlockIsNotImported(): void {
    self::assertTrue(
      $this->config(self::GATED_BLOCK)->isNew(),
      sprintf(
        '%s was created even though %s is not installed. Its plugin cannot '
        . 'resolve, so the search overlay renders role="search" with no form '
        . 'in it. The themes_installed importer must skip optional config '
        . 'whose dependencies are unmet.',
        self::GATED_BLOCK,
        self::GATING_MODULE,
      ),
    );
  }

  /**
   * The theme's required settings land, whatever route they take.
   *
   * ⚠ THIS ASSERTS AN END STATE, NOT THIS HOOK, AND THE PROBE PROVED IT.
   * It was added believing it pinned the hook's `config/install` import. It
   * does not: deleting that import from the hook entirely leaves this test
   * GREEN, because core's `ThemeInstaller` already calls
   * `ConfigInstaller::installDefaultConfig('theme', ...)`, which installs
   * `config/install` unconditionally. The hook's own import of that directory
   * is belt-and-braces over core's.
   *
   * It is kept because the end state is worth asserting -- a site whose theme
   * settings did not land is broken however it happened -- but nobody should
   * read it as a guard on the gate. The guard on the gate is
   * ::testTheGatedBlockIsNotImported(), which the probe DID drive red.
   */
  public function testRequiredInstallConfigIsStillImported(): void {
    self::assertFalse(
      $this->config('apex_theme.settings')->isNew(),
      'apex_theme.settings ships in config/install and must be imported '
      . 'unconditionally. It is missing, so the dependency gate has spread '
      . 'from config/optional to config/install.',
    );
  }

  /**
   * The placements whose dependencies ARE met still land, and land usable.
   *
   * This is the half that stops the gate being fixed by breaking the hook:
   * the hook exists to overwrite core's disabled placeholders, and a gate
   * that also suppressed the real records would "pass" the test above.
   */
  public function testTheUngatedBlocksStillImportEnabledAndPlaced(): void {
    $names = $this->container->get('config.factory')
      ->listAll('block.block.apex_theme_');

    self::assertGreaterThanOrEqual(10, count($names), sprintf(
      'Only %d apex_theme block placement(s) were imported. The importer is '
      . 'not running, or the gate is suppressing records whose dependencies '
      . 'are met.',
      count($names),
    ));

    // A placement must land as shipped: apex_theme ships some disabled on
    // purpose (the off-canvas menu), so the expected status is the file's.
    $optional = $this->container->get('extension.list.theme')->getPath('apex_theme') . '/config/optional/';
    $broken = [];
    foreach ($names as $name) {
      $block = $this->config($name);
      $shipped = Yaml::decode((string) file_get_contents($optional . $name . '.yml'));
      if ($block->get('status') !== ($shipped['status'] ?? TRUE) || $block->get('region') === NULL) {
        $broken[] = sprintf(
          '%s (status=%s region=%s)',
          $name,
          var_export($block->get('status'), TRUE),
          var_export($block->get('region'), TRUE),
        );
      }
    }
    sort($broken);

    self::assertSame([], $broken, sprintf(
      "%d placement(s) landed disabled or without a region, which is what "
      . "core's block_themes_installed() placeholders look like when the "
      . "importer has not overwritten them.\n  %s",
      count($broken),
      implode("\n  ", $broken),
    ));
  }

}
