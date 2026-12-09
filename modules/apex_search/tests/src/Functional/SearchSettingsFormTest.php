<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_search\Functional;

use Drupal\apex_search\ApexSearchDefaults;
use Drupal\apex_search\Feature\ApexSearchFeatureProvider;
use Drupal\Tests\apex\Functional\ApexThemeBrowserTestBase;
use Drupal\Tests\apex_search\Traits\ApexSearchFixtureTrait;
use Drupal\Tests\apex_search\Traits\SearchApiEngineFixtureTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The form half: the assembled theme-settings form and the toggle reset.
 *
 * `GatedSettingsResetTest` calls `resetGatedSettingsSubmit()` directly, so it
 * proves nothing about Form API running it; this class posts the form.
 *
 * Every assertion depends on the engine being real: `isActive()` gates the
 * whole accordion, so ::setUp() calls ::assertSearchEngineActive() (the trait
 * asserts rather than skips; see its docblock).
 *
 * Not covered: `#states` is client-side, so hiding the facet fields is a
 * FunctionalJavascript question. What matters without JS (hidden inputs still
 * POST and are reset, not skipped) is measured by
 * ::testUntickingTheFacetsToggleRestoresTheGatedDefaults().
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_search')]
#[RunTestsInSeparateProcesses]
final class SearchSettingsFormTest extends ApexThemeBrowserTestBase {

  use ApexSearchFixtureTrait;
  use SearchApiEngineFixtureTrait;

  /**
   * {@inheritdoc}
   *
   * `search_api_db` is required: the shipped server declares that backend, so
   * without it core's optional-config dependency check skips the server and
   * its index (see SearchApiEngineFixtureTrait).
   *
   * @var list<string>
   */
  protected static $modules = [
    'apex_search',
    'search_api',
    'search_api_db',
    'node',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->assertSearchEngineActive();
  }

  /**
   * Every declared setting is reachable on the assembled form.
   *
   * A drift assertion too: the feature provider's key list (used by the parent
   * registry and uninstall cleanup) and the subscriber declare the same six
   * independently. ::fieldExists() is used, not ::pageTextContains(), since
   * page text can come from an unrelated element.
   */
  public function testEveryDeclaredSettingHasAReachableField(): void {
    $this->loginAsSearchThemeAdmin();
    $assert = $this->assertSession();
    $assert->statusCodeEquals(200);

    $keys = (new ApexSearchFeatureProvider())->getSettingsKeys();
    self::assertCount(6, $keys);
    foreach ($keys as $key) {
      $assert->fieldExists($key);
    }
  }

  /**
   * The accordion and its three vertical tabs are assembled.
   *
   * The `#default_tab` id is asserted in the served HTML, not the render
   * array: core derives an undeclared `#id` through `Html::getUniqueId()` in
   * an order that depends on enabled sub-modules, and a pointer to a derived
   * id silently falls back to pane 0.
   */
  public function testTheAccordionAndItsThreeTabsAreAssembled(): void {
    $this->loginAsSearchThemeAdmin();
    $assert = $this->assertSession();

    $assert->pageTextContains('Search Presentation');
    $assert->pageTextContains('Results');
    $assert->pageTextContains('Empty state');
    $assert->pageTextContains('Facets');

    $assert->elementExists('css', '#apex-search-tab-results');
    $assert->elementAttributeContains(
      'css',
      'input[name="search_tabs__active_tab"]',
      'value',
      'apex-search-tab-results',
    );
  }

  /**
   * The form shows the stored values, not this module's constants.
   *
   * Constants agree with the install preset, so a form ignoring storage would
   * look right on a stock install; storing the non-default of each separates
   * "reads the constant" from "reads the site".
   */
  public function testTheFormShowsTheStoredValuesRatherThanTheConstants(): void {
    $this->setSearchSettings([
      ['search__summary_on', FALSE],
      ['search__highlight_on', FALSE],
      ['search__empty_suggestions', FALSE],
      ['search__facets_on', TRUE],
      ['search__facet_style', 'dropdown'],
      ['search__facet_counts', FALSE],
    ]);
    $this->loginAsSearchThemeAdmin();
    $assert = $this->assertSession();

    $assert->checkboxNotChecked('search__summary_on');
    $assert->checkboxNotChecked('search__highlight_on');
    $assert->checkboxNotChecked('search__empty_suggestions');
    $assert->checkboxChecked('search__facets_on');
    $assert->checkboxNotChecked('search__facet_counts');
    $assert->fieldValueEquals('search__facet_style', 'dropdown');
  }

