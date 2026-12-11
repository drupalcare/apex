<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_a11y\Functional;

use Drupal\apex_a11y\ApexA11yDefaults;
use Drupal\apex_a11y\Feature\ApexA11yFeatureProvider;
use Drupal\Tests\apex\Functional\ApexThemeBrowserTestBase;
use Drupal\Tests\apex\Traits\UntouchedSaveTrait;
use Drupal\Tests\apex_a11y\Traits\ApexA11yFixtureTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The form half: what a site builder can reach, and what a submit stores.
 *
 * This module has no accordion of its own: its 33 fields are added to
 * locations other code owns (region "Accessibility" tabs, the copyright and
 * main-container tabs, two Global tabs), each only if the location exists.
 * `ThemeSettingsHelper::getOrganizedRegions()` builds a region's accordion
 * only when the region has an enabled block, so twelve settings (the hero,
 * highlight, off-canvas and three container landmark pairs) are absent on a
 * stock install; asserted in both directions. apex_theme ships its
 * off-canvas block disabled, so that region starts empty too.
 *
 * The write path is core's `ThemeSettingsForm::submitForm()`; the module adds
 * no validate handler or `#element_validate`, only the reset handler that
 * restores a gated value's default when its toggle is unchecked, and the
 * default dropper that then keeps every default out of config.
 *
 * `ApexA11yDefaults::TEXT_MAXLENGTH` owns the bound shared by every
 * `#maxlength` and the schema's `Length: max`, because core enforces
 * `#maxlength` server-side and a mismatch would block unrelated saves.
 * `ApexA11yDefaultsDriftTest` fails if either side moves.
 *
 * The feature provider declares all 33 settings, asserted against the config
 * schema rather than a copied list.
 *
 * The form's defaults contradict the module's declared skip-link defaults on
 * a stock install, because apex_theme's install config answers before the
 * `SKIP_LINK_DEFAULTS` fallback is consulted. That fix is theme-side.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_a11y')]
#[RunTestsInSeparateProcesses]
final class A11ySettingsFormTest extends ApexThemeBrowserTestBase {

  use ApexA11yFixtureTrait;
  use UntouchedSaveTrait;

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex_a11y'];

  /**
   * The settings whose form field exists on a stock install.
   *
   * @var list<string>
   */
  private const REACHABLE_KEYS = [
    'a11y__aria_header_on',
    'a11y__aria_header_label',
    'a11y__aria_nav_primary_on',
    'a11y__aria_nav_primary_label',
    'a11y__aria_nav_footer_on',
    'a11y__aria_nav_footer_label',
    'a11y__aria_copyright_on',
    'a11y__aria_copyright_label',
    'a11y__aria_main_on',
    'a11y__aria_main_label',
    'a11y__aria_sidebar_first_on',
    'a11y__aria_sidebar_first_label',
    'a11y__aria_sidebar_second_on',
    'a11y__aria_sidebar_second_label',
    'a11y__skip_header_on',
    'a11y__skip_navigation_on',
    'a11y__skip_main_on',
    'a11y__skip_footer_on',
  ];

  /**
   * The settings whose form field is absent until a block is placed.
   *
   * @var list<string>
   */
  private const REGION_GATED_KEYS = [
    'a11y__aria_hero_on',
    'a11y__aria_hero_label',
    'a11y__aria_highlight_on',
    'a11y__aria_highlight_label',
    'a11y__aria_top_on',
    'a11y__aria_top_label',
    'a11y__aria_bottom_on',
    'a11y__aria_bottom_label',
    'a11y__aria_footer_on',
    'a11y__aria_footer_label',
    'a11y__aria_nav_offcanvas_on',
    'a11y__aria_nav_offcanvas_label',
  ];

  /**
   * The settings that live on the two Global tabs rather than on a region.
   *
   * Reachable on every install.
   *
   * @var list<string>
   */
  private const GLOBAL_TAB_KEYS = [
    'a11y__broken_image_placeholder_on',
    'a11y__broken_image_placeholder_message',
    'a11y__aaa_on',
  ];

