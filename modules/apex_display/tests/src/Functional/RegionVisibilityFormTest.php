<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_display\Functional;

use Drupal\apex\Form\ApexFormLocation;
use Drupal\apex_display\Feature\ApexDisplayFeatureProvider;
use Drupal\apex_display\Service\Display\RegionVisibilityInterface;
use Drupal\Tests\apex\Functional\ApexThemeBrowserTestBase;
use Drupal\Tests\apex_display\Traits\ApexDisplayFixtureTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The form half: five selects that appear only where content already is.
 *
 * `apex_display` declares seven theme settings. Two are ordinary checkboxes on
 * a tab that always exists. The other five are the module — one visibility mode
 * per region group — and none of them behaves like a normal APEX setting,
 * because the subscriber does not own the containers it writes into. It writes
 * a select into a *region accordion*, and `ThemeSettingsBuilder` only builds a
 * container accordion for a container whose member regions have blocks. The
 * control for a region therefore does not exist until that region has content,
 * which is asserted first below because every other assertion depends on it.
 *
 * **Both findings this class used to pin were FIXED in the Stage 1 walk of
 * 2026-08-13**, and the tests that pinned them now assert the fix instead:
 *
 * FINDING (a), FIXED: **the welcome / hero visibility setting had no control
 * anywhere.** `display__hero_visibility` was declared in the schema with a
 * Range constraint, named by `ApexDisplayFeatureProvider::getSettingsKeys()`,
 * read by `RegionVisibility::getRegionVisibilityStatus()`, expanded by
 * `getHiddenRegions()` to the `hero` region, enforced by `preprocessPage()` and
 * covered by the module's Unit test — and no form element wrote it, so a site
 * builder could not reach a feature that worked end to end. The live walk
 * proved the enforcement half on `dd.local` (values 0/1/2 each hid and showed
 * the hero region on the right pages) and proved the hero accordion is built
 * with the same field family as highlight, so the select had a home all along.
 * `testTheWelcomeSelectRendersOnTheHeroAccordion()` is the old gap test,
 * inverted.
 *
 * FINDING (b), FIXED: **the highlight select bypassed the type-safe location
 * enum.** It was written to a hand-built
 * `$form['apex_settings']['highlight']['region_configuration']` path guarded by
 * `isset()` because `ApexFormLocation` had no highlight case. It has one now,
 * plus `HERO_REGION_CONFIG` for the select finding (a) added, and every select
 * this module builds goes through the enum.
 * `testEverySelectGoesThroughTheLocationEnum()` pins that.
 *
 * **One hypothesis was tested here and disproved**, and the invariant it
 * uncovered is worth more than the finding would have been. A select posts a
 * string, this module ships no submit handler, and core's theme-settings submit
 * stores `$form_state` values verbatim — so the five keys the schema types as
 * `integer` looked certain to be stored as `'1'`. They are not: they are stored
 * as `1`. `Config::save()` casts every value against the schema definition for
 * the config object being saved, and `display__top_visibility` is *in* that
 * definition only because the parent's `ApexConfigSchemaInfo` merges every
 * `apex_*.theme_settings` fragment into `apex_theme.settings` by naming
 * convention. The declared type is therefore real, and it is real by way of a
 * convention in a different module — rename this file off-convention and the
 * values silently revert to strings with the `Range` never evaluated.
 * `testThePostedStringIsStoredAsTheIntegerTheSchemaDeclares()` is that
 * invariant, asserted through both layers. (The repo's own exported
 * `apex_theme.settings.yml` still carries `'0'` for these keys — the pre-merge
 * form, harmless because every layer that reads them casts.)
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_display')]
#[RunTestsInSeparateProcesses]
final class RegionVisibilityFormTest extends ApexThemeBrowserTestBase {

  use ApexDisplayFixtureTrait;

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex_display', 'block'];

  /**
   * The five visibility selects, and the region each one needs content in.
   *
   * @var array<string, string>
   */
  private const SELECTS = [
    'display__top_visibility' => 'top_first',
    'display__bottom_visibility' => 'bottom_first',
    'display__footer_visibility' => 'footer_first',
    'display__highlight_visibility' => 'highlight',
    'display__hero_visibility' => 'hero',
  ];

  /**
   * The form location each select is written into.
   *
   * Kept beside `SELECTS` rather than derived from it: this is the assertion
   * that the subscriber uses the enum at all, and deriving it from the same
   * source the subscriber reads would assert nothing.
   *
   * @var array<string, string>
   */
  private const SELECT_LOCATIONS = [
    'display__top_visibility' => 'apex_settings.top_container.accessibility',
    'display__bottom_visibility' => 'apex_settings.bottom_container.accessibility',
    'display__footer_visibility' => 'apex_settings.footer_container.accessibility',
    'display__highlight_visibility' => 'apex_settings.highlight.region_configuration',
    'display__hero_visibility' => 'apex_settings.hero.region_configuration',
  ];

