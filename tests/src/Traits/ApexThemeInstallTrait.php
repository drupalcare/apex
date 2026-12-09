<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Traits;

use Drupal\Core\Extension\Dependency;

/**
 * Installs apex_theme, with its module dependencies, in a browser test.
 *
 * Every Functional / FunctionalJavascript test that needs a real APEX-rendered
 * page has to install apex_theme, and the theme cannot be installed until all
 * of the modules it depends on are present — core's ThemeInstaller refuses with
 * an UnmetDependenciesException and does not install modules for you.
 *
 * The dependency set is deliberately **not** listed here. Its one canonical
 * owner is `themes/apex_theme/apex_theme.info.yml`; this trait reads that list
 * at run time so the fixture cannot drift when the theme (a separate lead's
 * tree) adds or drops a dependency.
 *
 * This is a trait rather than a base class because the two consumers have
 * different parents: BrowserTestBase for Functional tests and WebDriverTestBase
 * for FunctionalJavascript tests.
 *
 * The fixture's two properties — $defaultTheme and $strictConfigSchema — are
 * deliberately NOT declared here. PHP rejects a trait property whose default
 * differs from the one the parent class already declares (a fatal error at
 * composition time), so each test base sets them; see
 * ApexThemeWebDriverTestBase for the values and why.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
trait ApexThemeInstallTrait {

  /**
   * Skips the running test when the apex_theme theme is not discoverable.
   *
   * The `apex` project is released on its own, and `apex_theme` is a separate
   * drupal.org project that no composer file here requires. A Kernel test that
   * needs the theme (to install it, or to read `apex_theme.settings`) can only
   * run where the theme sits next to the module, as it does in the monorepo
   * harness. On a standalone checkout it would fail with "Unknown themes:
   * apex_theme", which says nothing about the code under test, so it skips with
   * that reason instead.
   *
   * Availability is asked of core's extension discovery, never of a path, so a
   * theme in any discoverable location counts. This is the one owner of the
   * check: every Kernel class that needs the theme calls it from ::setUp()
   * right after parent::setUp(), which has booted the container.
   */
  protected function skipUnlessApexThemeAvailable(): void {
    if (!\Drupal::service('extension.list.theme')->exists('apex_theme')) {
      $this->markTestSkipped('The apex_theme theme is not available in this installation; it is a separate project that apex does not require.');
    }
  }

  /**
   * Installs apex_theme and makes it the default front-end theme.
   *
   * Call from ::setUp() after parent::setUp().
   */
  protected function installApexTheme(): void {
    \Drupal::service('module_installer')
      ->install($this->apexThemeModuleDependencies());
    // The module installer rebuilt the container.
    $this->container = \Drupal::getContainer();

    $this->container->get('theme_installer')->install(['apex_theme']);
    $this->config('system.theme')->set('default', 'apex_theme')->save();
    $this->rebuildAll();
  }

  /**
   * Reads the modules apex_theme declares as dependencies.
   *
   * @return list<string>
   *   Module machine names, in the order the theme declares them.
   */
  protected function apexThemeModuleDependencies(): array {
    // getAllAvailableInfo(), not getExtensionInfo(): the latter only knows
    // *installed* extensions, and the whole point of this list is to get
    // apex_theme to the point where it can be installed at all.
    $all = \Drupal::service('extension.list.theme')->getAllAvailableInfo();
    $this->assertArrayHasKey('apex_theme', $all);

    $modules = [];
    foreach ($all['apex_theme']['dependencies'] ?? [] as $dependency) {
      $modules[] = Dependency::createFromString($dependency)->getName();
    }

    return $modules;
  }

}