  /**
   * Twenty-one of the thirty-three settings are reachable out of the box.
   *
   * The two Global fields and the broken-image pair need no region; the rest
   * ride on regions apex_theme fills by default. Counted as well as listed, so
   * an added field without an entry here fails.
   */
  public function testTheReachableFieldsAreOnTheFormOutOfTheBox(): void {
    $this->loginAsThemeAdmin();
    $assert = $this->assertSession();
    $assert->statusCodeEquals(200);

    foreach (self::REACHABLE_KEYS as $key) {
      $assert->fieldExists($key);
    }
    foreach (self::GLOBAL_TAB_KEYS as $key) {
      $assert->fieldExists($key);
    }
    self::assertCount(18, self::REACHABLE_KEYS);
  }

  /**
   * Twelve settings have no field until an unrelated block is placed.
   *
   * The absence is asserted first, then two of the twelve appear once a block
   * is placed in the hero region, which shows this is region wiring rather than
   * a missing form section.
   */
  public function testTwelveSettingsAreUnreachableUntilARegionIsUsed(): void {
    $this->loginAsThemeAdmin();
    $assert = $this->assertSession();

    foreach (self::REGION_GATED_KEYS as $key) {
      $assert->fieldNotExists($key);
    }
    self::assertCount(12, self::REGION_GATED_KEYS);

    $this->placeBlockInRegion('hero', 'a11y_hero');
    $this->drupalGet('admin/appearance/settings/apex_theme');

    $assert->fieldExists('a11y__aria_hero_on');
    $assert->fieldExists('a11y__aria_hero_label');
    // The other four regions are still empty, so still absent.
    $assert->fieldNotExists('a11y__aria_highlight_on');
    $assert->fieldNotExists('a11y__aria_top_on');
  }

  /**
   * The feature provider declares every setting the module owns.
   *
   * SettingsOwnershipValidator falls back to the `a11y__` prefix, which would
   * hide a gap in the declaration. Asserted against the config schema rather
   * than a copied list, with the count stated beside it so a key deleted from
   * both would not pass silently.
   */
  public function testTheProviderDeclaresEveryOwnedSetting(): void {
    $declared = (new ApexA11yFeatureProvider())->getSettingsKeys();
    $schemaKeys = array_keys(
      $this->container->get('config.typed')
        ->getDefinition('apex_apex_a11y.theme_settings')['mapping'],
    );

    self::assertCount(33, $schemaKeys);
    self::assertEqualsCanonicalizing($schemaKeys, $declared);
    // Explicitly, because these three are the newest features.
    foreach (self::GLOBAL_TAB_KEYS as $key) {
      self::assertContains($key, $declared);
    }
    // And the 33 are the reachable 18, the region-gated 12 and those three.
    self::assertEqualsCanonicalizing(
      array_merge(
        self::REACHABLE_KEYS,
        self::REGION_GATED_KEYS,
        self::GLOBAL_TAB_KEYS,
      ),
      $declared,
    );
  }

  /**
   * Three skip-link checkboxes are pre-checked against the module's defaults.
   *
   * The `#default_value` fallback (`SKIP_LINK_DEFAULTS`) is only reached when
   * the setting is unset, and apex_theme ships all four. Asserted against the
   * constants directly, so the test fails if either side changes.
   */
  public function testTheSkipCheckboxesShowTheThemesValuesNotTheModules(): void {
    $this->loginAsThemeAdmin();
    $assert = $this->assertSession();

    $assert->checkboxChecked('a11y__skip_header_on');
    $assert->checkboxChecked('a11y__skip_navigation_on');
    $assert->checkboxChecked('a11y__skip_main_on');
    $assert->checkboxChecked('a11y__skip_footer_on');

    self::assertFalse(
      ApexA11yDefaults::SKIP_LINK_DEFAULTS['a11y__skip_header_on'],
    );
    self::assertFalse(
      ApexA11yDefaults::SKIP_LINK_DEFAULTS['a11y__skip_navigation_on'],
    );
    self::assertFalse(
      ApexA11yDefaults::SKIP_LINK_DEFAULTS['a11y__skip_footer_on'],
    );
  }

