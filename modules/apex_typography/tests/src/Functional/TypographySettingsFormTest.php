<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_typography\Functional;

use Drupal\apex\Form\ApexFormLocation;
use Drupal\apex_typography\ApexTypographyDefaults;
use Drupal\block\Entity\Block;
use Drupal\Tests\apex\Functional\ApexThemeBrowserTestBase;
use Drupal\Tests\apex_typography\Traits\ApexTypographyFixtureTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The form half: what a site builder can actually reach, and what it stores.
 *
 * `apex_typography` ships nine controls across three tabs, and where each one
 * lands decides whether it exists at all. Two structural facts shape the class.
 *
 * **Only four of the nine are unconditional.** The base font size, the line
 * height and the date format go into `GLOBAL_TYPOGRAPHY_CONTENT`, a global tab
 * with no region dependency, as does the fluid-auto checkbox. The other five —
 * the site-name pair with its unit and auto toggle, and the page-title pair
 * with its unit and auto toggle — go into the **header** and **title** region
 * accordions, and `ThemeSettingsHelper::getOrganizedRegions()` only lists a
 * region as a "single" once `regionHasEnabledBlocks()` is TRUE for it. Empty
 * the header of blocks and the site-name control is gone from the form while
 * the stored value keeps driving the emitted CSS — a control can disappear here
 * without its effect disappearing, which is the opposite of `apex_display`,
 * where the region and the control vanish together.
 *
 * **Without JavaScript the unit dropdown is a display, not an input.**
 * `DimensionFieldBuilder` computes each number element's `#min`/`#max` from the
 * unit the page was *rendered* with, and the shared `apex-admin-dimension.js`
 * is what keeps those bounds in lockstep as the dropdown changes. Those
 * rendered bounds are a browser constraint only; the server-side gate resolves
 * the bound from the unit that was actually posted, so a non-JS submit that
 * flips to rem and types a rem-sized number is measured against the rem range
 * and accepted — `testTheBoundIsResolvedFromTheSubmittedUnit()`.
 *
 * FINDING (b) is **FIXED** (row 38 OPEN 3). It was: **the custom
 * `#element_validate` replaces core's number validation.**
 * `FormBuilder::doBuildForm()` merges element defaults with `$element +=
 * $info`, so an element that already declares `#element_validate` never
 * receives `Number::getInfo()`'s `validateNumber` callback — the only thing
 * that enforces `#min`, `#max` and `#step` server-side. All five of this
 * module's number elements passed their own callback, so all five advertised a
 * ceiling nothing checked, and nothing rendered wrong because the render path
 * clamps on the way out — the symptom was config that disagreed with the page.
 * The three dimension fields now carry the parent's `DimensionValueValidator`,
 * which is unit-aware where core's callback is not. **The unitless line height
 * still has browser-side bounds only**, because it has no `DimensionFieldRange`
 * to measure against; that residue is filed on row 37.
 *
 * NO FIX. One finding, filed not fixed — the maintainer's call:
 *
 * FINDING (a): **an Auto toggle never resets the values it gates.** This module
 * ships no submit handler at all. Re-checking "Site Name Size — Auto" leaves
 * `typography__site_name_font_size_sm`/`_lg` exactly as they were, so
 * unchecking it later silently restores numbers the site builder last saw an
 * unknown time ago — the shape rule 27a exists to prevent, and the rule's
 * stated remedy ("derive the checkbox from the stored values") cannot apply
 * here, because there is no font size that means "auto". The gated data is
 * config, not unrecoverable editor content, so the `apex_width` lock exception
 * does not apply either.
 * `testReCheckingAnAutoToggleLeavesTheManualSizesStored()` pins today's
 * behavior so a decision either way shows up as a failing test.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_typography')]
#[RunTestsInSeparateProcesses]
final class TypographySettingsFormTest extends ApexThemeBrowserTestBase {

  use ApexTypographyFixtureTrait;

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex_typography', 'block'];

  /**
   * The four controls that live on a tab with no region dependency.
   *
   * @var list<string>
   */
  private const GLOBAL_FIELDS = [
    'typography__fluid_auto_on',
    'typography__base_size_value',
    'typography__base_size_unit',
    'typography__line_height',
    'typography__date_format',
  ];

  /**
   * The five controls that exist only while their region has blocks.
   *
   * Each is paired with the region whose accordion carries it, so a failure
   * names the region rather than only the missing field.
   *
   * @var list<array{string, string}>
   */
  private const REGION_FIELDS = [
    ['typography__site_name_auto_on', 'header'],
    ['typography__site_name_font_size_sm', 'header'],
    ['typography__site_name_font_size_lg', 'header'],
    ['typography__site_name_unit', 'header'],
    ['typography__title_auto_on', 'title'],
    ['typography__title_font_size_sm', 'title'],
    ['typography__title_font_size_lg', 'title'],
    ['typography__title_unit', 'title'],
  ];

