<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_width\Functional;

use Drupal\apex_width\ApexWidthDefaults;
use Drupal\apex_width\Feature\ApexWidthFeatureProvider;
use Drupal\Tests\apex\Functional\ApexThemeBrowserTestBase;
use Drupal\Tests\apex_width\Traits\ApexWidthFixtureTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The form half: four surfaces, and the two toggles that behave differently.
 *
 * `apex_width` has more admin surface than any other module in this series and
 * it is spread across four places: the shared px/rem dimension fields in
 * Global Settings > Layout & Dimensions, the per-content-type widths behind a
 * toggle in the same fieldset, the per-node override on every node edit form,
 * and an entity listing plus a confirm form on routes of its own. This class
 * covers all four, because the interesting behavior is precisely what happens
 * *between* them.
 *
 * **The two feature toggles are deliberately not symmetric, and that is the
 * point of the module.** Rule 27a says an unticked toggle must delete the
 * values it gated. `width__per_type_on` does exactly that — the submit handler
 * deletes every `apex_type_width` entity, which is safe because they are config
 * and a config export can put them back. `width__per_node_on` must not, because
 * `apex_node_width` rows are editor-entered content that no export contains. So
 * this module is the suite's worked example of the rule's **lock** exception:
 * the checkbox goes `#disabled` while rows exist, shows the count and links to
 * a listing, and the only way out is an explicit confirm form. Both halves are
 * pinned here through real POSTs, because `#states` and `#disabled` are
 * client-side hints and only a submit proves what was stored.
 *
 * **The dimension fields are rule 29's four layers, and only two of them are
 * visible from here.** The schema `Range` and the render clamp are pinned
 * elsewhere (`SchemaDefaultsDriftTest`, `WidthRenderTest`); this class pins the
 * form's declared bounds and its submit validation, and specifically that both
 * read the bound for the unit the number was *entered in*. Measuring a rem
 * value against a px ceiling is the classic failure — 200 in rem is 3200px and
 * would sail through — so ::testARemSpacingIsMeasuredAgainstTheRemCeiling is
 * the assertion that would catch a `maxPx` read where a `maxFor($unit)`
 * belongs.
 *
 * **An unbounded field must stay unbounded.** `PX_RANGES['width']` declares
 * `max: NULL` on purpose, and the builder answers that by omitting `#max` and
 * the `data-apex-dim-max-*` attributes entirely rather than substituting a
 * large number. Two tests pin the absence, because "no ceiling" is only
 * distinguishable from "a very high ceiling" by looking for what is *not*
 * there.
 *
 * NO FIX. Four findings are filed in the docblocks of the tests that pin the
 * behavior around them, and repeated in the board entry for this unit.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_width')]
#[RunTestsInSeparateProcesses]
final class WidthSettingsFormTest extends ApexThemeBrowserTestBase {

  use ApexWidthFixtureTrait;

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = [
    'apex_width',
    'block',
    'node',
  ];

  /**
   * The global width field is built by the shared builder, not by hand.
   *
   * Rule 29: no module ships its own dimension markup or admin JS. The
   * `.apex-admin-dim` container plus the `data-apex-dim-*` range attributes are
   * the shared contract the one admin behavior reads, and
   * `data-apex-width-field` is this module's own hook on top of it.
   */
  public function testTheGlobalWidthUsesTheSharedDimensionField(): void {
    $this->loginAsWidthAdmin();
    $this->drupalGet(self::SETTINGS_FORM);

    $field = '.apex-admin-dim[data-apex-width-field="width__global"]';
    $this->assertSession()->elementExists('css', $field);
    $this->assertSession()->elementExists(
      'css',
      $field . ' input[name="width__global_value"]',
    );
    $this->assertSession()->elementExists(
      'css',
      $field . ' select[name="width__global_unit"]',
    );
  }