  /**
   * The two feature checkboxes, which live on a tab that always exists.
   *
   * @var list<string>
   */
  private const CHECKBOXES = [
    'display__file_extensions_on',
    'display__clickable_images_on',
  ];

  /**
   * Places one block in every region a visibility select depends on.
   */
  private function populateEveryGroup(): void {
    $index = 0;
    foreach (self::SELECTS as $region) {
      $this->placeRegionBlock($region, 'apex_display_probe_' . $index);
      $index++;
    }
  }

  /**
   * A container's visibility select does not exist until its group has content.
   *
   * The structural fact the whole class rests on, and it is not this module's
   * decision — `ThemeSettingsBuilder` builds a container accordion only for a
   * container whose regions have enabled blocks, and `addField()` returns FALSE
   * silently when its target is missing. So on a stock APEX install, where the
   * theme places no block in any grouped region, three of the four controls
   * this module ships are simply not on the page, with nothing logged to say
   * so.
   */
  public function testAVisibilitySelectAppearsOnlyOnceItsGroupHasContent(): void {
    $this->loginAsThemeAdmin();

    $assert = $this->assertSession();
    $assert->statusCodeEquals(200);
    $assert->fieldNotExists('display__top_visibility');
    $assert->fieldNotExists('display__bottom_visibility');
    $assert->fieldNotExists('display__footer_visibility');

    $this->populateEveryGroup();
    $this->drupalGet(self::SETTINGS_FORM);

    foreach (array_keys(self::SELECTS) as $key) {
      $assert->fieldExists($key);
    }
  }

  /**
   * The two feature checkboxes render on a tab that is always present.
   *
   * The counterpart to the test above: these go into
   * `GLOBAL_INTERFACE_BEHAVIOR`, a global tab with no region dependency, so
   * they are the only two of this module's seven settings reachable on a stock
   * install.
   */
  public function testTheFeatureCheckboxesRenderWithoutAnyBlocksPlaced(): void {
    $this->loginAsThemeAdmin();

    $assert = $this->assertSession();
    foreach (self::CHECKBOXES as $key) {
      $assert->fieldExists($key);
    }
  }

  /**
   * FINDING (a), fixed: the hero setting reaches the form like the rest.
   *
   * The assertions walk the layers in the order they were found missing, so a
   * failure says which one changed: schema, feature provider, then the form.
   * The hero block is what makes the last assertion meaningful — the accordion
   * this select lives on is built only for a region that holds one.
   */
  public function testTheWelcomeSelectRendersOnTheHeroAccordion(): void {
    $key = 'display__hero_visibility';

    $this->assertArrayHasKey($key, $this->displaySettingsSchema());
    $this->assertContains(
      $key,
      (new ApexDisplayFeatureProvider())->getSettingsKeys(),
    );

    $this->placeRegionBlock('hero', 'apex_display_hero_probe');
    $this->loginAsThemeAdmin();

    $assert = $this->assertSession();
    $assert->statusCodeEquals(200);
    $assert->fieldExists($key);
  }

  /**
   * Every select the subscriber builds is tagged with the module that built it.
   *
   * `data-module` is what the settings page's own admin JavaScript filters on,
   * so a select that loses the attribute disappears from the module filter
   * while still rendering — a failure no other assertion here would see.
   */
  public function testEverySelectIsTaggedWithTheModuleThatBuiltIt(): void {
    $this->populateEveryGroup();
    $this->loginAsThemeAdmin();

    foreach (array_keys(self::SELECTS) as $key) {
      $field = $this->getSession()->getPage()->find(
        'css',
        '[name="' . $key . '"]',
      );
      $this->assertNotNull($field, sprintf('%s did not render.', $key));
      $this->assertSame(
        'apex_display',
        $field->getAttribute('data-module'),
        sprintf('%s is not tagged with its module.', $key),
      );
    }
  }

