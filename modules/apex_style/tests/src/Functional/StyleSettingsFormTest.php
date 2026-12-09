<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_style\Functional;

use Drupal\apex_style\ApexStyleDefaults;
use Drupal\apex_style\Feature\ApexStyleFeatureProvider;
use Drupal\Tests\apex\Functional\ApexThemeBrowserTestBase;
use Drupal\Tests\apex\Traits\UntouchedSaveTrait;
use Drupal\Tests\apex_style\Traits\ApexStyleFixtureTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The form half: 93 settings appended to a form another module builds.
 *
 * `apex_style` declares no route, block or form. Its admin surface is one
 * event subscriber writing into nine places in the theme settings form that
 * `apex_theme_settings` builds, each guarded by an `isset()` or
 * `ApexFormLocation::exists()` that fails silently.
 *
 * The container and region accordions exist only for regions that hold a
 * block (`ThemeSettingsBuilder` builds from `getOrganizedRegions()`), so on a
 * fresh install the top, bottom and footer containers have no accordion.
 * `testAContainersBorderFieldsAppearOnlyOnceItsRegionsAreInUse()` pins that.
 *
 * With no content types installed, the Reading Mode `checkboxes` element
 * renders a label and description but no inputs.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_style')]
#[RunTestsInSeparateProcesses]
final class StyleSettingsFormTest extends ApexThemeBrowserTestBase {

  use ApexStyleFixtureTrait;
  use UntouchedSaveTrait;

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex_style', 'block', 'node'];

  /**
   * The container whose accordion exists on a stock install.
   */
  private const CONTAINER = 'main';

  /**
   * One setting from each of the nine places the subscriber writes into.
   *
   * A probe, not an inventory: one field per location distinguishes "this
   * location is gone" from "this field is gone".
   *
   * @var list<string>
   */
  private const ONE_PER_LOCATION = [
    // Apex Page > CSS Classes & Styling.
    'style__apex_page_classes',
    // Main container > Styling & Design.
    'style__main_border_on',
    // Main container > Region Configuration.
    'style__main_container_classes',
    // Main container > the content region's own tab.
    'style__content_align',
    // A standalone region's Region Configuration tab.
    'style__header_classes',
    // Global > Interface Behavior.
    'style__login_centered_on',
    // Global > Typography & Content.
    'style__reading_mode_width',
    // Nav Primary > Region Configuration.
    'style__nav_sticky_on',
    // Header Settings > Header Layout & Positioning.
    'style__header_layout',
    // Title > Region Configuration.
    'style__title_align',
  ];

  /**
   * Every field the subscriber builds renders, in every location it uses.
   *
   * `addField()` returns FALSE silently when its tab is missing, and the
   * `isset()` guards around the container writes are just as quiet.
   */
  public function testOneFieldFromEveryLocationRenders(): void {
    $this->loginAsThemeAdmin();

    $assert = $this->assertSession();
    $assert->statusCodeEquals(200);

    foreach (self::ONE_PER_LOCATION as $key) {
      $assert->fieldExists($key);
    }
  }

  /**
   * Every field this module builds is tagged with the module that built it.
   *
   * The settings page's admin JavaScript filters on `data-module`, so a field
   * without it drops out of the module filter while still rendering.
   */
  public function testEveryFieldIsTaggedWithItsModule(): void {
    $this->loginAsThemeAdmin();

    foreach (self::ONE_PER_LOCATION as $key) {
      $field = $this->getSession()->getPage()->find(
        'css',
        '[name="' . $key . '"]',
      );
      $this->assertNotNull($field, sprintf('%s did not render.', $key));
      $this->assertSame(
        'apex_style',
        $field->getAttribute('data-module'),
        sprintf('%s is not tagged with its module.', $key),
      );
    }
  }

  /**
   * A container's border settings appear only once its regions are in use.
   *
   * `ThemeSettingsBuilder` decides this, not `apex_style`, but it is
   * `apex_style`'s fields that vanish.
   */
  public function testAContainersBorderFieldsAppearOnlyOnceItsRegionsAreInUse(): void {
    $this->loginAsThemeAdmin();
    $assert = $this->assertSession();
    $assert->fieldNotExists('style__footer_border_on');
    $assert->fieldNotExists('style__footer_first_align');

    $this->drupalPlaceBlock('system_powered_by_block', [
      'region' => 'footer_first',
      'theme' => 'apex_theme',
    ]);
    $this->drupalGet(self::SETTINGS_FORM);

    $assert->fieldExists('style__footer_border_on');
    $assert->fieldExists('style__footer_border_width');
    $assert->fieldExists('style__footer_first_align');
    $assert->fieldExists('style__footer_first_valign');
  }

