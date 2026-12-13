<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Kernel;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\DataProvider;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Drupal\Tests\apex\Traits\SettingsSchemaRosterTrait;

/**
 * Every sub-module's schema and feature provider name the same settings keys.
 *
 * `SettingsSchemaRosterTrait` is the guard, but applying it is opt-in, and a
 * module that never calls the assertion is indistinguishable from one that
 * passes it. Drift hides settings keys from the Feature Registry: nothing
 * breaks on a running site, but anything that asks the registry what a module
 * owns (the settings-ownership validator, the orphan cleaner, any AI tool
 * built on `ApexFeatureRegistry::getAll()`) is told those keys do not exist.
 *
 * This test derives its module list from the filesystem, so a sub-module
 * added tomorrow is covered the day it lands.
 *
 * @group apex
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[RunTestsInSeparateProcesses]
#[Group('apex')]
final class FeatureRosterCoverageTest extends KernelTestBase {

  use SettingsSchemaRosterTrait;

  /**
   * {@inheritdoc}
   *
   * Modules are enabled per-test rather than here: enabling all thirty-nine
   * at once costs a full container rebuild for every test method, and each
   * assertion only needs its own module.
   *
   * @var list<string>
   */
  protected static $modules = ['system', 'user', 'apex'];

  /**
   * Every sub-module that ships both a feature provider and a schema.
   *
   * @return \Generator<string, array{string}>
   *   Module machine name => [module machine name].
   */
  public static function moduleProvider(): \Generator {
    $root = dirname(__DIR__, 3) . '/modules';
    $found = 0;

    foreach (new \DirectoryIterator($root) as $dir) {
      if ($dir->isDot() || !$dir->isDir()) {
        continue;
      }

      $module = $dir->getFilename();
      $path = $dir->getPathname();

      // Both halves must exist for the comparison to mean anything: a module
      // with no schema has nothing to drift from, and one with no provider
      // has nothing to drift to.
      $hasSchema = file_exists($path . '/config/schema/' . $module . '.schema.yml');
      $hasProvider = glob($path . '/src/Feature/*FeatureProvider.php') !== [];

      if ($hasSchema && $hasProvider !== FALSE && $hasProvider) {
        $found++;
        yield $module => [$module];
      }
    }

    // The control, and it is not decoration. A provider that yielded nothing
    // makes this whole test pass in zero assertions — the exact failure this
    // class was written to correct, reappearing one level up.
    if ($found < 20) {
      throw new \RuntimeException(
        'Only ' . $found . ' modules discovered under ' . $root
        . '; the scan is broken, not the modules.',
      );
    }
  }

  /**
   * The schema roster and the advertised roster agree.
   *
   * Which assertion applies is decided by the SCHEMA, not by a hand-kept list
   * of exceptions: a module declaring an `*.theme_settings` object must match
   * it key for key, and a module declaring none must advertise nothing. Both
   * directions are failures, and a hardcoded exception list would have gone
   * stale the first time a module changed where it stores its settings.
   *
   * @param string $module
   *   The sub-module to check.
   */
  #[DataProvider('moduleProvider')]
  public function testRostersAgree(string $module): void {
    // A sub-module whose contrib dependency is not in this codebase cannot be
    // enabled (apex_patterns needs paragraphs_bundles_apex); say so instead of
    // erroring. Decided by the filesystem, not by a hand-kept list.
    $modules = $this->container->get('extension.list.module');
    foreach ($this->dependenciesOf($module) as $dependency) {
      if (!$modules->exists($dependency)) {
        $this->markTestSkipped($module . ' needs ' . $dependency . ', which is not in this codebase.');
      }
    }

    $this->enableModules([...$this->dependenciesOf($module), $module]);

    if ($this->declaresThemeSettings($module)) {
      $this->assertSchemaRosterMatchesFeatureProvider($module);

      return;
    }

    $this->assertHasNoThemeSettings($module);
  }

  /**
   * Every module the given sub-module needs, transitively, as machine names.
   *
   * `enableModules()` does NOT resolve dependencies: it registers exactly
   * what it is handed, and the container then fails to compile on the first
   * service that references a missing one, with an exception that names a
   * service rather than the missing module. Core already resolves the whole
   * dependency graph: `Extension::$requires` is the transitive closure that
   * `ModuleHandler::buildModuleDependencies()` builds, so a dependency of a
   * dependency (`paragraphs_bundles` needing `filter`) is included.
   *
   * @param string $module
   *   The sub-module's machine name.
   *
   * @return list<string>
   *   Machine names, core modules included.
   */
  private function dependenciesOf(string $module): array {
    $extension = $this->container->get('extension.list.module')->get($module);

    return array_keys($extension->requires);
  }

  /**
   * Whether the module's schema declares a theme-settings object.
   *
   * @param string $module
   *   The sub-module's machine name.
   *
   * @return bool
   *   TRUE when an `*.theme_settings` object is declared.
   */
  private function declaresThemeSettings(string $module): bool {
    $file = dirname(__DIR__, 3) . '/modules/' . $module
      . '/config/schema/' . $module . '.schema.yml';

    $text = (string) file_get_contents($file);

    return str_contains($text, '.theme_settings:')
      || str_contains($text, 'apex_theme.settings:');
  }

}