  /**
   * A real submit stores what was posted.
   *
   * The precondition for the reset test below.
   */
  public function testARealSubmitStoresThePostedValues(): void {
    $this->loginAsSearchThemeAdmin();

    $this->submitSearchSettingsForm([
      'search__summary_on' => FALSE,
      'search__facets_on' => TRUE,
      'search__facet_style' => 'list',
    ]);

    self::assertFalse((bool) $this->storedSearchSetting('search__summary_on'));
    self::assertTrue((bool) $this->storedSearchSetting('search__facets_on'));
    self::assertSame('list', $this->storedSearchSetting('search__facet_style'));
  }

  /**
   * The toggle reset, through Form API rather than the handler.
   *
   * Core's ThemeSettingsForm writes every posted value and a `#states`-hidden
   * input still posts, so without the handler the gated values survive their
   * toggle. The toggle must be off (or a failed submit would satisfy the
   * reset) and each gated value must equal its ApexSearchDefaults constant.
   */
  public function testUntickingTheFacetsToggleRestoresTheGatedDefaults(): void {
    $this->setSearchSettings([
      ['search__facets_on', TRUE],
      ['search__facet_style', 'dropdown'],
      ['search__facet_counts', FALSE],
    ]);
    $this->loginAsSearchThemeAdmin();

    // Post the gated values unchanged; the handler must override them.
    $this->submitSearchSettingsForm([
      'search__facets_on' => FALSE,
      'search__facet_style' => 'dropdown',
      'search__facet_counts' => FALSE,
    ]);

    self::assertFalse(
      (bool) $this->storedSearchSetting('search__facets_on'),
      'The toggle itself must record what the builder chose.',
    );
    self::assertSame(
      ApexSearchDefaults::FACET_STYLE,
      $this->storedSearchSetting('search__facet_style'),
      'The gated style must return to its default, not survive its toggle.',
    );
    self::assertSame(
      ApexSearchDefaults::FACET_COUNTS,
      (bool) $this->storedSearchSetting('search__facet_counts'),
      'The gated counts flag must return to its default.',
    );
  }

  /**
   * Leaving the toggle ON must not touch the values it gates.
   *
   * The negative half of the reset: a handler resetting unconditionally would
   * pass the test above.
   */
  public function testLeavingTheFacetsToggleOnPreservesTheGatedValues(): void {
    $this->loginAsSearchThemeAdmin();

    $this->submitSearchSettingsForm([
      'search__facets_on' => TRUE,
      'search__facet_style' => 'dropdown',
      'search__facet_counts' => FALSE,
    ]);

    self::assertSame(
      'dropdown',
      $this->storedSearchSetting('search__facet_style'),
    );
    self::assertFalse(
      (bool) $this->storedSearchSetting('search__facet_counts'),
    );
  }

  /**
   * With no usable index the section says so instead of offering the controls.
   *
   * The subscriber returns early after creating the accordion, so the failure
   * mode is a section missing all six fields; the message is asserted along
   * with the fields' absence.
   */
  public function testWithNoUsableIndexTheSectionExplainsItselfAndOffersNoFields(): void {
    $this->disableSearchEngine();
    $this->loginAsSearchThemeAdmin();
    $assert = $this->assertSession();

    $assert->pageTextContains('no Search API index is enabled yet');
    foreach ((new ApexSearchFeatureProvider())->getSettingsKeys() as $key) {
      $assert->fieldNotExists($key);
    }
  }

  /**
   * Saving the form with no usable index stores no `unavailable` key.
   *
   * The explanation is display only. As an `item` element it took input
   * (Item.php: `#input` TRUE), so core's ThemeSettingsForm saved its value
   * into apex_theme.settings under a key no schema declares.
   */
  public function testSavingWithNoUsableIndexStoresNoMessageKey(): void {
    $this->disableSearchEngine();
    $this->loginAsSearchThemeAdmin();
    $assert = $this->assertSession();
    // Control: the message is on the form being saved.
    $assert->pageTextContains('no Search API index is enabled yet');

    $this->submitForm([], 'Save configuration');
    // Control: a save that failed validation would store nothing either.
    $assert->pageTextContains('The configuration options have been saved.');

    $factory = $this->container->get('config.factory');
    $factory->reset('apex_theme.settings');
    self::assertArrayNotHasKey(
      'unavailable',
      $factory->get('apex_theme.settings')->getRawData(),
    );
    // The message still renders after the save.
    $assert->pageTextContains('no Search API index is enabled yet');
  }

}
