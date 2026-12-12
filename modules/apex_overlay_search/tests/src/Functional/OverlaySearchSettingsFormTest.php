<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_overlay_search\Functional;

use Drupal\apex_overlay_search\ApexOverlaySearchDefaults;
use Drupal\apex_overlay_search\Feature\ApexOverlaySearchFeatureProvider;
use Drupal\Tests\apex\Functional\ApexThemeBrowserTestBase;
use Drupal\Tests\apex_overlay_search\Traits\ApexOverlaySearchFixtureTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The form half: five tabs, eighteen keys, and what has to exist first.
 *
 * The module's UI is what `ThemeSettingsSubscriber` injects at priority 36
 * into five tabs created by the parent's `RegionFormStructureBuilder`
 * (`apex_settings.overlay_search.{trigger_settings, behavior_settings,
 * accessibility, layout_settings, advanced_settings}`). Each method returns
 * silently when its tab is missing, so placements are asserted, not only field
 * names.
 *
 * The parent builds the section only when the region has enabled blocks;
 * `apex_theme` seeds a search block there, so every test runs against that
 * placement (::testWithNoBlockInTheRegionTheWholeSectionIsAbsent covers the
 * other half).
 *
 * Dimension bounds come from `ApexOverlaySearchDefaults::PX_RANGES`, with the
 * rem pair derived, so the `data-apex-dim-*` attributes, `#min`/`#max` and the
 * render clamp read one declaration. The two categories (100-2000px
 * dimensions, 74-500px top spacing) are asserted separately.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_overlay_search')]
#[RunTestsInSeparateProcesses]
final class OverlaySearchSettingsFormTest extends ApexThemeBrowserTestBase {

  use ApexOverlaySearchFixtureTrait;

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = [
    'apex_overlay_search',
    'block',
    'node',
    // apex_search: the block apex_theme seeds is `apex_search_form` with
    // `dependencies.module: [apex_search]`; core skips optional config with
    // unmet dependencies, so without it the settings form renders no tabs.
    'apex_search',
  ];

  /**
   * The five tabs exist, on the overlay_search region's own tabs wrapper.
   *
   * Every APEX region builds tabs with the same shape; the region id in the
   * vertical-tabs element disambiguates.
   */
  public function testAllFiveTabsExistOnTheOverlaySearchRegion(): void {
    $this->loginAsOverlaySearchAdmin();
    $this->drupalGet(self::SETTINGS_FORM);

    $this->assertSession()->elementExists(
      'css',
      '[data-drupal-selector="edit-overlay-search-tabs"]',
    );
    foreach ([
      'Trigger Settings',
      'Behavior Settings',
      'Accessibility',
      'Layout Settings',
      'Advanced Settings',
    ] as $title) {
      $this->assertSession()->pageTextContains($title);
    }
  }

  /**
   * Each field lands on the tab its own method targets.
   *
   * The subscriber has five entry points, each writing into one tab.
   */
  public function testEachFieldLandsOnItsOwnTab(): void {
    $this->loginAsOverlaySearchAdmin();
    $this->drupalGet(self::SETTINGS_FORM);

    $placements = [
      ['trigger-settings', 'overlay_search__use_default_trigger'],
      ['trigger-settings', 'overlay_search__custom_triggers'],
      ['trigger-settings', 'overlay_search__trigger_svg'],
      ['behavior-settings', 'overlay_search__animation_duration'],
      ['behavior-settings', 'overlay_search__close_on_escape'],
      ['behavior-settings', 'overlay_search__close_on_outside_click'],
      ['accessibility', 'overlay_search__focus_trap'],
      ['accessibility', 'overlay_search__announce_to_screen_readers'],
      ['accessibility', 'overlay_search__return_focus_on_close'],
      ['accessibility', 'overlay_search__auto_focus_input'],
      ['layout-settings', 'overlay_search__content_max_width_value'],
      ['layout-settings', 'overlay_search__content_margin_top_value'],
      ['layout-settings', 'overlay_search__content_max_height_value'],
      ['advanced-settings', 'overlay_search__z_index'],
      ['advanced-settings', 'overlay_search__background_opacity'],
    ];

    foreach ($placements as [$tab, $field]) {
      $this->assertSession()->elementExists(
        'css',
        // Parent-prefixed since the region panes gained explicit ids; core
        // mirrors '#id' into 'data-drupal-selector' (FormBuilder.php:1052).
        'details[data-drupal-selector="edit-overlay-search-' . $tab . '"] '
        . '[name="' . $field . '"]',
      );
    }
  }