  /**
   * Where the theme stores nothing, the form shows the owner constant.
   *
   * `apex_theme.settings.yml` seeds only some of the 93 keys; for the rest the
   * subscriber's `?? ApexStyleDefaults::X` fallback is what a site builder
   * sees.
   */
  public function testUnseededSettingsFallBackToTheOwnerConstants(): void {
    $this->loginAsThemeAdmin();

    $this->assertNull(
      $this->config('apex_theme.settings')->get('style__header_layout'),
      'The theme now seeds this key; the fallback is not what renders.',
    );
    $this->assertSame(
      ApexStyleDefaults::HEADER_LAYOUT,
      $this->renderedValue('style__header_layout'),
    );

    $this->assertCheckbox('style__duo_mode', ApexStyleDefaults::DUO_MODE);
    $this->assertCheckbox(
      'style__body_class_node_id_on',
      ApexStyleDefaults::BODY_CLASS_NODE_ID,
    );
    $this->assertCheckbox(
      'style__body_class_user_id_on',
      ApexStyleDefaults::BODY_CLASS_USER_ID,
    );
    $this->assertSame(
      (string) ApexStyleDefaults::READING_MODE_WIDTH,
      $this->renderedValue('style__reading_mode_width'),
    );
  }

  /**
   * Where the theme does store a value, that value wins over the constant.
   *
   * The theme ships every default equal to the module's, so the test seeds a
   * value that differs from the constant itself. A fallback that ran
   * unconditionally would look identical on every unseeded key.
   */
  public function testASeededSettingBeatsTheOwnerConstant(): void {
    $seeded = !ApexStyleDefaults::DUO_MODE;
    $this->config('apex_theme.settings')
      ->set('style__duo_mode', $seeded)
      ->save();
    $this->loginAsThemeAdmin();

    $this->assertCheckbox('style__duo_mode', $seeded);
  }

  /**
   * A legacy header layout value is normalized before it is offered.
   *
   * Maps the retired `end` to `flipped` and the removed stacked variants to
   * survivors; otherwise a stored value missing from `#options` renders
   * nothing selected and the next save rewrites it to the first option.
   */
  public function testALegacyHeaderLayoutValueIsNormalizedForDisplay(): void {
    $this->setStyleSettings([['style__header_layout', 'end']]);
    $this->loginAsThemeAdmin();
    $this->assertSame('flipped', $this->renderedValue('style__header_layout'));

    $this->setStyleSettings([['style__header_layout', 'center-stacked']]);
    $this->drupalGet(self::SETTINGS_FORM);
    $this->assertSame(
      ApexStyleDefaults::HEADER_LAYOUT,
      $this->renderedValue('style__header_layout'),
    );
  }

  /**
   * Saved values reach theme config and come back on the next page load.
   *
   * The accordions are not `#tree`d, so values post flat; the read back goes
   * through `ThemeSettingsProvider::getSetting()`, a different path from the
   * write.
   */
  public function testSavedValuesReachThemeConfigAndComeBack(): void {
    $this->loginAsThemeAdmin();

    $this->submitForm([
      'style__header_layout' => 'nav-center',
      'style__title_align' => 'center',
      'style__duo_mode' => TRUE,
      'style__breadcrumb_before_title_on' => TRUE,
      'style__content_align' => 'region-right',
    ], 'Save configuration');

    $this->assertSession()->statusMessageContains(
      'The configuration options have been saved',
    );

    $settings = $this->config('apex_theme.settings');
    $this->assertSame('nav-center', $settings->get('style__header_layout'));
    $this->assertSame('center', $settings->get('style__title_align'));
    $this->assertTrue((bool) $settings->get('style__duo_mode'));
    $this->assertTrue((bool) $settings->get('style__breadcrumb_before_title_on'));
    $this->assertSame('region-right', $settings->get('style__content_align'));

    $this->drupalGet(self::SETTINGS_FORM);
    $this->assertSame(
      'nav-center',
      $this->renderedValue('style__header_layout'),
    );
    $this->assertSame('center', $this->renderedValue('style__title_align'));
    $this->assertSession()->checkboxChecked('style__breadcrumb_before_title_on');
  }