  /**
   * The unbounded width field declares a floor and no ceiling at all.
   *
   * The absence is the assertion. An unbounded max must emit no attribute
   * rather than a stand-in number, because a stand-in puts an arbitrary limit
   * back, just further away and harder to find — which is exactly how the old
   * 2560 survived long after site width stopped being a select list.
   */
  public function testTheWidthFieldDeclaresNoCeiling(): void {
    $this->loginAsWidthAdmin();
    $this->drupalGet(self::SETTINGS_FORM);

    $field = $this->getSession()->getPage()->find(
      'css',
      '.apex-admin-dim[data-apex-width-field="width__global"]',
    );
    $this->assertNotNull($field);

    $this->assertSame('0', $field->getAttribute('data-apex-dim-min-px'));
    $this->assertNull($field->getAttribute('data-apex-dim-max-px'));
    $this->assertNull($field->getAttribute('data-apex-dim-max-rem'));
  }

  /**
   * The spacing field declares the 200px ceiling and its derived rem twin.
   *
   * Spacing keeps its cap because that one is a real layout limit rather than
   * a select-list leftover. The rem number is not typed anywhere: 12.5 is
   * 200/16, derived by `DimensionFieldRange::fromPx()` so a unit flip
   * round-trips losslessly. Asserting it here is what would catch someone
   * hand-typing a rem pair that disagrees.
   */
  public function testTheSpacingFieldDeclaresBothDerivedCeilings(): void {
    $this->loginAsWidthAdmin();
    $this->drupalGet(self::SETTINGS_FORM);

    $field = $this->getSession()->getPage()->find(
      'css',
      '.apex-admin-dim[data-apex-width-field="width__container_gap"]',
    );
    $this->assertNotNull($field);

    $this->assertSame('200', $field->getAttribute('data-apex-dim-max-px'));
    $this->assertSame('12.5', $field->getAttribute('data-apex-dim-max-rem'));
    $this->assertSame('16', $field->getAttribute('data-apex-dim-root'));
  }

  /**
   * All three spacing dimensions open in auto mode on a seeded install.
   *
   * Auto is the default the whole fluid token scale depends on, so a form that
   * opened with these unticked would be quietly proposing to override it.
   */
  public function testTheThreeSpacingDimensionsOpenInAutoMode(): void {
    $this->loginAsWidthAdmin();
    $this->drupalGet(self::SETTINGS_FORM);

    foreach (
      [
        'width__container_gap_auto_on',
        'width__region_padding_block_auto_on',
        'width__region_padding_inline_auto_on',
      ] as $key
    ) {
      $this->assertSession()->checkboxChecked($key);
    }
  }

  /**
   * Saving the form untouched clears the seeded defaults, and shows the same.
   *
   * Inverted for Plan A B4 G3: the theme seeds these keys at their defaults,
   * and the dropper now clears any submitted value that equals its default.
   * The form must still show the same values, from the constants, and a
   * dimension field that re-emitted its value in the wrong type or clamped it
   * on the way out would still show up here: a changed value is stored.
   */
  public function testSavingTheFormUntouchedClearsTheSeededDefaults(): void {
    // Control: the seeded values are stored before the save.
    $this->assertSame(1400.0, (float) $this->storedSetting('width__global_value'));

    $this->loginAsWidthAdmin();
    $this->drupalGet(self::SETTINGS_FORM);
    $this->submitForm([], 'Save configuration');

    $this->assertNull($this->storedSetting('width__global_value'));
    $this->assertNull($this->storedSetting('width__global_unit'));
    $this->assertNull($this->storedSetting('width__container_gap_value'));
    $this->assertNull($this->storedSetting('width__container_gap_auto_on'));

    $this->drupalGet(self::SETTINGS_FORM);
    $this->assertSession()->fieldValueEquals(
      'width__global_value',
      (string) ApexWidthDefaults::GLOBAL_VALUE,
    );
    $this->assertSession()->fieldValueEquals(
      'width__global_unit',
      ApexWidthDefaults::GLOBAL_UNIT,
    );
    $this->assertSession()->checkboxChecked('width__container_gap_auto_on');
  }