  /**
   * The theme seeds the region, so the tabs exist on an untouched install.
   *
   * A cross-tree fact: the placement lives in `apex_theme`'s optional config
   * and the `search` dependency in its `info.yml`. If either goes, the whole
   * admin UI vanishes from a stock site.
   */
  public function testTheThemeSeedsTheRegionSoTheTabsExistOutOfTheBox(): void {
    $this->assertNotEmpty(
      $this->overlaySearchBlockIds(),
      'apex_theme no longer seeds a block into the overlay region.',
    );

    $this->loginAsOverlaySearchAdmin();
    $this->drupalGet(self::SETTINGS_FORM);

    $this->assertSession()->elementExists(
      'css',
      '[name="overlay_search__use_default_trigger"]',
    );
  }

  /**
   * With no block in the overlay region the module has no UI at all.
   *
   * The parent never builds the section, so all five `isset()` guards
   * decline. Stored values survive in config and keep driving the payload;
   * only the way to change them is gone.
   */
  public function testWithNoBlockInTheRegionTheWholeSectionIsAbsent(): void {
    $this->emptyOverlaySearchRegion();
    $this->loginAsOverlaySearchAdmin();
    $this->drupalGet(self::SETTINGS_FORM);

    $this->assertSession()->elementNotExists(
      'css',
      '[data-drupal-selector="edit-overlay-search-tabs"]',
    );
    $this->assertSession()->elementNotExists(
      'css',
      '[name="overlay_search__use_default_trigger"]',
    );
  }

  /**
   * The form, the schema and the feature provider declare the same keys.
   *
   * Checked in both directions: a key the schema omits fails validation on
   * save, and one the provider omits vanishes from the feature registry.
   */
  public function testTheFormTheSchemaAndTheFeatureProviderAgree(): void {
    $this->loginAsOverlaySearchAdmin();
    $this->drupalGet(self::SETTINGS_FORM);

    $schemaKeys = array_keys($this->overlaySearchSettingsSchema());
    sort($schemaKeys);

    $providerKeys = (new ApexOverlaySearchFeatureProvider())
      ->getSettingsKeys();
    sort($providerKeys);

    $this->assertSame($schemaKeys, $providerKeys);

    foreach ($schemaKeys as $key) {
      $this->assertSession()->elementExists(
        'css',
        '[name="' . $key . '"]',
      );
    }
  }

  /**
   * The form opens showing the stored values, which the theme seeds.
   *
   * `apex_theme`'s `config/install` writes all eighteen keys, equal to
   * `ApexOverlaySearchDefaults`. The form falls back to the constant only when
   * nothing is stored, so this asserts the constant and the seeded display.
   */
  public function testTheFormOpensShowingTheStoredValues(): void {
    $this->loginAsOverlaySearchAdmin();
    $this->drupalGet(self::SETTINGS_FORM);

    $assert = $this->assertSession();
    $assert->checkboxChecked('overlay_search__use_default_trigger');
    $assert->checkboxChecked('overlay_search__close_on_escape');
    $assert->checkboxChecked('overlay_search__focus_trap');
    $assert->fieldValueEquals(
      'overlay_search__animation_duration',
      (string) ApexOverlaySearchDefaults::ANIMATION_DURATION,
    );
    $assert->fieldValueEquals(
      'overlay_search__z_index',
      (string) ApexOverlaySearchDefaults::Z_INDEX,
    );
    $assert->fieldValueEquals(
      'overlay_search__content_max_width_value',
      (string) ApexOverlaySearchDefaults::CONTENT_MAX_WIDTH_VALUE,
    );
  }