  /**
   * Sticky navigation stays on, and enabled, when the header/menu is flipped.
   *
   * The two used to be mutually exclusive: the form disabled the sticky box
   * and the submit handler forced it off. Neither happens now.
   */
  public function testStickyNavigationSurvivesAFlippedHeaderMenu(): void {
    $this->loginAsThemeAdmin();

    $this->submitForm([
      'style__flip_header_menu_on' => TRUE,
      'style__nav_sticky_on' => TRUE,
    ], 'Save configuration');

    $this->assertSession()->statusMessageContains(
      'The configuration options have been saved',
    );

    $settings = $this->config('apex_theme.settings');
    $this->assertTrue((bool) $settings->get('style__flip_header_menu_on'));
    // Sticky defaults to on (`ApexStyleDefaults::NAV_STICKY`), so the default
    // dropper may keep the key out of config; what must never be stored is the
    // FALSE the old submit handler forced.
    $this->assertNotSame(FALSE, $settings->get('style__nav_sticky_on'));

    $this->drupalGet(self::SETTINGS_FORM);
    $this->assertSession()->checkboxChecked('style__flip_header_menu_on');
    $this->assertSession()->checkboxChecked('style__nav_sticky_on');
    $this->assertSession()->fieldEnabled('style__nav_sticky_on');
  }

  /**
   * Unchecking a border restores the owner defaults, not "off" values.
   *
   * The toggle must clear what it gates, and what it writes back must be the
   * owner defaults (`ApexStyleDefaults`: width 1, style solid); writing `0` /
   * `none` would make a re-ticked border render as an invisible `0px` line.
   *
   * The color is the exception: it has no non-null default, and empty means
   * "fall back to var(--r-border)".
   *
   * INVERTED 2026-10-11 (Plan A, B4 G2): the reset writes the defaults and the
   * default dropper then keeps them out of config, so the four gated keys are
   * ABSENT rather than stored as the defaults. Asserted on the stored keys:
   * get() returns NULL for a key stored as NULL too, which is the defect.
   */
  public function testUncheckingABorderRestoresTheOwnerDefaults(): void {
    $this->loginAsThemeAdmin();

    $on = 'style__' . self::CONTAINER . '_border_on';
    $base = 'style__' . self::CONTAINER . '_border_';
    $this->submitForm([
      $on => TRUE,
      $base . 'width' => 4,
      $base . 'style' => 'dotted',
      $base . 'color' => '#123456',
      $base . 'radius' => 6,
    ], 'Save configuration');

    $settings = $this->config('apex_theme.settings');
    $this->assertSame(4, $settings->get($base . 'width'));
    $this->assertSame('dotted', $settings->get($base . 'style'));

    $this->drupalGet(self::SETTINGS_FORM);
    $this->submitForm([$on => FALSE], 'Save configuration');

    $stored = $this->storedKeysWithPrefix($base);
    foreach (['width', 'style', 'color', 'radius'] as $suffix) {
      $this->assertNotContains(
        $base . $suffix,
        $stored,
        sprintf('%s outlived its toggle, or was stored as the default.', $base . $suffix),
      );
    }
    // The toggle itself is off, its default, so it is dropped too. The control
    // that these keys were cleared, not never written, is the first save.
    $this->assertSame([], $stored);

    // What the reset restores is what the form now shows: the owner values.
    $this->drupalGet(self::SETTINGS_FORM);
    $this->assertCheckbox($on, FALSE);
    $this->assertSame(
      (string) ApexStyleDefaults::BORDER_WIDTH,
      $this->renderedValue($base . 'width'),
      'The reset must restore the owner width, not an "off" value.',
    );
    $this->assertSame(
      ApexStyleDefaults::BORDER_STYLE,
      $this->renderedValue($base . 'style'),
      'The reset must restore the owner style, not an "off" value.',
    );
  }

  /**
   * The border color is the shared APEX color field, bounded by the schema.
   *
   * Built by `apex.form.color_field_builder`, which derives `#maxlength` 7
   * from the schema's `Length`, refuses a bad value on the server and stores
   * shorthand as `#rrggbb`. Clearing it while the border stays on means "use
   * var(--r-border)", the default.
   *
   * INVERTED 2026-10-11 (Plan A, B4 G2): the cleared color used to be stored
   * as `''`; the default dropper now keeps it out of config, so it is absent.
   */
  public function testTheBorderColorIsTheSharedColorField(): void {
    $this->loginAsThemeAdmin();
    $assert = $this->assertSession();
    $on = 'style__' . self::CONTAINER . '_border_on';
    $color = 'style__' . self::CONTAINER . '_border_color';

    $field = $assert->fieldExists($color);
    $class = (string) $field->getAttribute('class');
    $this->assertStringContainsString('apex-color-input', $class);
    $this->assertStringContainsString('apex-style__field', $class);
    $this->assertSame('^#[a-fA-F0-9]{6}$', $field->getAttribute('pattern'));
    $this->assertSame('7', $field->getAttribute('maxlength'));
    $this->assertSame('Use region color', $field->getAttribute('placeholder'));

    $this->submitForm([$on => TRUE, $color => 'red;x'], 'Save configuration');
    $assert->pageTextContains('must be a six-digit hex color');

    $this->drupalGet(self::SETTINGS_FORM);
    $this->submitForm([$on => TRUE, $color => '#abc'], 'Save configuration');
    $this->assertSame(
      '#aabbcc',
      $this->config('apex_theme.settings')->get($color),
    );

    $this->drupalGet(self::SETTINGS_FORM);
    $this->submitForm([$on => TRUE, $color => ''], 'Save configuration');
    $assert->statusMessageContains('The configuration options have been saved');
    $this->assertNotContains($color, $this->storedKeysWithPrefix($color));
    // Control: the toggle beside it was stored, so the save wrote.
    $this->assertTrue($this->config('apex_theme.settings')->get($on));
  }