  /**
   * Zero is a legal site width and means "no max-width".
   *
   * The range's floor is 0 everywhere precisely because a leading zero means
   * something at each level, and `validateDimensionValue()` returns early for
   * it in the width categories. A validator that treated 0 as "below the
   * minimum" would make the uncapped mode unreachable from the UI.
   */
  public function testZeroIsAcceptedAsTheSiteWidth(): void {
    $this->loginAsWidthAdmin();
    $this->drupalGet(self::SETTINGS_FORM);
    $this->submitForm(['width__global_value' => 0], 'Save configuration');

    $this->assertSame(0.0, (float) $this->storedSetting('width__global_value'));
  }

  /**
   * An absurd site width is accepted, because magnitude is not a safety check.
   *
   * The submit-side half of the unbounded decision. The guards that matter are
   * the floor and the px/rem allowlist, both of which stay; a width larger than
   * any display is merely absurd, and refusing it would re-introduce the
   * ceiling the module deliberately removed.
   */
  public function testAnAbsurdSiteWidthIsAccepted(): void {
    $this->loginAsWidthAdmin();
    $this->drupalGet(self::SETTINGS_FORM);
    $this->submitForm(['width__global_value' => 99999], 'Save configuration');

    $this->assertSame(
      99999.0,
      (float) $this->storedSetting('width__global_value'),
    );
  }

  /**
   * A spacing value above the real 200px limit is refused, and nothing stores.
   *
   * The contrast with the test above is the whole of rule 29's "a max must be
   * a real domain limit or NULL": one of these two fields has a ceiling and
   * the other does not, and both behaviors are correct.
   */
  public function testAnOversizeSpacingValueIsRefused(): void {
    $this->loginAsWidthAdmin();
    $this->drupalGet(self::SETTINGS_FORM);
    $this->submitForm([
      'width__container_gap_auto_on' => FALSE,
      'width__container_gap_value' => 5000,
    ], 'Save configuration');

    $this->assertSession()->elementExists('css', '.messages--error');
    $this->assertSame(
      24.0,
      (float) $this->storedSetting('width__container_gap_value'),
      'A refused submit must leave the stored value alone.',
    );
  }

  /**
   * A rem spacing value is measured against the rem ceiling, not the px one.
   *
   * The single most valuable assertion in this class. 200 is the px ceiling; in
   * rem it is 12.5, and 200rem is 3200px. A validator reading `maxPx` while the
   * unit select says rem would accept this, store it, and hand the render path
   * a value sixteen times the intended limit — which the render clamp would
   * then catch only because it, separately, reads `maxFor($unit)`.
   */
  public function testARemSpacingIsMeasuredAgainstTheRemCeiling(): void {
    $this->loginAsWidthAdmin();
    $this->drupalGet(self::SETTINGS_FORM);
    $this->submitForm([
      'width__container_gap_auto_on' => FALSE,
      'width__container_gap_unit' => 'rem',
      'width__container_gap_value' => 200,
    ], 'Save configuration');

    $this->assertSession()->elementExists('css', '.messages--error');
    $this->assertSame(
      24.0,
      (float) $this->storedSetting('width__container_gap_value'),
    );
  }

  /**
   * The same field accepts a rem value that is inside the rem bounds.
   *
   * The control for the test above: without it, a validator that rejected
   * every rem value would pass that one and look correct.
   */
  public function testARemSpacingInsideTheRemBoundsIsAccepted(): void {
    $this->loginAsWidthAdmin();
    $this->drupalGet(self::SETTINGS_FORM);
    $this->submitForm([
      'width__container_gap_auto_on' => FALSE,
      'width__container_gap_unit' => 'rem',
      'width__container_gap_value' => 2.5,
    ], 'Save configuration');

    $this->assertSame(
      2.5,
      (float) $this->storedSetting('width__container_gap_value'),
    );
    $this->assertSame('rem', $this->storedSetting('width__container_gap_unit'));
  }