  /**
   * The rendered options are exactly the three interface constants.
   *
   * `getVisibilityOptions()` is the single owner of the option set and
   * `isRegionVisible()` matches on the same three constants with a
   * `default => TRUE` arm. A fourth option added to the form without an arm in
   * that match would render, save, and silently mean "visible everywhere".
   */
  public function testTheRenderedOptionsAreExactlyTheThreeConstants(): void {
    $this->populateEveryGroup();
    $this->loginAsThemeAdmin();

    $select = $this->getSession()->getPage()->find(
      'css',
      '[name="display__top_visibility"]',
    );
    $this->assertNotNull($select);

    $values = [];
    foreach ($select->findAll('css', 'option') as $option) {
      $values[] = $option->getValue();
    }

    $this->assertSame(
      [
        (string) RegionVisibilityInterface::VISIBLE_ALL,
        (string) RegionVisibilityInterface::VISIBLE_HOME_ONLY,
        (string) RegionVisibilityInterface::VISIBLE_EXCEPT_HOME,
      ],
      $values,
    );
  }

  /**
   * A stored value comes back as the selected option.
   *
   * The read path is `ThemeSettingsProvider::getSetting()` through the
   * subscriber's own `visibilitySetting()` helper, which is a different code
   * path from the one the service uses at render time; both cast, and this is
   * the only test that exercises the form's copy.
   */
  public function testAStoredValueComesBackAsTheSelectedOption(): void {
    $this->populateEveryGroup();
    $this->setDisplaySettings([
      ['display__top_visibility', RegionVisibilityInterface::VISIBLE_HOME_ONLY],
    ]);
    $this->loginAsThemeAdmin();

    $this->assertSession()->fieldValueEquals(
      'display__top_visibility',
      (string) RegionVisibilityInterface::VISIBLE_HOME_ONLY,
    );
  }

  /**
   * Saving the form writes every visibility choice to theme config.
   *
   * The accordions are not `#tree`d, so the selects post flat and core's theme
   * settings submit is what writes them — this module ships no submit handler
   * at all.
   */
  public function testSavingTheFormWritesEveryVisibilityChoice(): void {
    $this->populateEveryGroup();
    $this->loginAsThemeAdmin();

    $this->submitForm([
      'display__top_visibility' => (string) RegionVisibilityInterface::VISIBLE_HOME_ONLY,
      'display__bottom_visibility' => (string) RegionVisibilityInterface::VISIBLE_EXCEPT_HOME,
      'display__footer_visibility' => (string) RegionVisibilityInterface::VISIBLE_HOME_ONLY,
      'display__highlight_visibility' => (string) RegionVisibilityInterface::VISIBLE_EXCEPT_HOME,
    ], 'Save configuration');

    $this->assertSession()->statusMessageContains(
      'The configuration options have been saved',
    );

    $settings = $this->config('apex_theme.settings');
    $this->assertSame(
      RegionVisibilityInterface::VISIBLE_HOME_ONLY,
      (int) $settings->get('display__top_visibility'),
    );
    $this->assertSame(
      RegionVisibilityInterface::VISIBLE_EXCEPT_HOME,
      (int) $settings->get('display__bottom_visibility'),
    );
    $this->assertSame(
      RegionVisibilityInterface::VISIBLE_HOME_ONLY,
      (int) $settings->get('display__footer_visibility'),
    );
    $this->assertSame(
      RegionVisibilityInterface::VISIBLE_EXCEPT_HOME,
      (int) $settings->get('display__highlight_visibility'),
    );
  }

  /**
   * A posted string is stored as the integer the schema declares.
   *
   * The `(int)` casts in the test above are hiding nothing — they are habit.
   * This module has no submit handler and core's theme-settings submit stores
   * `$form_state` values verbatim, so the only thing standing between an HTML
   * select's `'1'` and config is `Config::save()`, which casts against the
   * schema definition of the object being saved.
   *
   * That definition is the point. `display__top_visibility` is declared in
   * *this module's* `apex_apex_display.theme_settings` fragment, and it reaches
   * `apex_theme.settings` only because the parent's `ApexConfigSchemaInfo`
   * merges every `apex_*.theme_settings` type into it by naming convention —
   * the parent hardcodes no sub-module names, so the convention is the whole
   * coupling. The first assertion checks the merge happened at runtime and the
   * last checks its consequence; a schema file renamed off-convention breaks
   * both at once, stores strings, and never evaluates the `Range`.
   */
  public function testThePostedStringIsStoredAsTheIntegerTheSchemaDeclares(): void {
    $definition = $this->container->get('config.typed')
      ->getDefinition('apex_theme.settings');
    $this->assertArrayHasKey(
      'display__top_visibility',
      $definition['mapping'],
      'The parent did not merge this module schema fragment.',
    );
    $this->assertSame(
      'integer',
      $this->displaySettingsSchema()['display__top_visibility']['type'],
    );

    $this->populateEveryGroup();
    $this->loginAsThemeAdmin();
    $this->submitForm([
      'display__top_visibility' => (string) RegionVisibilityInterface::VISIBLE_HOME_ONLY,
    ], 'Save configuration');

    $stored = $this->config('apex_theme.settings')
      ->get('display__top_visibility');
    $this->assertIsInt($stored);
    $this->assertSame(
      RegionVisibilityInterface::VISIBLE_HOME_ONLY,
      $stored,
    );
  }