  /**
   * A stored value comes back as the field's default on the next visit.
   *
   * The read side of every `#default_value`, checked for one checkbox and one
   * textfield in two locations, since four methods build the pairs.
   */
  public function testStoredValuesComeBackAsFormDefaults(): void {
    $this->setA11ySettings([
      ['a11y__aria_copyright_on', TRUE],
      ['a11y__aria_copyright_label', 'Legal information'],
      ['a11y__aaa_on', TRUE],
    ]);
    $this->loginAsThemeAdmin();
    $assert = $this->assertSession();

    $assert->checkboxChecked('a11y__aria_copyright_on');
    $assert->fieldValueEquals(
      'a11y__aria_copyright_label',
      'Legal information',
    );
    $assert->checkboxChecked('a11y__aaa_on');
  }

  /**
   * A submit writes every reachable value straight through to config.
   *
   * Asserts that the flat field names land on the flat config keys the hooks
   * read, across three form locations; a one-way mismatch would leave a
   * control that changes nothing.
   */
  public function testASubmitWritesTheValuesThroughToConfig(): void {
    $this->loginAsThemeAdmin();
    $this->submitSettingsForm([
      'a11y__aria_header_on' => 1,
      'a11y__aria_header_label' => 'Masthead',
      'a11y__aria_main_on' => 1,
      'a11y__aria_main_label' => 'Article',
      'a11y__skip_footer_on' => 0,
      'a11y__aaa_on' => 1,
    ]);

    self::assertTrue((bool) $this->storedSetting('a11y__aria_header_on'));
    self::assertSame(
      'Masthead',
      $this->storedSetting('a11y__aria_header_label'),
    );
    self::assertTrue((bool) $this->storedSetting('a11y__aria_main_on'));
    self::assertSame('Article', $this->storedSetting('a11y__aria_main_label'));
    self::assertFalse((bool) $this->storedSetting('a11y__skip_footer_on'));
    self::assertTrue((bool) $this->storedSetting('a11y__aaa_on'));
  }

  /**
   * Unchecking a label toggle clears the label it gated.
   *
   * Three submits: name the landmark, turn it off, turn it back on. The value
   * must not survive the middle one, or re-checking the box silently restores
   * a label the builder meant to discard. The third submit makes the reset
   * observable in the browser; `_nav-primary` has no template default, so the
   * wrapper is left unnamed. The config assertions are the primary proof.
   */
  public function testUncheckingALabelToggleClearsItsLabel(): void {
    $this->loginAsThemeAdmin();
    $this->submitSettingsForm([
      'a11y__aria_nav_primary_on' => 1,
      'a11y__aria_nav_primary_label' => 'Site sections',
    ]);
    self::assertSame(
      'Site sections',
      $this->storedSetting('a11y__aria_nav_primary_label'),
    );

    // INVERTED 2026-10-10 (Plan A, B4): the reset writes the default and the
    // default dropper then clears it, so the key is absent, not ''. Asserted
    // on the stored KEYS: `storedSetting()` returns NULL for a key stored as
    // NULL too, so it cannot tell "dropped" from "kept as null".
    $this->submitSettingsForm(['a11y__aria_nav_primary_on' => 0]);
    $stored = $this->storedKeysWithPrefix('a11y__');
    self::assertNotContains('a11y__aria_nav_primary_on', $stored);
    self::assertNotContains('a11y__aria_nav_primary_label', $stored);

    $this->submitSettingsForm(['a11y__aria_nav_primary_on' => 1]);
    self::assertNotContains(
      'a11y__aria_nav_primary_label',
      $this->storedKeysWithPrefix('a11y__'),
    );
    $this->drupalGet('<front>');

    // `ariaLabelOf()` returns NULL for a missing element too, so assert the
    // region still renders.
    $this->assertSession()->elementExists('css', '#nav-primary');
    self::assertNull(
      $this->ariaLabelOf('nav-primary'),
      'With the label cleared, the gated landmark is left unnamed rather '
      . 'than falling back to a default it no longer ships.',
    );
  }

  /**
   * Unchecking the broken-image toggle clears the message it gated.
   *
   * The pair that is not an ARIA label, so the reset is the module's pattern
   * rather than one field. The message is also the one value that reaches
   * `drupalSettings`.
   */
  public function testUncheckingTheBrokenImageToggleClearsItsMessage(): void {
    $this->loginAsThemeAdmin();
    $this->submitSettingsForm([
      'a11y__broken_image_placeholder_on' => 1,
      'a11y__broken_image_placeholder_message' => 'Image unavailable',
    ]);
    self::assertSame(
      'Image unavailable',
      $this->storedSetting('a11y__broken_image_placeholder_message'),
    );

    // INVERTED 2026-10-10 (Plan A, B4): cleared, not stored as '' or NULL.
    $this->submitSettingsForm(['a11y__broken_image_placeholder_on' => 0]);
    $stored = $this->storedKeysWithPrefix('a11y__');
    self::assertNotContains('a11y__broken_image_placeholder_on', $stored);
    self::assertNotContains('a11y__broken_image_placeholder_message', $stored);
  }