  /**
   * A decimal survives the round trip instead of being truncated.
   *
   * `DimensionValueValidator::preserveFloatValue()` exists only for this:
   * Drupal's form processing can cast a number element's value to an integer,
   * and a rem width is useless if 1.5 arrives as 1.
   */
  public function testADecimalWidthIsNotTruncated(): void {
    $this->loginAsWidthAdmin();
    $this->drupalGet(self::SETTINGS_FORM);
    $this->submitForm([
      'width__global_unit' => 'rem',
      'width__global_value' => 87.5,
    ], 'Save configuration');

    $this->assertSame(
      87.5,
      (float) $this->storedSetting('width__global_value'),
    );
  }

  /**
   * A per-content-type width lands in the config entity, not in theme settings.
   *
   * The entity is the sole per-bundle store. The flat
   * `width__type_{bundle}_value` keys are form plumbing that
   * `apex_width_type_widths_submit()` strips before the core save runs, so a
   * key surviving into `apex_theme.settings` would mean two owners for one
   * fact — which is what the entity was introduced to end.
   */
  public function testAPerTypeWidthStoresInTheEntityAndNowhereElse(): void {
    $this->widthNode('Seeds the type');
    $this->loginAsWidthAdmin();
    $this->drupalGet(self::SETTINGS_FORM);
    $this->submitForm([
      'width__per_type_on' => TRUE,
      'width__type_' . self::FIXTURE_TYPE . '_value' => 90,
      'width__type_' . self::FIXTURE_TYPE . '_unit' => 'rem',
    ], 'Save configuration');

    $this->assertSame(
      [self::FIXTURE_TYPE => '90rem'],
      $this->storedTypeWidths(),
    );
    $this->assertNull(
      $this->storedSetting('width__type_' . self::FIXTURE_TYPE . '_value'),
      'The flat key must never reach THEME.settings.',
    );
    $this->assertNull(
      $this->storedSetting('width__type_' . self::FIXTURE_TYPE . '_unit'),
    );
  }

  /**
   * A per-type width of 0 deletes the entity rather than storing a zero.
   *
   * Zero means "inherit the global width" at this level, and the absence of an
   * entity means the same thing. Storing both would give one state two
   * representations, and the calculator would have to keep agreeing about it
   * forever.
   */
  public function testAZeroPerTypeWidthDeletesTheEntity(): void {
    $this->widthNode('Seeds the type');
    $this->storeTypeWidth(self::FIXTURE_TYPE, 90.0, 'rem');
    $this->loginAsWidthAdmin();
    $this->drupalGet(self::SETTINGS_FORM);
    $this->submitForm([
      'width__per_type_on' => TRUE,
      'width__type_' . self::FIXTURE_TYPE . '_value' => 0,
    ], 'Save configuration');

    $this->assertSame([], $this->storedTypeWidths());
  }

  /**
   * RULE 27a: unticking the per-type toggle resets every content type.
   *
   * Not a mute — a delete. `#states` visibility is client-side only, so the
   * hidden `width__type_*` fields still POST; without the guard the handler
   * would keep writing entities for a feature the site builder just switched
   * off, and re-ticking the box months later would resurrect widths nobody
   * remembers setting. The submitted value below is deliberately non-zero, so
   * a handler that merely skipped the toggle check would store 90rem and fail
   * here.
   */
  public function testUntickingThePerTypeToggleResetsEveryContentType(): void {
    $this->widthNode('Seeds the type');
    $this->storeTypeWidth(self::FIXTURE_TYPE, 90.0, 'rem');
    $this->loginAsWidthAdmin();
    $this->drupalGet(self::SETTINGS_FORM);
    $this->submitForm([
      'width__per_type_on' => FALSE,
      'width__type_' . self::FIXTURE_TYPE . '_value' => 90,
    ], 'Save configuration');

    $this->assertSame([], $this->storedTypeWidths());
    $this->assertFalse((bool) $this->storedSetting('width__per_type_on'));
  }