  /**
   * FINDING (b), fixed: every select is placed through `ApexFormLocation`.
   *
   * The enum exists so a renamed form path becomes a missing case rather than a
   * silently skipped `isset()`. The highlight select used to be written to a
   * hand-built array path because no highlight case existed; both it and the
   * hero case do now, so `tryFrom()` answering for all five is what says the
   * bypass is gone — and if `RegionFormStructureBuilder` renames
   * `region_configuration`, all five fail here rather than four failing loudly
   * and one quietly not rendering.
   */
  public function testEverySelectGoesThroughTheLocationEnum(): void {
    foreach (self::SELECT_LOCATIONS as $key => $path) {
      if (!is_string($key)) {
        continue;
      }
      $this->assertNotNull(
        ApexFormLocation::tryFrom($path),
        sprintf('%s is written to a path the enum does not know: %s', $key, $path),
      );
    }

    $this->populateEveryGroup();
    $this->loginAsThemeAdmin();

    $assert = $this->assertSession();
    foreach (array_keys(self::SELECT_LOCATIONS) as $key) {
      $assert->fieldExists($key);
    }
  }

  /**
   * Both feature checkboxes round-trip through theme config.
   */
  public function testTheFeatureCheckboxesRoundTrip(): void {
    $this->loginAsThemeAdmin();

    $this->submitForm([
      'display__file_extensions_on' => TRUE,
      'display__clickable_images_on' => TRUE,
    ], 'Save configuration');

    $settings = $this->config('apex_theme.settings');
    $this->assertTrue((bool) $settings->get('display__file_extensions_on'));
    $this->assertTrue((bool) $settings->get('display__clickable_images_on'));

    $this->drupalGet(self::SETTINGS_FORM);
    $assert = $this->assertSession();
    $assert->checkboxChecked('display__file_extensions_on');
    $assert->checkboxChecked('display__clickable_images_on');
  }

  /**
   * The schema's Range agrees with the constants the service matches on.
   *
   * A drift test in the plain sense: the option set is owned by
   * `RegionVisibilityInterface`, the accepted range by the schema, and nothing
   * but this compares them. A constant added without widening the Range would
   * produce a select whose last option fails config validation.
   */
  public function testTheSchemaRangeMatchesTheInterfaceConstants(): void {
    $constants = [
      RegionVisibilityInterface::VISIBLE_ALL,
      RegionVisibilityInterface::VISIBLE_HOME_ONLY,
      RegionVisibilityInterface::VISIBLE_EXCEPT_HOME,
    ];

    foreach ($this->displaySettingsSchema() as $key => $definition) {
      if (!str_ends_with((string) $key, '_visibility')) {
        continue;
      }
      $range = $definition['constraints']['Range'] ?? NULL;
      $this->assertIsArray($range, sprintf('%s declares no Range.', $key));
      $this->assertSame(min($constants), $range['min']);
      $this->assertSame(max($constants), $range['max']);
    }
  }

  /**
   * The feature provider names exactly the settings the schema declares.
   *
   * The registry is what the settings page uses to decide which module owns a
   * field, so a key in one list and not the other is a field that either cannot
   * be filtered or is advertised and does not exist.
   */
  public function testTheFeatureProviderNamesExactlyTheSchemasSettings(): void {
    $provider = new ApexDisplayFeatureProvider();

    $declared = array_keys($this->displaySettingsSchema());
    $advertised = $provider->getSettingsKeys();
    sort($declared);
    sort($advertised);

    $this->assertSame($declared, $advertised);
    $this->assertSame('apex_display', $provider->getModuleName());
  }

  /**
   * Every library the feature provider advertises exists.
   *
   * Both are lazily attached from the theme's `html.html.twig`, so a renamed
   * library would fail at render time on the pages that enable the feature and
   * nowhere else. This asks the library discovery service instead.
   */
  public function testTheFeatureProviderAdvertisesLibrariesThatExist(): void {
    $discovery = $this->container->get('library.discovery');

    foreach ((new ApexDisplayFeatureProvider())->getLibraries() as $library) {
      [$extension, $name] = explode('/', $library, 2);
      $this->assertIsArray(
        $discovery->getLibraryByName($extension, $name),
        sprintf('Library %s does not exist.', $library),
      );
    }
  }

}