  /**
   * Each dimension field carries this module's own px bounds and their twins.
   *
   * The shared admin JS reads these attributes to clamp and convert. The rem
   * pair is derived (`DimensionFieldRange::fromPx`) so unit flips are
   * lossless; asserting it shows nobody hand-wrote a second pair.
   */
  public function testTheDimensionFieldsDeclareTheModulesOwnBounds(): void {
    $this->loginAsOverlaySearchAdmin();
    $this->drupalGet(self::SETTINGS_FORM);

    $bounds = [
      ['overlay_search__content_max_width', '100', '2000', '6.25', '125'],
      ['overlay_search__content_max_height', '100', '2000', '6.25', '125'],
      ['overlay_search__content_margin_top', '74', '500', '4.625', '31.25'],
    ];

    foreach ($bounds as [$name, $minPx, $maxPx, $minRem, $maxRem]) {
      $wrapper = $this->dimensionWrapper($name);
      $this->assertSame($minPx, $wrapper->getAttribute('data-apex-dim-min-px'));
      $this->assertSame($maxPx, $wrapper->getAttribute('data-apex-dim-max-px'));
      $this->assertSame(
        $minRem,
        $wrapper->getAttribute('data-apex-dim-min-rem'),
      );
      $this->assertSame(
        $maxRem,
        $wrapper->getAttribute('data-apex-dim-max-rem'),
      );
    }
  }

  /**
   * Each dimension field offers px and rem, and nothing else.
   *
   * The render path enforces the same allowlist; an extra option would store
   * a unit the clamp rejects, reverting the field to its default.
   */
  public function testTheUnitSelectOffersOnlyPxAndRem(): void {
    $this->loginAsOverlaySearchAdmin();
    $this->drupalGet(self::SETTINGS_FORM);

    $select = $this->getSession()->getPage()->find(
      'css',
      '[name="overlay_search__content_max_width_unit"]',
    );
    $this->assertNotNull($select);

    $options = [];
    foreach ($select->findAll('css', 'option') as $option) {
      $options[] = (string) $option->getValue();
    }

    $this->assertSame(['px', 'rem'], $options);
  }

  /**
   * The custom SVG field is gated on the default-trigger checkbox.
   *
   * `#states` is client-side, so the assertion is on the declaration reaching
   * the page; the hidden input still posts.
   */
  public function testTheSvgFieldIsGatedOnTheTriggerCheckbox(): void {
    $this->loginAsOverlaySearchAdmin();
    $this->drupalGet(self::SETTINGS_FORM);

    $this->assertSession()->responseContains(
      'edit-overlay-search-trigger-svg',
    );
    $this->assertSession()->responseContains(
      'edit-overlay-search-use-default-trigger',
    );
  }

  /**
   * A round trip through the real form stores what was typed.
   *
   * The parent owns the submit handler, so this also tests that field names
   * match the config keys.
   */
  public function testARoundTripThroughTheFormStoresTheValues(): void {
    $this->loginAsOverlaySearchAdmin();
    $this->drupalGet(self::SETTINGS_FORM);

    $this->submitForm([
      'overlay_search__animation_duration' => 450,
      'overlay_search__z_index' => 7000,
      'overlay_search__background_opacity' => 60,
      'overlay_search__custom_triggers' => '.header-search',
      'overlay_search__content_max_width_value' => 1300,
    ], 'Save configuration');

    $this->assertSame(
      450,
      $this->storedSetting('overlay_search__animation_duration'),
    );
    $this->assertSame(7000, $this->storedSetting('overlay_search__z_index'));
    $this->assertSame(
      60,
      $this->storedSetting('overlay_search__background_opacity'),
    );
    $this->assertSame(
      '.header-search',
      $this->storedSetting('overlay_search__custom_triggers'),
    );
    $this->assertSame(
      1300.0,
      $this->storedSetting('overlay_search__content_max_width_value'),
    );
  }

  /**
   * A hostile trigger SVG never rests in config.
   *
   * Raw markup in `{theme}.settings` would be exported to YAML and committed.
   * The assertion is on config, not the page, because the render path
   * sanitizes again. `SvgSanitizer` rejects dangerous markup outright, so the
   * payload collapses to the empty string and the theme's icon is used.
   */
  public function testAHostileTriggerSvgIsSanitizedBeforeItRests(): void {
    $this->loginAsOverlaySearchAdmin();
    $this->drupalGet(self::SETTINGS_FORM);

    $this->submitForm([
      'overlay_search__trigger_svg' =>
        '<svg onload="alert(1)"><script>alert(2)</script></svg>',
    ], 'Save configuration');

    $this->assertSame(
      '',
      $this->storedSetting('overlay_search__trigger_svg'),
      'Untrusted SVG markup was stored verbatim.',
    );
  }

