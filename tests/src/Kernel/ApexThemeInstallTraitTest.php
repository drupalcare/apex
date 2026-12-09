<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\apex\Traits\ApexThemeInstallTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Guards the browser-test fixture that installs apex_theme.
 *
 * ApexThemeInstallTrait derives the modules it installs from apex_theme's own
 * info.yml rather than re-declaring them, so this test is the cheap headless
 * check that the derivation still yields installable module names. Without it,
 * a malformed or renamed theme dependency would only surface as an
 * UnmetDependenciesException deep inside a WebDriver run.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex')]
#[RunTestsInSeparateProcesses]
final class ApexThemeInstallTraitTest extends KernelTestBase {

  use ApexThemeInstallTrait;

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['system'];

  /**
   * The derived list is every module apex_theme declares, and only modules.
   */
  public function testDerivedDependenciesAreInstallableModules(): void {
    $this->skipUnlessApexThemeAvailable();
    $modules = $this->apexThemeModuleDependencies();

    // The theme cannot render without APEX, so an empty list is always a bug
    // in the derivation rather than a legitimate state of the theme.
    $this->assertNotEmpty($modules);
    $this->assertContains('apex', $modules);

    $available = \Drupal::service('extension.list.module')->getAllAvailableInfo();
    foreach ($modules as $module) {
      // A `project:module` form would leave the project prefix in the name and
      // make the install call fail; Dependency::createFromString strips it.
      $this->assertStringNotContainsString(':', $module);
      $this->assertArrayHasKey(
        $module,
        $available,
        sprintf('apex_theme depends on the module %s, which exists.', $module),
      );
    }
  }

}
