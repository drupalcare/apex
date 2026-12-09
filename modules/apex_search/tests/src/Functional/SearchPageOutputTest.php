<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_search\Functional;

use Drupal\Tests\apex\Functional\ApexThemeBrowserTestBase;
use Drupal\Tests\apex_search\Traits\ApexSearchFixtureTrait;
use Drupal\Tests\apex_search\Traits\SearchApiEngineFixtureTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The output half: stored settings must arrive in the served HTML.
 *
 * A unit test over a constant and a schema line cannot show that a value in
 * `apex_theme.settings` reaches the page.
 *
 * The classes are on `<body>` (`html.html.twig` prints `attributes` there);
 * asserting against the whole response would match the class name in the
 * stylesheet URL. Only non-default states emit a class (except the facet
 * style), so the default-state test asserts absence.
 *
 * The non-APEX negative control is here because this is where a module hook
 * writes into every theme's output; a guard is proved by the case it excludes.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_search')]
#[RunTestsInSeparateProcesses]
final class SearchPageOutputTest extends ApexThemeBrowserTestBase {

  use ApexSearchFixtureTrait;
  use SearchApiEngineFixtureTrait;

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = [
    'apex_search',
    'search_api',
    'search_api_db',
    'node',
    // Explicit: the shipped search page is a view, and without `views` core
    // skips `views.view.apex_search` as optional config, yielding a 404.
    'views',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->assertSearchEngineActive();
  }

  /**
   * Each non-default setting reaches the served markup as its own class.
   *
   * The five booleans are set together: the chain is one hook and one render.
   */
  public function testTheStoredSettingsBecomeBodyClasses(): void {
    $this->setSearchSettings([
      ['search__summary_on', FALSE],
      ['search__highlight_on', FALSE],
      ['search__empty_suggestions', FALSE],
      ['search__facets_on', FALSE],
      ['search__facet_counts', FALSE],
      ['search__facet_style', 'list'],
    ]);
    $this->drupalGet('<front>');

    $classes = $this->bodyClasses();
    self::assertStringContainsString('apex-search--summary-off', $classes);
    self::assertStringContainsString('apex-search--highlight-off', $classes);
    self::assertStringContainsString('apex-search--empty-plain', $classes);
    self::assertStringContainsString('apex-search--facets-off', $classes);
    self::assertStringContainsString(
      'apex-search--facet-counts-off',
      $classes,
    );
    self::assertStringContainsString(
      'apex-search--facet-style-list',
      $classes,
    );
  }

  /**
   * A stock install emits the style class and nothing else.
   *
   * Control for the test above: a hook emitting all six classes would pass it.
   */
  public function testAStockInstallEmitsOnlyTheFacetStyleClass(): void {
    $this->drupalGet('<front>');

    $classes = $this->bodyClasses();
    self::assertStringContainsString(
      'apex-search--facet-style-chips',
      $classes,
    );
    self::assertStringNotContainsString('apex-search--summary-off', $classes);
    self::assertStringNotContainsString('apex-search--highlight-off', $classes);
    self::assertStringNotContainsString('apex-search--empty-plain', $classes);
    self::assertStringNotContainsString('apex-search--facets-off', $classes);
    self::assertStringNotContainsString(
      'apex-search--facet-counts-off',
      $classes,
    );
  }

  /**
   * An out-of-enum facet style falls back instead of reaching a class name.
   *
   * The stored value is interpolated into a CSS class (a trust boundary), so
   * a hand-edited config or `drush cset` outside the roster must degrade to
   * the default.
   */
  public function testAnUnknownFacetStyleFallsBackToTheDefault(): void {
    $this->setSearchSettings([['search__facet_style', 'carousel']]);
    $this->drupalGet('<front>');

    $classes = $this->bodyClasses();
    self::assertStringContainsString(
      'apex-search--facet-style-chips',
      $classes,
    );
    self::assertStringNotContainsString('carousel', $classes);
  }

  /**
   * The stylesheet loads on the search page and on no other page.
   *
   * The control is the front page: both routes are fetched under the same
   * site, theme and engine, so only the page differs. A test of the search
   * route alone would pass on an every-page attach.
   */
  public function testTheStylesheetLoadsOnTheSearchPageAndNowhereElse(): void {
    $this->drupalGet('search');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->responseContains('search-presentation.css');

    $this->drupalGet('<front>');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->responseNotContains('search-presentation.css');
  }

  /**
   * The engine guard still holds: no engine, no stylesheet on the search page.
   *
   * With every index disabled the module must not leave a stylesheet behind
   * for a page that stopped existing.
   */
  public function testTheStylesheetFollowsTheEngineGuard(): void {
    $this->drupalGet('search');
    $this->assertSession()->responseContains('search-presentation.css');

    $this->disableSearchEngine();
    $this->drupalGet('search');
    $this->assertSession()->responseNotContains('search-presentation.css');
  }

  /**
   * With no usable index the hook writes no class at all.
   *
   * The same guard on the other hook; the two are written in two methods.
   */
  public function testWithNoUsableIndexNoSearchClassIsWritten(): void {
    $this->setSearchSettings([['search__summary_on', FALSE]]);
    $this->disableSearchEngine();
    $this->drupalGet('<front>');

    self::assertStringNotContainsString(
      'apex-search--',
      $this->bodyClasses(),
    );
  }

  /**
   * A non-APEX theme receives none of this module's output.
   *
   * A module hook runs for every theme; `isApexTheme()` alone keeps these
   * classes and this stylesheet off Gin, Claro and the rest.
   */
  public function testANonApexThemeGetsNeitherTheClassesNorTheStylesheet(): void {
    $this->setSearchSettings([['search__summary_on', FALSE]]);

    $this->config('system.theme')->set('default', 'stark')->save();
    $this->rebuildAll();
    $this->drupalGet('<front>');

    self::assertStringNotContainsString(
      'apex-search--',
      $this->bodyClasses(),
    );

    // The stylesheet half is checked on the search page: the front page has
    // none under any theme, so absence there would be trivially true.
    $this->drupalGet('search');
    $this->assertSession()->responseNotContains('search-presentation.css');
  }

}