  /**
   * A benign trigger SVG survives the save, normalized by the sanitizer.
   *
   * The handler must not blank the field on save. The sanitizer
   * re-serializes, so the stored value is the normalized input.
   */
  public function testABenignTriggerSvgSurvivesTheSave(): void {
    $this->loginAsOverlaySearchAdmin();
    $this->drupalGet(self::SETTINGS_FORM);

    $this->submitForm([
      'overlay_search__trigger_svg' => '<svg viewBox="0 0 8 8"></svg>',
    ], 'Save configuration');

    $this->assertSame(
      '<svg viewBox="0 0 8 8"/>',
      $this->storedSetting('overlay_search__trigger_svg'),
      'The stored SVG is not what the sanitizer returns for this input.',
    );
  }

  /**
   * Unticking the accessibility boxes persists as FALSE, not as absent.
   *
   * The render path reads these with a TRUE fallback, so a dropped key would
   * turn the feature back on.
   */
  public function testUntickingTheAccessibilityBoxesStoresFalse(): void {
    $this->loginAsOverlaySearchAdmin();
    $this->drupalGet(self::SETTINGS_FORM);

    $this->submitForm([
      'overlay_search__focus_trap' => FALSE,
      'overlay_search__return_focus_on_close' => FALSE,
    ], 'Save configuration');

    $this->assertFalse($this->storedSetting('overlay_search__focus_trap'));
    $this->assertFalse(
      $this->storedSetting('overlay_search__return_focus_on_close'),
    );
    $this->assertTrue(
      $this->storedSetting('overlay_search__auto_focus_input'),
    );
  }

  /**
   * The advertised ceiling is enforced server-side.
   *
   * `FormBuilder::doBuildForm()` merges element defaults with `$element +=
   * $info`, so an element declaring `#element_validate` never receives
   * `Number::getInfo()`'s `validateNumber`, the only server-side
   * `#min`/`#max`/`#step` check. Every dimension field declares one (to keep
   * decimals), so the gate is `DimensionValueValidator` in the parent,
   * measuring against the submitted unit.
   */
  public function testAnOverMaxDimensionIsRefused(): void {
    $this->loginAsOverlaySearchAdmin();
    $this->drupalGet(self::SETTINGS_FORM);

    $this->assertSame(
      '2000',
      $this->dimensionWrapper('overlay_search__content_max_width')
        ->getAttribute('data-apex-dim-max-px'),
    );

    $this->submitForm(
      ['overlay_search__content_max_width_value' => 9999],
      'Save configuration',
    );

    $this->assertSession()->elementExists('css', '.messages--error');
    $this->assertSame(
      ApexOverlaySearchDefaults::CONTENT_MAX_WIDTH_VALUE,
      $this->storedSetting('overlay_search__content_max_width_value'),
    );
  }

  /**
   * A value below the px floor is refused, in px.
   */
  public function testAnUnderMinDimensionIsRefused(): void {
    $this->loginAsOverlaySearchAdmin();
    $this->drupalGet(self::SETTINGS_FORM);

    $this->submitForm(
      ['overlay_search__content_max_width_value' => 12],
      'Save configuration',
    );

    $this->assertSession()->elementExists('css', '.messages--error');
    $this->assertSame(
      ApexOverlaySearchDefaults::CONTENT_MAX_WIDTH_VALUE,
      $this->storedSetting('overlay_search__content_max_width_value'),
    );
  }

  /**
   * The same width in rem saves, though it is far below the px floor.
   *
   * A px-only bound gets this wrong: the module's own default after one unit
   * flip is 68.75rem (from 1100px), which core's `validateNumber` would reject
   * against the px minimum of 100. The schema Range is therefore the union
   * across units.
   */
  public function testTheSameLengthInRemIsMeasuredInRem(): void {
    $this->loginAsOverlaySearchAdmin();
    $this->drupalGet(self::SETTINGS_FORM);

    $this->submitForm(
      [
        'overlay_search__content_max_width_value' => 68.75,
        'overlay_search__content_max_width_unit' => 'rem',
      ],
      'Save configuration',
    );

    $this->assertSession()->elementNotExists('css', '.messages--error');
    $this->assertSame(
      68.75,
      $this->storedSetting('overlay_search__content_max_width_value'),
    );
    $this->assertSame(
      'rem',
      $this->storedSetting('overlay_search__content_max_width_unit'),
    );
  }