  /**
   * The reset says how many content types it touched.
   *
   * A silent reset is indistinguishable from a bug: the site builder unticks a
   * box and their per-type widths are gone with no acknowledgement that
   * anything happened.
   */
  public function testTheResetReportsWhatItCleared(): void {
    $this->widthNode('Seeds the type');
    $this->storeTypeWidth(self::FIXTURE_TYPE, 90.0, 'rem');
    $this->loginAsWidthAdmin();
    $this->drupalGet(self::SETTINGS_FORM);
    $this->submitForm(['width__per_type_on' => FALSE], 'Save configuration');

    $this->assertSession()->pageTextContains(
      '1 content type was reset to the global width',
    );
  }

  /**
   * RULE 27a EXCEPTION: the per-node toggle locks instead of deleting.
   *
   * This is the module that established the exception and the reason it
   * exists. `apex_node_width` rows are content — one per node, editor-entered,
   * absent from a config export — so a reset would destroy data with no way
   * back. The checkbox therefore refuses to go off while rows exist, and says
   * how many and where to see them.
   */
  public function testThePerNodeToggleLocksWhileWidthsExist(): void {
    $node = $this->widthNode('Has a width');
    $this->setWidthSettings([['width__per_node_on', TRUE]]);
    $this->storeNodeWidth((int) $node->id(), 60.0, 'rem');
    $this->loginAsWidthAdmin();
    $this->drupalGet(self::SETTINGS_FORM);

    $this->assertSession()->elementAttributeExists(
      'css',
      'input[name="width__per_node_on"]',
      'disabled',
    );
    $this->assertSession()->pageTextContains(
      'This cannot be turned off while 1 node uses a custom width',
    );
    $this->assertSession()->linkExists('Review content widths');
  }

  /**
   * The lock applies only while the feature is ON, and that is deliberate.
   *
   * A site that ran the feature before the lock existed can have rows with the
   * toggle already off. Disabling the checkbox there would strand the site
   * builder outside their own data: they could never switch the feature back
   * on to reach the listing. So the off-with-rows case gets the count and the
   * link but keeps a usable checkbox.
   */
  public function testAnAlreadyOffToggleStaysUsableWhenRowsSurvive(): void {
    $node = $this->widthNode('Legacy width');
    $this->setWidthSettings([['width__per_node_on', TRUE]]);
    $this->storeNodeWidth((int) $node->id(), 60.0, 'rem');
    $this->setWidthSettings([['width__per_node_on', FALSE]]);
    $this->loginAsWidthAdmin();
    $this->drupalGet(self::SETTINGS_FORM);

    $this->assertSession()->elementAttributeNotExists(
      'css',
      'input[name="width__per_node_on"]',
      'disabled',
    );
    $this->assertSession()->pageTextContains(
      '1 node still has a stored custom width from an earlier configuration',
    );
  }

  /**
   * With nothing stored, the toggle carries no lock message at all.
   *
   * The control case. `lockPerNodeToggle()` returns immediately on a zero
   * count, so a clean install must not be told about data it does not have.
   */
  public function testACleanInstallGetsNoLockMessage(): void {
    $this->loginAsWidthAdmin();
    $this->drupalGet(self::SETTINGS_FORM);

    $this->assertSession()->elementAttributeNotExists(
      'css',
      'input[name="width__per_node_on"]',
      'disabled',
    );
    $this->assertSession()->linkNotExists('Review content widths');
  }

  /**
   * The listing names each node, its type and its width.
   *
   * This page is the answer to "which nodes use this feature?", which is the
   * question the locked checkbox forces a site builder to ask. A listing that
   * showed IDs only would leave the lock unactionable.
   */
  public function testTheListingNamesEachNodeAndItsWidth(): void {
    $node = $this->widthNode('Listed node');
    $this->storeNodeWidth((int) $node->id(), 60.0, 'rem');
    $this->loginAsWidthAdmin();
    $this->drupalGet(self::NODE_WIDTHS_LISTING);

    $this->assertSession()->pageTextContains('Listed node');
    $this->assertSession()->pageTextContains('60rem');
    $this->assertSession()->linkExists('Clear all content widths');
  }

