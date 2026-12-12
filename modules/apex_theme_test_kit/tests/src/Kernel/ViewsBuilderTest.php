<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_theme_test_kit\Kernel;

use Drupal\apex_theme_test_kit\Service\Fixture\ViewsBuilderInterface;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Guards the views fixture, and the scenarios that live only inside it.
 *
 * Three properties are graded because none can be seen from outside once the
 * views exist, and each removes a scenario when it drifts:
 *
 *   the sticky header stays switched ON, because a table without it cannot
 *   reveal a sticky-header z-index or background bug;
 *
 *   every view keeps a no-results area, the least-themed part of Views output;
 *
 *   the exposed form offers more than one widget shape (`langcode` renders
 *   nothing on a monolingual site, leaving two text inputs and no select).
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_theme_test_kit')]
#[RunTestsInSeparateProcesses]
final class ViewsBuilderTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'node',
    'text',
    'options',
    'link',
    'datetime',
    'image',
    'file',
    'taxonomy',
    'filter',
    'views',
    // better_exposed_filters is not here: it is optional contrib, and naming
    // it in $modules makes KernelTestBase throw "Unavailable module" for the
    // whole class. requireBetterExposedFilters() below enables it per test
    // where the site has it and skips loudly where not.
    'apex_theme_test_kit',
  ];

  /**
   * The builder under test.
   */
  private ViewsBuilderInterface $builder;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installConfig(['field', 'node', 'filter']);

    $this->builder = $this->container->get(ViewsBuilderInterface::class);
  }

  /**
   * The views build, and a second run adds nothing.
   */
  public function testTheViewsBuildAndAreIdempotent(): void {
    $first = $this->builder->buildViews();
    $this->assertNotEmpty(
      $first['created'],
      'No views were created, so every assertion below would grade nothing.'
    );

    $second = $this->builder->buildViews();
    $this->assertSame(
      [],
      $second['created'],
      'A second run created views again. `tk:build` is documented as safe to '
      . 're-run and the sweep workflow depends on it.'
    );
    $this->assertSame(
      $first['created'],
      $second['existing'],
      'The second run did not recognize the views the first run created.'
    );
  }

  /**
   * Better Exposed Filters is optional, and its absence is reported.
   *
   * A hard dependency would stop the kit installing on the many sites that do
   * not use BEF. The cost of that choice is that the scenario can vanish
   * silently, so the skip has to carry a reason.
   */
  public function testBetterExposedFiltersIsOptionalAndItsAbsenceIsExplained(): void {
    $result = $this->builder->buildViews();

    $moduleHandler = $this->container->get('module_handler');
    if ($moduleHandler->moduleExists('better_exposed_filters')) {
      $this->assertContains('tk_bef', $result['created']);
      return;
    }

    $this->assertArrayHasKey(
      'tk_bef',
      $result['skipped'],
      'Better Exposed Filters is not installed, so the BEF view must be '
      . 'skipped rather than half-built.'
    );
    $this->assertNotEmpty(
      $result['skipped']['tk_bef'],
      'The skip carried no reason. An unexplained skip is indistinguishable '
      . 'from a bug.'
    );
  }

  /**
   * The table view keeps its sticky header switched on.
   */
  public function testTheTableViewKeepsItsStickyHeader(): void {
    $this->builder->buildViews();

    $view = $this->container->get('entity_type.manager')
      ->getStorage('view')
      ->load('tk_table');
    $this->assertNotNull($view, 'The table view was not created.');

    $options = $view->get('display')['default']['display_options']['style'];
    $this->assertSame('table', $options['type']);
    $this->assertTrue(
      (bool) ($options['options']['sticky'] ?? FALSE),
      'The sticky header was switched off. A plain table cannot reveal a '
      . 'sticky-header z-index or background bug, which is the only reason '
      . 'this view exists rather than reusing tk_list.'
    );
  }

  /**
   * Every view keeps a no-results area.
   */
  public function testEveryViewKeepsNoResultsArea(): void {
    $this->builder->buildViews();

    $storage = $this->container->get('entity_type.manager')
      ->getStorage('view');
    foreach (array_keys($this->builder->paths()) as $id) {
      $view = $storage->load($id);
      if ($view === NULL) {
        // Legitimately skipped, for example BEF on a site without it.
        continue;
      }
      $empty = $view->get('display')['default']['display_options']['empty']
        ?? [];
      $this->assertNotEmpty($empty, sprintf(
        'View "%s" has no no-results area.\n\nIt is the least-themed part of '
        . 'Views output: a site runs for years without anyone seeing it, then '
        . 'a filter combination returns nothing and the page has no styling '
        . 'at all.',
        $id
      ));
    }
  }

  /**
   * Enables Better Exposed Filters, or skips with the reason.
   *
   * The skip message names what stopped being graded, since a silent skip and
   * a passing assertion look identical in a green run.
   */
  private function requireBetterExposedFilters(): void {
    $available = $this->container->get('extension.list.module')
      ->exists('better_exposed_filters');

    if (!$available) {
      $this->markTestSkipped(
        'better_exposed_filters is not present in this checkout, so the BEF '
        . 'drift this test exists to catch is NOT being graded here. It runs '
        . 'on any site that has the module; install it to grade it.'
      );
    }

    $this->enableModules(['better_exposed_filters']);

    // enableModules() rebuilds the container, so the builder built in setUp()
    // still holds the old module handler, which does not list BEF. Fetch it
    // again from the new container.
    $this->builder = $this->container->get(ViewsBuilderInterface::class);
  }

  /**
   * Every filter BEF is configured for is actually exposed.
   *
   * A BEF config key naming a filter that is not exposed warns nowhere in
   * Drupal or BEF; BEF then converts nothing and /tk/bef renders the same
   * widgets as /tk/filters. This assertion makes that loud.
   */
  public function testBefTargetsFiltersThatAreActuallyExposed(): void {
    $this->requireBetterExposedFilters();
    $this->builder->buildViews();

    $view = $this->container->get('entity_type.manager')
      ->getStorage('view')
      ->load('tk_bef');
    // requireBetterExposedFilters() above established the module is
    // installed, so this runs wherever it can.
    $this->assertNotNull(
      $view,
      'The BEF view is missing even though better_exposed_filters is installed '
      . 'for this test.'
    );

    $options = $view->get('display')['default']['display_options'];
    $configured = array_keys($options['exposed_form']['options']['bef']['filter'] ?? []);
    $this->assertNotEmpty(
      $configured,
      'The BEF view configures no filters at all, so it is indistinguishable '
      . 'from the plain exposed-filter view.'
    );

    $exposed = array_keys(array_filter(
      $options['filters'],
      static fn(array $filter): bool => ($filter['exposed'] ?? FALSE) === TRUE
    ));

    foreach ($configured as $name) {
      $this->assertContains($name, $exposed, sprintf(
        'BEF is configured for filter "%s", which is NOT exposed.\n\n'
        . 'BEF then converts nothing and the page still returns HTTP 200, so '
        . 'the scenario disappears without any error anywhere. Exposed '
        . 'filters are: %s',
        $name,
        implode(', ', $exposed)
      ));
    }

    // One BEF widget proves only that BEF is installed; the view needs
    // several different widgets, which a theme styles differently.
    $plugins = array_unique(array_map(
      static fn(array $config): string => $config['plugin_id'] ?? '',
      $options['exposed_form']['options']['bef']['filter']
    ));
    $this->assertGreaterThanOrEqual(2, count($plugins), sprintf(
      'Only one BEF widget type (%s) is configured. That proves BEF is '
      . 'installed and nothing else.',
      implode(', ', $plugins)
    ));
  }

  /**
   * The exposed filter view offers more than one widget shape.
   */
  public function testTheExposedFormOffersMoreThanOneWidgetShape(): void {
    $this->builder->buildViews();

    $view = $this->container->get('entity_type.manager')
      ->getStorage('view')
      ->load('tk_filters');
    $this->assertNotNull($view, 'The exposed-filter view was not created.');

    $filters = $view->get('display')['default']['display_options']['filters'];
    $exposed = array_filter(
      $filters,
      static fn(array $filter): bool => ($filter['exposed'] ?? FALSE) === TRUE
    );

    $this->assertGreaterThanOrEqual(3, count($exposed), sprintf(
      'Only %d exposed filter(s). The point of this view is several WIDGET '
      . 'SHAPES on one form -- a text input, a select and a boolean -- '
      . 'because a theme styles each differently.',
      count($exposed)
    ));

    $plugins = array_map(
      static fn(array $filter): string => $filter['plugin_id'] ?? '',
      $exposed
    );
    $this->assertContains('string', $plugins, 'No text filter is exposed.');
    $this->assertContains('bundle', $plugins, 'No select filter is exposed.');
    $this->assertContains(
      'boolean',
      $plugins,
      'No boolean filter is exposed. Themes most often leave this one looking '
      . 'like an unstyled native select.'
    );
  }

}