  /**
   * A toggle left ON keeps its value — the reset only fires on unchecking.
   *
   * Counter-assertion: a handler that cleared unconditionally would pass the
   * two above while deleting every label on save.
   */
  public function testALabelSurvivesASaveWithItsToggleStillOn(): void {
    $this->loginAsThemeAdmin();
    $this->submitSettingsForm([
      'a11y__aria_header_on' => 1,
      'a11y__aria_header_label' => 'Masthead',
    ]);

    $this->submitSettingsForm(['a11y__aria_main_on' => 1]);
    self::assertSame(
      'Masthead',
      $this->storedSetting('a11y__aria_header_label'),
    );
  }

  /**
   * The emitted `maxlength` is the schema's bound and the module's constant.
   *
   * Three statements of one bound are asserted equal: the attribute a browser
   * receives, the schema definition core validates against, and the constant
   * both derive from. The rendered attribute is used rather than the form
   * array because it is what binds the browser.
   */
  public function testTheLabelMaxlengthMatchesTheSchemaBound(): void {
    $this->loginAsThemeAdmin();
    $expected = (string) ApexA11yDefaults::TEXT_MAXLENGTH;

    $field = $this->getSession()->getPage()
      ->findField('a11y__aria_header_label');
    self::assertNotNull($field);
    self::assertSame($expected, $field->getAttribute('maxlength'));

    $message = $this->getSession()->getPage()
      ->findField('a11y__broken_image_placeholder_message');
    self::assertNotNull($message);
    self::assertSame($expected, $message->getAttribute('maxlength'));

    $schema = $this->container->get('config.typed')
      ->getDefinition('apex_apex_a11y.theme_settings');
    $mapping = $schema['mapping'];
    self::assertSame(
      ApexA11yDefaults::TEXT_MAXLENGTH,
      $mapping['a11y__aria_header_label']['constraints']['Length']['max'],
    );
    self::assertSame(
      ApexA11yDefaults::TEXT_MAXLENGTH,
      $mapping['a11y__broken_image_placeholder_message']['constraints']['Length']['max'],
    );
  }

  /**
   * The longest label the schema allows does not block the next form save.
   *
   * A value the schema allowed but `#maxlength` refused (written by config
   * import) would come back as the field's `#default_value` and block an
   * unrelated save. The window is now empty, so the test takes the boundary
   * value: a label of exactly TEXT_MAXLENGTH characters reaches the page intact
   * and leaves the form saveable.
   */
  public function testTheLongestSchemaLegalLabelLeavesTheFormSaveable(): void {
    $label = str_repeat('a', ApexA11yDefaults::TEXT_MAXLENGTH);
    $this->setA11ySettings([
      ['a11y__aria_header_on', TRUE],
      ['a11y__aria_header_label', $label],
    ]);

    // Legal per the schema, and it reaches the page intact.
    $this->drupalGet('<front>');
    self::assertSame($label, $this->ariaLabelOf('header'));

    // And the next save of an unrelated setting goes through.
    $this->loginAsThemeAdmin();
    $this->submitSettingsForm(['a11y__aaa_on' => 1]);
    $this->assertSession()->pageTextNotContains('cannot be longer than');
    self::assertTrue((bool) $this->storedSetting('a11y__aaa_on'));
    // The untouched label survived the save it used to block.
    self::assertSame($label, $this->storedSetting('a11y__aria_header_label'));
  }