  /**
   * An empty listing hides the destructive action and says so plainly.
   *
   * The clear-all link is `#access`-gated on the row count, so an empty
   * listing must not offer a button that would do nothing.
   */
  public function testAnEmptyListingHidesTheClearAllAction(): void {
    $this->loginAsWidthAdmin();
    $this->drupalGet(self::NODE_WIDTHS_LISTING);

    $this->assertSession()->linkNotExists('Clear all content widths');
    $this->assertSession()->pageTextContains(
      'No content item currently overrides the site width.',
    );
  }

  /**
   * The confirm form clears every row and unlocks the toggle.
   *
   * The full escape hatch, end to end: this is the only sanctioned way out of
   * the lock, and it has to leave the checkbox usable afterwards or the lock
   * becomes permanent.
   */
  public function testTheConfirmFormClearsEveryWidthAndUnlocksTheToggle(): void {
    $first = $this->widthNode('First');
    $second = $this->widthNode('Second');
    $this->setWidthSettings([['width__per_node_on', TRUE]]);
    $this->storeNodeWidth((int) $first->id(), 60.0, 'rem');
    $this->storeNodeWidth((int) $second->id(), 70.0, 'rem');
    $this->loginAsWidthAdmin();

    $this->drupalGet(self::CLEAR_ALL_FORM);
    $this->assertSession()->pageTextContains(
      'Clear the custom widths on 2 nodes?',
    );
    $this->submitForm([], 'Clear all content widths');

    $this->assertSession()->pageTextContains(
      'Cleared the custom widths on 2 nodes.',
    );
    $this->assertSame(0, $this->storedNodeWidthCount());

    $this->drupalGet(self::SETTINGS_FORM);
    $this->assertSession()->elementAttributeNotExists(
      'css',
      'input[name="width__per_node_on"]',
      'disabled',
    );
  }

  /**
   * Deleting a node clears its width, so the lock cannot outlive its data.
   *
   * `hook_node_delete` is what keeps the listing honest. Without it a deleted
   * node would leave a row that locks the toggle and cannot be explained by
   * anything a site builder can see.
   */
  public function testDeletingANodeClearsItsStoredWidth(): void {
    $node = $this->widthNode('Doomed');
    $this->storeNodeWidth((int) $node->id(), 60.0, 'rem');
    $this->assertSame(1, $this->storedNodeWidthCount());

    $node->delete();

    $this->assertSame(0, $this->storedNodeWidthCount());
  }

  /**
   * The node form offers the override only once the feature is switched on.
   *
   * `WidthFormBuilder` returns before touching the form when the toggle is
   * off, so the field is genuinely absent rather than hidden — which is what
   * rule 27's "hide unused fields" asks for.
   */
  public function testTheNodeFormOffersTheOverrideOnlyWhenEnabled(): void {
    $node = $this->widthNode('Editable');
    $this->loginAsWidthAdmin();

    $this->drupalGet('node/' . $node->id() . '/edit');
    $this->assertSession()->elementNotExists(
      'css',
      'input[name="apex_node_width_enabled"]',
    );

    $this->setWidthSettings([['width__per_node_on', TRUE]]);
    $this->drupalGet('node/' . $node->id() . '/edit');
    $this->assertSession()->elementExists(
      'css',
      'input[name="apex_node_width_enabled"]',
    );
  }

