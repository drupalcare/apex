<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_search\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\apex\Traits\SettingsSchemaRosterTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The settings validate, and apex_search's optional config knows its place.
 *
 * The soft dependency is the design: the module declares no `search_api`
 * dependency, and the server, index and view live in `config/optional` so
 * `ConfigInstaller::installOptionalConfig()` imports them only when their
 * dependencies are met (it unsets what fails `validateDependencies()`). So
 * installing on a site without Search API must succeed quietly.
 *
 * This installs with Search API absent, the case nobody would notice breaking:
 * where it is present, a hard and a soft dependency behave identically.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_search')]
#[RunTestsInSeparateProcesses]
final class ApexSearchConfigSchemaTest extends KernelTestBase {

  use SettingsSchemaRosterTrait;

  /**
   * {@inheritdoc}
   *
   * `search_api` is deliberately absent: adding it would import the optional
   * config and never exercise the absent-companion path.
   *
   * @var list<string>
   */
  protected static $modules = [
    'system',
    'apex',
    'apex_theme_settings',
    'apex_search',
  ];

  /**
   * The advertised roster equals the schema's, and every key saves.
   *
   * Delegated to the shared trait, which reads the roster from the feature
   * provider, not the schema file it guards: an expectation read from the file
   * under test moves with it and stops detecting deletions.
   */
  public function testTheSchemaRosterMatchesTheFeatureProvider(): void {
    $this->assertSchemaRosterMatchesFeatureProvider('apex_search');
  }

  /**
   * Installing without Search API succeeds and imports nothing that needs it.
   *
   * The negative half of the soft dependency.
   *
   * A hard `search_api` dependency in the info.yml would NOT fail this test:
   * KernelTestBase installs the modules it is given without enforcing
   * info.yml dependencies. That guarantee lives in
   * `CoreSearchDecouplingDriftTest::testApexSearchDoesNotHardDependOnSearchApi`,
   * which reads the manifest. This proves the module installs with Search API
   * absent and core skips every optional object that needs it.
   */
  public function testItInstallsWithoutSearchApiAndSkipsWhatNeedsIt(): void {
    $this->assertFalse(
      $this->container->get('module_handler')->moduleExists('search_api'),
      'Control: this test is only meaningful with Search API absent. If it is '
      . 'installed here, the soft-dependency path is not being exercised.',
    );

    $this->assertTrue(
      $this->container->get('module_handler')->moduleExists('apex_search'),
      'apex_search failed to install with Search API absent, which is the '
      . 'case its whole soft-dependency design exists to support.',
    );

    // The three optional objects name search_api in their dependencies, so
    // core must have skipped every one of them.
    foreach ([
      'search_api.server.apex_search_db',
      'search_api.index.apex_search_content',
      'views.view.apex_search',
    ] as $name) {
      $this->assertTrue(
        $this->config($name)->isNew(),
        sprintf(
          'Optional config "%s" was imported even though Search API is '
          . 'absent. Either it no longer declares the dependency that gates '
          . 'it, or it moved out of config/optional -- both turn a soft '
          . 'companion into a hard one.',
          $name,
        ),
      );
    }
  }

  /**
   * With no view installed, the module reports no search path.
   *
   * The search box asks `searchPath()` where to send people; without Search
   * API the answer is nowhere.
   */
  public function testThereIsNoSearchPathWithoutTheView(): void {
    $detector = $this->container->get('apex_search.engine_detector');

    $this->assertFalse(
      $detector->isActive(),
      'The engine reports itself active with Search API absent.',
    );
    $this->assertNull(
      $detector->searchPath(),
      'A path was returned with no view installed, so the search box would '
      . 'redirect visitors to a route that does not exist.',
    );
  }

}