  /**
   * The global controls render on a stock install, with no blocks placed.
   */
  public function testTheGlobalControlsRenderWithoutAnyRegionContent(): void {
    $this->loginAsThemeAdmin();

    $assert = $this->assertSession();
    $assert->statusCodeEquals(200);
    foreach (self::GLOBAL_FIELDS as $field) {
      $assert->fieldExists($field);
    }
  }

  /**
   * The site-name and title controls disappear with their region's blocks.
   *
   * The structural fact the tab layout rests on, and it is not this module's
   * decision: `getOrganizedRegions()` builds a single-region accordion only for
   * a region with enabled blocks, and `ApexFormLocation::addField()` returns
   * FALSE silently when its target is missing. The second half of the assertion
   * is the part that matters — the global controls are untouched, so this is
   * the region gate and not a form that failed to build.
   */
  public function testTheRegionControlsDisappearWithTheirRegionsBlocks(): void {
    $this->loginAsThemeAdmin();

    $assert = $this->assertSession();
    foreach (self::REGION_FIELDS as [$field, $region]) {
      $assert->fieldExists($field);
      $this->assertNotSame([], $this->blocksInRegion($region), $region);
    }

    $this->emptyRegion('header');
    $this->emptyRegion('title');
    $this->drupalGet(self::SETTINGS_FORM);

    foreach (self::REGION_FIELDS as [$field]) {
      $assert->fieldNotExists($field);
    }
    foreach (self::GLOBAL_FIELDS as $field) {
      $assert->fieldExists($field);
    }
  }

  /**
   * All three Auto toggles start on, because NULL reads as on.
   *
   * `isAutoOn()` treats an unsaved setting as TRUE in both the subscriber and
   * the CSS builder, so a site that has never opened this form gets the fluid
   * scale. The theme's own install config also stores TRUE for all three; this
   * asserts the rendered state, which is what a site builder sees whichever of
   * the two supplied it.
   */
  public function testTheThreeAutoTogglesStartOn(): void {
    $this->loginAsThemeAdmin();

    $assert = $this->assertSession();
    $assert->checkboxChecked('typography__fluid_auto_on');
    $assert->checkboxChecked('typography__site_name_auto_on');
    $assert->checkboxChecked('typography__title_auto_on');
  }

  /**
   * Each dimension field advertises the range this module owns.
   *
   * The numbers come from `ApexTypographyDefaults::PX_RANGES` rather than being
   * typed here, so the test pins the wiring — schema, form, render clamp and
   * admin JS all reading one owner — and not a second copy of the numbers.
   */
  public function testTheDimensionFieldsAdvertiseTheRangeThisModuleOwns(): void {
    $this->loginAsThemeAdmin();

    foreach (['typography__base_size', 'typography__site_name', 'typography__title'] as $field) {
      $range = ApexTypographyDefaults::dimensionRange(
        $field === 'typography__base_size' ? $field : $field . '_font_size'
      );
      $wrapper = $this->assertSession()->elementExists(
        'css',
        '[data-apex-typography-field="' . $field . '"]'
      );

      $this->assertSame((string) $range->minPx, $wrapper->getAttribute('data-apex-dim-min-px'), $field);
      $this->assertSame((string) $range->maxPx, $wrapper->getAttribute('data-apex-dim-max-px'), $field);
      $this->assertSame((string) $range->minRem, $wrapper->getAttribute('data-apex-dim-min-rem'), $field);
      $this->assertSame((string) $range->maxRem, $wrapper->getAttribute('data-apex-dim-max-rem'), $field);
    }
  }

  /**
   * Body text and display text are deliberately different domains.
   *
   * The base size is the root every other size derives from, so it stays in
   * readable-body territory; a site name or page title is display type that may
   * legitimately be very large. The ceilings must therefore differ — a future
   * "tidy-up" that collapses PX_RANGES to one shared pair would silently allow
   * a 200px body font, and this is the test that would stop it.
   */
  public function testBodyTextAndDisplayTextKeepSeparateCeilings(): void {
    $base = ApexTypographyDefaults::PX_RANGES['base'];
    $heading = ApexTypographyDefaults::PX_RANGES['heading'];

    $this->assertSame($base['min'], $heading['min']);
    $this->assertLessThan($heading['max'], $base['max']);

    $this->loginAsThemeAdmin();
    $this->assertSame(
      (string) $base['max'],
      $this->assertSession()
        ->elementExists('css', '[data-apex-typography-field="typography__base_size"]')
        ->getAttribute('data-apex-dim-max-px'),
    );
    $this->assertSame(
      (string) $heading['max'],
      $this->assertSession()
        ->elementExists('css', '[data-apex-typography-field="typography__title"]')
        ->getAttribute('data-apex-dim-max-px'),
    );
  }