  /**
   * An untouched save stores none of this module's settings.
   *
   * Without the default dropper one save copied every rendered default into
   * apex_theme.settings. With the keys cleared first the check also pins
   * form default == schema default for every field on the form; the
   * schema == constant half is ApexStyleDefaultsDriftTest.
   */
  public function testAnUntouchedSaveStoresNoneOfTheModulesKeys(): void {
    $this->clearKeysWithPrefix('style__');
    $this->loginAsThemeAdmin();

    $this->assertUntouchedSaveStoresNothing('style__', self::ONE_PER_LOCATION);
  }

  /**
   * An unchecked border stores no color, not even NULL.
   *
   * `apex_theme.settings.yml` seeds each `*_border_color` as `~`, and the
   * rule-27a reset wrote NULL back on every save, so the key lived on as
   * `key: null`. The dropper now clears it; the raw data is read because
   * get() cannot tell a stored NULL from an absent key.
   */
  public function testAnUncheckedBorderStoresNoColorNotEvenNull(): void {
    $color = 'style__' . self::CONTAINER . '_border_color';
    // Control: the theme seeded the key as NULL, so absence below is a clear.
    $this->assertSame([$color], $this->storedKeysWithPrefix($color));
    $this->assertNull($this->config('apex_theme.settings')->get($color));

    $this->loginAsThemeAdmin();
    $this->submitForm([
      'style__' . self::CONTAINER . '_border_on' => FALSE,
    ], 'Save configuration');
    $this->assertSession()
      ->pageTextContains('The configuration options have been saved.');

    $this->assertSame([], $this->storedKeysWithPrefix($color));
  }

  /**
   * A container whose fields are not on the form keeps its stored border.
   *
   * The top container's accordion is built only once a region in it holds a
   * block, so on this install its border fields are absent from the POST.
   * The rule-27a reset used to read that absence as "unchecked" and write
   * the defaults over the stored choice.
   */
  public function testAnUnrenderedContainersBorderIsNotReset(): void {
    $this->setStyleSettings([
      ['style__top_border_on', TRUE],
      ['style__top_border_width', 4],
      ['style__top_border_style', 'dotted'],
      ['style__top_border_color', '#123456'],
      ['style__top_border_radius', 6],
    ]);
    $this->loginAsThemeAdmin();
    // Control: the top container is not on the form.
    $this->assertSession()->fieldNotExists('style__top_border_on');

    $this->submitForm([], 'Save configuration');
    $this->assertSession()
      ->pageTextContains('The configuration options have been saved.');

    $settings = $this->config('apex_theme.settings');
    $this->assertTrue($settings->get('style__top_border_on'));
    $this->assertSame(4, $settings->get('style__top_border_width'));
    $this->assertSame('dotted', $settings->get('style__top_border_style'));
    $this->assertSame('#123456', $settings->get('style__top_border_color'));
    $this->assertSame(6, $settings->get('style__top_border_radius'));
  }

  /**
   * Reading mode posted at its default, nothing ticked, clears the stored list.
   *
   * The default is the empty list (`ApexStyleDefaults::READING_MODE_LIST`).
   * Before the dropper the empty sequence was stored as `[]`.
   */
  public function testAReadingModeSubmissionAtTheDefaultClearsTheStoredList(): void {
    $this->drupalCreateContentType(['type' => 'article', 'name' => 'Article']);
    $this->drupalCreateContentType(['type' => 'memo', 'name' => 'Memo']);
    $this->setStyleSettings([['style__reading_mode_list', ['article']]]);
    // Control: the list is stored, so its absence below is the drop.
    $this->assertSame(
      ['style__reading_mode_list'],
      $this->storedKeysWithPrefix('style__reading_mode_list'),
    );

    $this->loginAsThemeAdmin();
    $this->submitForm([
      'style__reading_mode_list[article]' => FALSE,
      'style__reading_mode_list[memo]' => FALSE,
    ], 'Save configuration');
    $this->assertSession()
      ->pageTextContains('The configuration options have been saved.');

    $this->assertSame(
      [],
      $this->storedKeysWithPrefix('style__reading_mode_list'),
    );
  }