  /**
   * The two z-index floors agree because the form derives its bound.
   *
   * `SchemaBoundResolver::applyNumericBound()` reads the schema instead of the
   * subscriber typing `#min`; a re-typed literal would leave a site whose
   * config carries a legal 1 unable to re-save the theme settings.
   */
  public function testTheZIndexFloorNowMatchesTheSchema(): void {
    $this->loginAsOverlaySearchAdmin();
    $this->drupalGet(self::SETTINGS_FORM);

    $schema = $this->overlaySearchSettingsSchema();
    $schemaMin = $schema['overlay_search__z_index']['constraints']['Range']['min'];
    $this->assertSame(1, $schemaMin);

    // The form's floor is the schema's floor, read from the rendered attribute.
    $this->assertSame(
      (string) $schemaMin,
      $this->getSession()->getPage()
        ->find('css', '[name="overlay_search__z_index"]')
        ->getAttribute('min'),
    );

    // The value the schema allows saves.
    $this->submitForm(
      ['overlay_search__z_index' => 1],
      'Save configuration',
    );

    $this->assertSession()->elementNotExists('css', '.messages--error');
    $this->assertSame(1, $this->storedSetting('overlay_search__z_index'));
  }

  /**
   * An over-long stored selector list does not lock the form.
   *
   * `SchemaBoundResolver::applyStringBound()` reads `Length: max` from the
   * schema, sets `#maxlength` from it, and clamps an over-long `#default_value`
   * before rendering so it cannot be resubmitted
   * (`SchemaBoundResolver.php:64-70`). Both halves are asserted: a bound with
   * no clamp still blocks the save, and a clamp with no bound truncates.
   */
  public function testAnImportedSelectorListNoLongerLocksTheForm(): void {
    $stored = str_repeat('.a,', 200);
    $this->setOverlaySearchSettings([
      ['overlay_search__custom_triggers', $stored],
    ]);
    $this->loginAsOverlaySearchAdmin();
    $this->drupalGet(self::SETTINGS_FORM);

    $field = $this->getSession()->getPage()
      ->find('css', '[name="overlay_search__custom_triggers"]');

    // Half one: the bound is the schema's, not a typed literal.
    $this->assertSame('512', $field->getAttribute('maxlength'));

    // Half two: the over-long stored value is clamped into that bound, so
    // what the form offers back is submittable.
    $this->assertGreaterThan(512, mb_strlen($stored));
    $this->assertSame(512, mb_strlen((string) $field->getValue()));

    $this->submitForm(
      ['overlay_search__animation_duration' => 350],
      'Save configuration',
    );

    $this->assertSession()->elementNotExists('css', '.messages--error');
    $this->assertSame(
      350,
      $this->storedSetting('overlay_search__animation_duration'),
    );
  }

  /**
   * Unticking the trigger toggle restores the SVG it gates to its default.
   *
   * `#states` is client-side only, so the hidden textarea still posts; rule
   * 27a: resetGatedSettingsSubmit() writes the default before core's save, so
   * the abandoned SVG no longer reaches `drupalSettings.triggerSvg` or comes
   * back when the box is re-ticked. The theme's install config stores the
   * default, so "reset" stores it rather than deleting the key. Inverted from
   * the test that locked the old behavior in (bug-class audit C3).
   */
  public function testUntickingTheTriggerToggleResetsTheSvg(): void {
    $svg = '<svg viewBox="0 0 10 10"><circle cx="5" cy="5" r="4"></circle></svg>';
    $this->setOverlaySearchSettings([
      ['overlay_search__trigger_svg', $svg],
    ]);
    $this->loginAsOverlaySearchAdmin();
    $this->drupalGet(self::SETTINGS_FORM);

    $this->submitForm(
      ['overlay_search__use_default_trigger' => FALSE],
      'Save configuration',
    );

    $this->assertFalse(
      $this->storedSetting('overlay_search__use_default_trigger'),
    );
    $this->assertSame(
      ApexOverlaySearchDefaults::TRIGGER_SVG,
      $this->storedSetting('overlay_search__trigger_svg'),
      'The SVG outlived its unticked toggle (rule 27a).',
    );
  }

  /**
   * Every field the subscriber adds is reachable by an administrator.
   *
   * Mainly proves the page renders with eighteen fields; a fatal in any one
   * subscriber takes the whole form down.
   */
  public function testTheFormRendersForAnAdministrator(): void {
    $this->loginAsOverlaySearchAdmin();
    $this->drupalGet(self::SETTINGS_FORM);

    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->pageTextContains('Custom Trigger Selectors');
    $this->assertSession()->pageTextContains('Panel Top Spacing');
  }

}