  /**
   * A stored line height of 10 renders as the clamped maximum, not as 10.
   *
   * Not hypothetical: the retired module JS used to rewrite this unitless field
   * with the FONT SIZE bounds, so sites carry a line height of 10 against a 1-3
   * range. Emitting it verbatim makes the element invalid, which blocks
   * submission of the whole theme settings form — and because `#states` hides
   * the field while fluid auto is on, the browser cannot focus it to say why.
   * `TypographyFormBuilder::buildLineHeightField()` clamps for exactly this,
   * and the clamp is honest as well as defensive: `getLineHeight()` already
   * renders 10 as 3, so the form was showing a number the page never used.
   */
  public function testAStoredLineHeightAboveTheCeilingRendersClamped(): void {
    $this->setTypographySettings([
      ['typography__fluid_auto_on', FALSE],
      ['typography__line_height', 10.0],
    ]);
    $this->loginAsThemeAdmin();

    $this->assertSame(
      (string) ApexTypographyDefaults::LINE_HEIGHT_MAX,
      $this->assertSession()->fieldExists('typography__line_height')->getValue(),
    );
  }

  /**
   * The line height is hidden by #states while fluid auto is on.
   *
   * The pairing is deliberate: line height is a unitless multiplier, so it is
   * NOT part of the base font size dimension field — inside it, it would
   * inherit that field's px/rem bounds and be clamped to them on every unit
   * change. Being its own element is what makes this `#states` entry necessary.
   */
  public function testTheLineHeightIsHiddenByStatesWhileFluidAutoIsOn(): void {
    $this->loginAsThemeAdmin();

    $states = $this->assertSession()
      ->elementExists('css', '[data-drupal-selector="edit-typography-line-height"]')
      ->getAttribute('data-drupal-states');

    $this->assertIsString($states);
    $this->assertStringContainsString(
      ApexFormLocation::fieldNameToId('typography__fluid_auto_on'),
      $states,
    );
    $this->assertStringContainsString('checked', $states);
  }

  /**
   * A submitted decimal survives as a decimal.
   *
   * `DimensionValueValidator::preserveFloatValue()` exists because Drupal's
   * form processing can hand back a value that stores as an integer; the schema
   * types these keys as `float`, and a base size that arrives as 17 instead of
   * 17.5 is a silently wrong page. Both a whole-number-with-fraction and the
   * unitless line height are covered, since they take different paths to
   * storage — the line height carries only that one callback, having no range
   * to measure.
   */
  public function testASubmittedDecimalIsStoredAsADecimal(): void {
    $this->loginAsThemeAdmin();
    $this->submitForm([
      'typography__fluid_auto_on' => FALSE,
      'typography__base_size_value' => '17.5',
      'typography__line_height' => '1.7',
    ], 'Save configuration');

    $this->assertSame(17.5, $this->storedSetting('typography__base_size_value'));
    $this->assertSame(1.7, $this->storedSetting('typography__line_height'));
  }