  /**
   * Reading mode collapses its checkboxes to a schema sequence.
   *
   * A `checkboxes` element posts `['article' => 'article', 'page' => 0]` and
   * the schema declares a sequence, so the procedural submit handler filters
   * and re-indexes. Two content types are created because the field has no
   * inputs otherwise.
   */
  public function testReadingModeCollapsesItsCheckboxesToASequence(): void {
    $this->drupalCreateContentType(['type' => 'article', 'name' => 'Article']);
    $this->drupalCreateContentType(['type' => 'memo', 'name' => 'Memo']);

    $this->loginAsThemeAdmin();
    $this->submitForm([
      'style__reading_mode_list[article]' => TRUE,
      'style__reading_mode_list[memo]' => FALSE,
    ], 'Save configuration');

    $this->assertSame(
      ['article'],
      $this->config('apex_theme.settings')->get('style__reading_mode_list'),
      'The stored value is not the sequence the schema declares.',
    );
  }

  /**
   * The feature provider names exactly the settings the schema declares.
   *
   * The settings coordinator and uninstall path read `getSettingsKeys()`, so a
   * missing key outlives the module and an invented key is never validated.
   */
  public function testTheFeatureProviderNamesExactlyTheSchemasSettings(): void {
    $declared = (new ApexStyleFeatureProvider())->getSettingsKeys();
    sort($declared);

    $schemaKeys = array_keys($this->styleSchema());
    sort($schemaKeys);

    $this->assertSame(
      $schemaKeys,
      $declared,
      'The feature provider and the schema name different settings.',
    );
  }

  /**
   * Every setting the form renders is one the feature provider names.
   *
   * The rendered set is a subset (regions without blocks add no fields), so
   * the assertion is that nothing renders which uninstall would not clean up.
   */
  public function testEveryRenderedSettingIsOneTheProviderKnows(): void {
    $this->loginAsThemeAdmin();

    $declared = (new ApexStyleFeatureProvider())->getSettingsKeys();
    $rendered = [];
    $content = $this->getSession()->getPage()->getContent();
    if (preg_match_all('/name="(style__[^"\[]+)/', $content, $matches) > 0) {
      $rendered = array_values(array_unique($matches[1]));
    }

    $this->assertNotEmpty($rendered, 'The form rendered no style settings.');
    foreach ($rendered as $key) {
      $this->assertContains(
        $key,
        $declared,
        sprintf('%s renders but the feature provider does not know it.', $key),
      );
    }
  }

  /**
   * The library the feature provider advertises is one the module ships.
   *
   * The feature libraries are also those `ApexStyleHooks::FEATURE_LIBRARIES`
   * re-weights, so one missing from the YAML would silently stop being
   * weighted.
   */
  public function testTheFeatureProviderAdvertisesLibrariesThatExist(): void {
    $discovery = $this->container->get('library.discovery');
    $provider = new ApexStyleFeatureProvider();
    $this->assertSame('apex_style', $provider->getModuleName());

    foreach ($provider->getLibraries() as $library) {
      [$extension, $name] = explode('/', $library, 2);
      $this->assertSame('apex_style', $extension);
      $this->assertNotFalse(
        $discovery->getLibraryByName($extension, $name),
        sprintf('%s is advertised but not declared.', $library),
      );
    }
  }

  /**
   * The value a rendered field currently holds.
   *
   * @param string $key
   *   The setting name.
   *
   * @return string
   *   The rendered value.
   */
  private function renderedValue(string $key): string {
    $field = $this->getSession()->getPage()->find(
      'css',
      '[name="' . $key . '"]',
    );
    $this->assertNotNull($field, sprintf('%s did not render.', $key));

    return (string) $field->getValue();
  }

  /**
   * Asserts a rendered checkbox is in the expected state.
   *
   * @param string $key
   *   The setting name.
   * @param bool $expected
   *   TRUE when the box should be checked.
   */
  private function assertCheckbox(string $key, bool $expected): void {
    $field = $this->getSession()->getPage()->find(
      'css',
      '[name="' . $key . '"]',
    );
    $this->assertNotNull($field, sprintf('%s did not render.', $key));
    $this->assertSame(
      $expected,
      $field->isChecked(),
      sprintf('%s does not match its owner default.', $key),
    );
  }

}