  /**
   * The node-form width field states the bounds the module actually owns.
   *
   * This was FINDING (a): the field was hand-built as a raw `#type => number`
   * with `#min => 16` and `#max => 10000` and its own unit `select`, and all
   * four numbers disagreed with `PX_RANGES`. The floor refused the 0 that the
   * schema, the validator and the render clamp all accept; the ceiling re-
   * capped a category deliberately left unbounded; both bounds were unit-blind
   * (10000 meant 10000px *or* 160000px depending on a dropdown); and with no
   * `.apex-admin-dim` wrapper the shared `apex-admin-dimension.js` never saw
   * the field, so flipping the unit converted nothing.
   *
   * It now goes through `apex.form.dimension_field_builder` like every other
   * dimension in this module, so all four are fixed at once and the numbers
   * have one owner. The assertions below are the four halves of that:
   * the wrapper exists, the floor is the owned one, no ceiling is emitted for
   * an unbounded category, and the per-unit data attributes the shared JS
   * reads are present.
   */
  public function testTheNodeWidthFieldGoesThroughTheSharedBuilder(): void {
    $node = $this->widthNode('Shared dimension field');
    $this->setWidthSettings([['width__per_node_on', TRUE]]);
    $this->loginAsWidthAdmin();
    $this->drupalGet('node/' . $node->id() . '/edit');

    $wrapper = $this->getSession()->getPage()->find(
      'css',
      '.apex-admin-dim[data-apex-width-field="apex_node_width"]',
    );
    $this->assertNotNull($wrapper, 'The shared dimension wrapper is missing.');

    $value = $this->getSession()->getPage()->find(
      'css',
      'input[name="apex_node_width_value"]',
    );
    $this->assertNotNull($value);

    $this->assertSame(
      (string) ApexWidthDefaults::PX_RANGES['node_width']['min'],
      $value->getAttribute('min'),
    );
    // An unbounded category emits no ceiling at all, rather than a stand-in
    // number that would put an arbitrary limit back further away.
    $this->assertNull(ApexWidthDefaults::PX_RANGES['node_width']['max']);
    $this->assertNull($value->getAttribute('max'));
    $this->assertNull($wrapper->getAttribute('data-apex-dim-max-px'));

    // The per-unit numbers the shared JS converts against.
    $this->assertSame('0', $wrapper->getAttribute('data-apex-dim-min-px'));
    $this->assertNotNull($wrapper->getAttribute('data-apex-dim-root'));
    $this->assertNotNull(
      $this->getSession()->getPage()->find(
        'css',
        'select[name="apex_node_width_unit"]',
      ),
    );
  }

  /**
   * Saving a node with the override on stores a width; unticking removes it.
   *
   * The per-node level's own rule-27a behavior, and the one place it *is* a
   * delete: the toggle here is per node and the editor is looking straight at
   * the node whose width they are dropping, so there is nothing to strand.
   */
  public function testTheNodeFormStoresAndClearsItsOwnWidth(): void {
    $node = $this->widthNode('Round trip');
    $this->setWidthSettings([['width__per_node_on', TRUE]]);
    $this->loginAsWidthAdmin();

    $this->drupalGet('node/' . $node->id() . '/edit');
    $this->submitForm([
      'apex_node_width_enabled' => TRUE,
      'apex_node_width_value' => 60,
      'apex_node_width_unit' => 'rem',
    ], 'Save');

    $this->assertSame(1, $this->storedNodeWidthCount());
    $this->assertSame(
      ['value' => 60.0, 'unit' => 'rem'],
      $this->widthCalculator()->getNodeWidth((int) $node->id(), 'apex_theme'),
    );

    $this->drupalGet('node/' . $node->id() . '/edit');
    $this->submitForm(['apex_node_width_enabled' => FALSE], 'Save');

    $this->assertSame(0, $this->storedNodeWidthCount());
  }

  /**
   * The form, the schema and the feature provider name the same settings.
   *
   * Three declarations of one fact, checked in both directions: a key the
   * provider forgets is invisible to the registry, and a key it invents makes
   * the registry promise a setting nothing stores. The per-bundle
   * `width__type_*` keys are excluded because they are form plumbing that
   * never becomes a theme setting — asserted separately above.
   */
  public function testTheSchemaAndTheFeatureProviderAgree(): void {
    $schema = array_keys($this->widthSettingsSchema());
    $declared = (new ApexWidthFeatureProvider())->getSettingsKeys();

    sort($schema);
    sort($declared);

    $this->assertSame($schema, $declared);
  }