  /**
   * FINDING (b), NOW FIXED: an out-of-range size is refused server-side.
   *
   * This test used to pin the defect. `#max` was advertised on the element, in
   * the `data-apex-dim-*` attributes and in the schema `Range`, and a posted
   * 999 sailed through all of them. The cause is one line of core:
   * `FormBuilder::doBuildForm()` does `$element += $info`, so a render array
   * that already declares `#element_validate` keeps its own and never receives
   * `Number::getInfo()`'s `[[Number::class, 'validateNumber']]` — the only
   * thing that enforces `#min`/`#max` server-side. Every field here declares
   * one, so every field lost the check, and the symptom was invisible: the
   * render path clamped 999 to 32 on the way to the style tag, so config said
   * one thing and the page said another.
   *
   * The fix is the parent's
   * `DimensionValueValidator::validateDimensionValue()`, not core's callback —
   * core compares against the `#min`/`#max` built for the STORED unit, which
   * rejects a legitimate rem value (see the rem test below).
   *
   * The assertions walk the whole way: refused with an error, and the value
   * seeded beforehand still standing. Seeding is what makes the last assertion
   * mean something — reading back the install default would also pass on a site
   * that had simply never stored the key.
   */
  public function testAnOutOfRangeSizeIsRefusedServerSide(): void {
    $this->setTypographySettings([['typography__base_size_value', 18.0]]);
    $this->loginAsThemeAdmin();
    $this->submitForm([
      'typography__fluid_auto_on' => FALSE,
      'typography__base_size_value' => '999',
    ], 'Save configuration');

    // statusMessageCONTAINS, never statusMessageExists: with a type and no
    // message core's selector is '//div[@data-drupal-messages]//div[@aria-label
    // ="Error message"]' (WebAssert.php:942-946), and apex_theme labels its
    // messages with aria-labelledby like Claro and Olivero do — so the "exists"
    // form can never match here and the "not exists" form always passes,
    // asserting nothing. The message form takes core's other branch, which
    // accepts either attribute (:929-935). Asserting through the container
    // rather than pageTextContains() is what proves a site builder is SHOWN
    // this, not merely that the string is somewhere in the response.
    $this->assertSession()
      ->statusMessageContains('Enter 32 or less when using px.', 'error');
    $this->assertSame(
      18.0,
      $this->storedSetting('typography__base_size_value'),
      'The refused value must not reach storage.',
    );
  }

  /**
   * A non-numeric size is refused rather than stored as a zero nobody typed.
   *
   * `preserveFloatValue()` casts to float, and `(float) 'abc'` is `0.0` — so
   * without the numeric check that went missing with `validateNumber`, a
   * scripted POST stores a zero that looks like an ordinary out-of-range number
   * afterwards. This is the half of the gate that has no `#min`/`#max` in it.
   */
  public function testANonNumericSizeIsRefused(): void {
    $this->setTypographySettings([['typography__base_size_value', 18.0]]);
    $this->loginAsThemeAdmin();
    $this->submitForm([
      'typography__fluid_auto_on' => FALSE,
      'typography__base_size_value' => 'abc',
    ], 'Save configuration');

    $this->assertSession()->statusMessageContains('Enter a number.', 'error');
    $this->assertSame(
      18.0,
      $this->storedSetting('typography__base_size_value'),
      'A non-numeric POST must not store as the 0.0 the float cast makes.',
    );
  }

  /**
   * The bound is resolved from the SUBMITTED unit, not the page-load one.
   *
   * This is why the fix could not be core's `validateNumber`.
   * `DimensionFieldBuilder` renders `#min`/`#max` for the unit the page was
   * built with — px here, so 8..32 — and the shared admin JS flips the dropdown
   * and converts. Core would then measure a perfectly ordinary `1.5rem` against
   * the px minimum of 8 and reject it. `DimensionValueValidator` reads the
   * sibling unit select and asks the field's own `DimensionFieldRange` for that
   * unit's bounds instead: 0.5..2 for rem.
   *
   * Both directions are asserted, because an accept on its own would also pass
   * if the validator were doing nothing at all: 1.5rem is accepted, and 3rem —
   * inside the px range, outside the rem one — is refused.
   */
  public function testTheBoundIsResolvedFromTheSubmittedUnit(): void {
    $this->loginAsThemeAdmin();
    $this->submitForm([
      'typography__base_size_unit' => 'rem',
      'typography__base_size_value' => '1.5',
    ], 'Save configuration');

    // NOT statusMessageNotExists('error') — see the sibling test: under
    // apex_theme that form of the helper always passes and asserts nothing.
    // The storage assertions below are what actually prove acceptance.
    $this->assertSession()->statusMessageNotContains('Enter', 'error');
    $this->assertSame('rem', $this->storedSetting('typography__base_size_unit'));
    $this->assertSame(1.5, $this->storedSetting('typography__base_size_value'));

    $this->submitForm([
      'typography__base_size_unit' => 'rem',
      'typography__base_size_value' => '3',
    ], 'Save configuration');

    $this->assertSession()
      ->statusMessageContains('Enter 2 or less when using rem.', 'error');
    $this->assertSame(1.5, $this->storedSetting('typography__base_size_value'));
  }

  /**
   * The date format select offers None plus this module's three formats.
   *
   * The three `apex_date_*` entities are optional config this module installs,
   * and `getDateFormatOptions()` formats a live timestamp with each, so a
   * missing entity would show up as an empty example rather than an error.
   * 'none' is the documented escape hatch back to Drupal's own format.
   */
  public function testTheDateFormatSelectOffersNonePlusTheApexFormats(): void {
    $this->loginAsThemeAdmin();

    $select = $this->assertSession()->selectExists('typography__date_format');
    foreach (['none', 'apex_date_s', 'apex_date_m', 'apex_date_l'] as $option) {
      $this->assertSession()->optionExists('typography__date_format', $option);
    }
    $this->assertSame(
      ApexTypographyDefaults::DATE_FORMAT,
      $select->getValue(),
    );
  }