  /**
   * Saving the form does not write the AAA explanatory copy into config.
   *
   * A '#type' => 'item' is an input in core ('#input' => TRUE,
   * Element/Item.php:25-27), so it would store `a11y_aaa_intro: ''` in
   * {theme}.settings, a key with no schema that SettingsOwnershipValidator
   * (which only evaluates keys containing '__') cannot see. Both halves are
   * asserted: the key is absent and the copy still renders.
   */
  public function testTheAaaIntroCopyIsNotAConfigKey(): void {
    $this->loginAsThemeAdmin();
    $this->assertSession()->pageTextContains('WCAG 2.5.8 Target Size');

    $this->submitSettingsForm(['a11y__aaa_on' => 1]);
    $this->assertSession()->pageTextContains('WCAG 2.5.8 Target Size');

    $raw = $this->config('apex_theme.settings')->getRawData();
    self::assertArrayNotHasKey('a11y_aaa_intro', $raw);
  }

  /**
   * The checkbox title names exactly what the bundle does, not "WCAG AAA".
   *
   * The bundle covers only 2.5.5 target size and a thicker focus ring, so the
   * title names both and avoids a blanket "WCAG AAA" phrase that could read as
   * full AAA conformance.
   */
  public function testTheAaaCheckboxTitleNamesWhatItCoversOnly(): void {
    $this->loginAsThemeAdmin();
    $this->assertSession()->pageTextContains('Enable larger touch targets (WCAG 2.5.5) and a thicker focus ring on every device');
    $this->assertSession()->pageTextNotContains('Enable WCAG AAA enhancements on every device');
  }

  /**
   * The AAA opt-in survives a round trip through the form to the page.
   *
   * The one setting in this module that is a pure library switch with no label
   * beside it, so its whole contract is form → config → `page_attachments`.
   */
  public function testTheAaaOptInRoundTripsToTheStylesheet(): void {
    $this->loginAsThemeAdmin();
    $this->submitSettingsForm(['a11y__aaa_on' => 1]);

    $this->drupalGet('<front>');
    self::assertTrue($this->pageHasAsset('apex-a11y-aaa.css'));

    $this->submitSettingsForm(['a11y__aaa_on' => 0]);
    $this->drupalGet('<front>');
    self::assertFalse($this->pageHasAsset('apex-a11y-aaa.css'));
  }

  /**
   * A skip link switched off in the form disappears from the page.
   *
   * The end-to-end pass for the feature a keyboard user actually meets: the
   * checkbox, core's write, the hook's read, the theme's `if`, and the anchor
   * in the partial at the other end of the document.
   */
  public function testASkipLinkSwitchedOffInTheFormLeavesThePage(): void {
    $this->loginAsThemeAdmin();
    $this->submitSettingsForm(['a11y__skip_header_on' => 0]);

    $this->drupalGet('<front>');
    self::assertNotContains('#header-content', $this->skipLinkHrefs());
    $this->assertSession()->elementNotExists('css', 'a#header-content');
  }

  /**
   * An untouched save stores none of this module's settings.
   *
   * Without the default dropper one save copied every rendered default into
   * apex_theme.settings. With the keys cleared first the check also pins
   * form default == schema default for every field on the form.
   */
  public function testAnUntouchedSaveStoresNoneOfTheModulesKeys(): void {
    $this->clearKeysWithPrefix('a11y__');
    $this->loginAsThemeAdmin();

    $this->assertUntouchedSaveStoresNothing('a11y__', [
      'a11y__skip_main_on',
      'a11y__aaa_on',
      'a11y__aria_header_label',
      'a11y__broken_image_placeholder_message',
    ]);
  }

  /**
   * A real choice is stored, including unticking a box that defaults on.
   *
   * The counter-assertion to the untouched save: a dropper that dropped
   * everything would pass it. `a11y__skip_main_on` defaults to TRUE, so
   * unticking it must store FALSE rather than be dropped.
   */
  public function testARealChoiceSurvivesTheDefaultDropper(): void {
    $this->clearKeysWithPrefix('a11y__');
    $this->loginAsThemeAdmin();
    $this->submitSettingsForm([
      'a11y__skip_main_on' => 0,
      'a11y__aaa_on' => 1,
    ]);

    self::assertFalse($this->storedSetting('a11y__skip_main_on'));
    self::assertTrue($this->storedSetting('a11y__aaa_on'));
    // And only those two: every other field was left at its default.
    self::assertSame(
      ['a11y__aaa_on', 'a11y__skip_main_on'],
      $this->storedKeysWithPrefix('a11y__'),
    );
  }

}