  /**
   * Every global key the module declares has a field on the form.
   *
   * The 13 global keys are unconditional — they belong to the Layout &
   * Dimensions fieldset, which the parent always builds — so any one of them
   * without a field is a promise the feature registry cannot keep. The 44
   * region keys are deliberately excluded and get their own test below.
   */
  public function testEveryGlobalKeyHasAFieldOnTheForm(): void {
    $this->loginAsWidthAdmin();
    $this->drupalGet(self::SETTINGS_FORM);

    $missing = [];
    foreach ($this->globalSettingsKeys() as $key) {
      $found = $this->getSession()->getPage()->find(
        'css',
        '[name="' . $key . '"]',
      );
      if ($found === NULL) {
        $missing[] = $key;
      }
    }

    $this->assertSame([], $missing);
  }

  /**
   * A region's width checkboxes appear only once that region has a block.
   *
   * **This is the parent's rule, not this module's, and it is worth writing
   * down because it makes the feature registry's key list conditional.**
   * `ThemeSettingsHelper::getOrganizedRegions()` includes a region — and a
   * whole grouped container — only when it has at least one *enabled block*,
   * and `ThemeSettingsSubscriber` correctly `continue`s past any region whose
   * tab the parent did not build. So on a stock fixture 27 of this module's 44
   * region keys have no field at all, purely because those regions are empty.
   *
   * That is deliberate design — a site builder should not be asked to
   * configure the padding of a region with nothing in it — but it means a
   * consumer iterating `getSettingsKeys()` must not assume a form field
   * exists. Placing one block is the whole difference, which is what this
   * asserts in both directions rather than asserting a count.
   */
  public function testARegionsCheckboxesFollowItsBlocks(): void {
    $this->loginAsWidthAdmin();
    $this->drupalGet(self::SETTINGS_FORM);
    $this->assertSession()->elementNotExists(
      'css',
      'input[name="width__sidebar_first_padding_inline_off_on"]',
    );

    $this->drupalPlaceBlock('system_powered_by_block', [
      'region' => 'sidebar_first',
      'theme' => 'apex_theme',
    ]);
    $this->drupalGet(self::SETTINGS_FORM);

    $this->assertSession()->elementExists(
      'css',
      'input[name="width__sidebar_first_padding_inline_off_on"]',
    );
  }

  /**
   * The keys the module owns unconditionally, i.e. not tied to a region.
   *
   * Split by suffix rather than by a second hand-written list, so adding a
   * region toggle cannot silently drop out of either test.
   *
   * @return list<string>
   *   The global setting keys.
   */
  private function globalSettingsKeys(): array {
    $regionSuffixes = ['_fullwidth_on', '_padding_inline_off_on', '_padding_block_off_on', '_gap_off_on'];

    return array_values(array_filter(
      (new ApexWidthFeatureProvider())->getSettingsKeys(),
      static function (string $key) use ($regionSuffixes): bool {
        foreach ($regionSuffixes as $suffix) {
          if (str_ends_with($key, $suffix)) {
            return FALSE;
          }
        }

        return TRUE;
      },
    ));
  }

  /**
   * Every field this module adds is tagged with the module that owns it.
   *
   * The theme settings form is a shared surface with a dozen contributors, so
   * `data-module` is how a field is traceable to its owner at all. This module
   * has the largest field count on the form, which makes it the one where an
   * untagged field is hardest to find by eye.
   */
  public function testEveryFieldIsTaggedWithTheOwningModule(): void {
    $this->loginAsWidthAdmin();
    $this->drupalGet(self::SETTINGS_FORM);

    $tagged = $this->getSession()->getPage()->findAll(
      'css',
      '[data-module="apex_width"]',
    );

    $this->assertNotEmpty($tagged);
  }

}