  /**
   * Re-checking an Auto toggle restores the manual sizes to their defaults.
   *
   * Rule 27a says a feature toggle must reset the values it gates, because
   * `#states` is client-side only — the hidden inputs still POST, and a value
   * that outlives its toggle reappears when the box is re-checked. Here the
   * toggle is inverted (Auto ON means the manual sizes are inert), as in
   * apex_width. The defaults ship in the theme's install config, so "reset"
   * stores the default rather than deleting the key.
   *
   * The assertions walk it in the order a site builder would hit it: store
   * manual sizes, turn Auto back on, confirm the sizes went back to the
   * defaults, then confirm the defaults are what the form offers again.
   * Inverted from the test that locked the old behavior in (bug-class audit
   * C3, finding (a)).
   */
  public function testReCheckingAnAutoToggleResetsTheManualSizes(): void {
    $this->setTypographySettings([
      ['typography__site_name_auto_on', FALSE],
      ['typography__site_name_font_size_sm', 19.0],
      ['typography__site_name_font_size_lg', 41.0],
      // Control: line_height is gated by fluid_auto_on, not site_name_auto_on,
      // so fluid Auto is stored OFF here and the site-name reset must leave it.
      ['typography__fluid_auto_on', FALSE],
      ['typography__line_height', 1.9],
    ]);

    $this->loginAsThemeAdmin();
    $this->submitForm([
      'typography__site_name_auto_on' => TRUE,
    ], 'Save configuration');

    $this->assertSame(
      1.9,
      $this->storedSetting('typography__line_height'),
      'The Auto reset reached a setting the toggle does not gate.',
    );

    $this->assertTrue($this->storedSetting('typography__site_name_auto_on'));
    $this->assertSame(
      ApexTypographyDefaults::SITE_NAME_SM,
      $this->storedSetting('typography__site_name_font_size_sm'),
      'The manual size outlived its checked Auto toggle (rule 27a).',
    );
    $this->assertSame(ApexTypographyDefaults::SITE_NAME_LG, $this->storedSetting('typography__site_name_font_size_lg'));
    $this->assertSame(ApexTypographyDefaults::SIZE_UNIT, $this->storedSetting('typography__site_name_unit'));

    $this->drupalGet(self::SETTINGS_FORM);
    $this->assertSame(
      (string) (int) ApexTypographyDefaults::SITE_NAME_SM,
      $this->assertSession()->fieldExists('typography__site_name_font_size_sm')->getValue(),
    );
  }

  /**
   * Every key the form writes is a key the schema declares.
   *
   * The theme settings form stores `$form_state` values verbatim, and this
   * module's keys are typed only because the parent's `ApexConfigSchemaInfo`
   * merges every `apex_*.theme_settings` fragment into `apex_theme.settings` by
   * naming convention. A field whose name drifts from its schema key therefore
   * stores untyped, with its Range never evaluated and nothing logged.
   */
  public function testEveryFieldOnTheFormIsAKeyTheSchemaDeclares(): void {
    $schema = $this->typographySettingsSchema();
    $this->loginAsThemeAdmin();

    $assert = $this->assertSession();
    foreach (self::GLOBAL_FIELDS as $field) {
      $assert->fieldExists($field);
      $this->assertArrayHasKey($field, $schema, $field);
    }
    foreach (self::REGION_FIELDS as [$field]) {
      $assert->fieldExists($field);
      $this->assertArrayHasKey($field, $schema, $field);
    }
  }

  /**
   * The blocks currently enabled in a region of the APEX theme.
   *
   * @param string $region
   *   The region machine name.
   *
   * @return array<string, \Drupal\block\BlockInterface>
   *   The matching block entities, keyed by ID.
   */
  private function blocksInRegion(string $region): array {
    $storage = $this->container->get('entity_type.manager')->getStorage('block');
    $storage->resetCache();

    return $storage->loadByProperties([
      'theme' => 'apex_theme',
      'region' => $region,
    ]);
  }

  /**
   * Deletes every block in a region so the region stops being a "single".
   *
   * @param string $region
   *   The region machine name.
   */
  private function emptyRegion(string $region): void {
    foreach ($this->blocksInRegion($region) as $block) {
      assert($block instanceof Block);
      $block->delete();
    }
    $this->rebuildAll();
  }

}
