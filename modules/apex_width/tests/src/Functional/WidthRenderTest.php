<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_width\Functional;

use Drupal\Tests\apex\Functional\ApexThemeBrowserTestBase;
use Drupal\Tests\apex\Traits\LadderParseOrderTrait;
use Drupal\Tests\apex_width\Traits\ApexWidthFixtureTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The render half: one `<style>` tag, and what decides what is in it.
 *
 * `apex_width` ships no stylesheet, no template and no block. Its entire
 * runtime output is a CSS string built in `ApexWidthHooks::pageAttachments()`
 * and handed to `ApexInlineCssInjector`, plus one debug class on `<html>` from
 * `hook_preprocess_html`. Every assertion here therefore reads that one tag or
 * that one class, which is what makes a Functional class the only place these
 * behaviors can be checked at all: the Unit suite already proves the string
 * builder in isolation, and none of it proves the string reaches a page.
 *
 * Four structural facts shape this class.
 *
 * **The site-width rule is unconditional; the spacing rules are not.** There is
 * no auto toggle for site width, so the tag always carries a
 * `.apex-container__inner` rule whenever the theme gate passes. The three
 * spacing dimensions each have an `_auto_on` checkbox, and auto ON means *no
 * CSS at all* for that dimension — the fluid tokens in `apex-tokens.css` apply
 * through static rules instead. So "the feature is on" and "a declaration is
 * emitted" are opposites here, and a test that asserted a property was present
 * would be asserting the override, not the default.
 *
 * **NULL is not FALSE for the auto toggles.** `isAutoOn()` returns TRUE for
 * both TRUE and NULL, so a key that was never saved behaves like auto ON. That
 * makes "unset" and "on" one state and only an explicit FALSE overrides;
 * ::testAnUnsetAutoKeyReadsAsAutoOn pins it, because the natural mistake is a
 * `(bool)` cast that would turn NULL into "off" and start emitting overrides on
 * a stock install.
 *
 * **The cap lands on the inner, never the outer.** `LayoutInvariantCssTest`
 * already pins this against the static stylesheet; this class pins the same
 * invariant against the *emitted* string, which is a different code path and
 * the one a config value can influence. The outer `.apex-container` is the
 * full-bleed band that Mono's color bands and Duo's inset frame are made of,
 * so capping it collapses both.
 *
 * **The theme seeds the settings; the constants are only the fallback.**
 * `apex_theme`'s `config/install` writes 1400px, 32/16/24px spacing and both
 * override toggles FALSE, so an APEX-themed install renders against those.
 * `ApexWidthDefaults` is what an unseeded install falls back to and
 * `SchemaDefaultsDriftTest` already pins it against the schema; asserting the
 * constants here would be asserting the wrong layer.
 *
 * NO FIX. Four findings are filed in the docblocks of the tests that pin the
 * behavior around them, and repeated in the board entry for this unit.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_width')]
#[RunTestsInSeparateProcesses]
final class WidthRenderTest extends ApexThemeBrowserTestBase {

  use ApexWidthFixtureTrait;
  use LadderParseOrderTrait;

  /**
   * {@inheritdoc}
   *
   * `dynamic_page_cache` is installed for the cache-tag assertion alone: the
   * `X-Drupal-Cache-Tags` debug header the trait reads is emitted by that
   * module, and the testing profile does not install it.
   *
   * @var list<string>
   */
  protected static $modules = [
    'apex_width',
    'block',
    'node',
    'dynamic_page_cache',
  ];

  /**
   * A seeded install caps the inner container at the theme's 1400px.
   *
   * The base case for the whole module. `apex_theme` seeds 1400/px, so this is
   * what a site builder sees before touching anything.
   */
  public function testASeededInstallCapsTheInnerAtTheThemesWidth(): void {
    $this->loginAsWidthAdmin();
    $this->drupalGet('<front>');

    $this->assertStringContainsString(
      '.apex-container__inner:not(.apex-full-width){--apex-site-width:1400px;',
      $this->injectedWidthRules(),
    );
  }

  /**
   * HARD RULE: the cap lands on the inner, never on the outer band.
   *
   * The emitted selector must name `.apex-container__inner`, and must never
   * open a rule on a bare `.apex-container`. Asserting only the first half
   * would pass for a string that capped both.
   */
  public function testTheCapNeverLandsOnTheOuterContainer(): void {
    $this->loginAsWidthAdmin();
    $this->drupalGet('<front>');

    $rules = $this->injectedWidthRules();
    $this->assertStringContainsString('.apex-container__inner', $rules);
    $this->assertStringNotContainsString(
      '.apex-container{',
      $rules,
      'Capping the outer band collapses Mono color bands and the Duo frame.',
    );
  }

  /**
   * Zero means uncapped, and says so in both the property and the fallback.
   *
   * The branch is a different string, not a value substitution: it sets
   * `--apex-site-width:none` and `max-width:none`, so a consumer reading the
   * custom property gets a valid CSS-wide keyword rather than `0px`.
   */
  public function testZeroMeansNoMaxWidthAtAll(): void {
    $this->setWidthSettings([['width__global_value', 0]]);
    $this->loginAsWidthAdmin();
    $this->drupalGet('<front>');

    $this->assertSame(
      '.apex-container__inner:not(.apex-full-width)'
      . '{--apex-site-width:none;max-width:none}',
      $this->injectedWidthRules(),
    );
  }

  /**
   * The rem unit survives to the emitted length.
   *
   * The two units are not interchangeable at this layer — the render clamp
   * measures against the bounds for the *stored* unit — so the unit reaching
   * the CSS unchanged is the precondition for that clamp being meaningful.
   */
  public function testTheStoredUnitReachesTheEmittedLength(): void {
    $this->setWidthSettings([
      ['width__global_value', 90],
      ['width__global_unit', 'rem'],
    ]);
    $this->loginAsWidthAdmin();
    $this->drupalGet('<front>');

    $this->assertStringContainsString(
      '--apex-site-width:90rem;',
      $this->injectedWidthRules(),
    );
  }

  /**
   * The cascade ladder is declared before this module's layered block.
   *
   * Rule 28: html_head is emitted before the CSS `<link>`s, so an inline
   * `@layer apex.layout{...}` parsed on its own would fix the wrong nested
   * order. `ApexInlineCssInjector` therefore emits the ladder once per
   * response, in its OWN tag at weight -1000, rather than restating it inside
   * every block — so the assertion is on the order of the two *tags*, and on
   * this module's own tag carrying the layered payload.
   */
  public function testTheLayerLadderIsDeclaredBeforeTheLayerIsUsed(): void {
    $this->loginAsWidthAdmin();
    $this->drupalGet('<front>');

    $this->assertStringContainsString(
      '@layer apex.layout{',
      $this->injectedWidthCss(),
      'The payload must be layered.',
    );

    $this->assertLadderDeclaredOnce();
    $this->assertLadderPrecedes('data-apex-width="css"');
  }

  /**
   * A stock install emits no spacing overrides whatsoever.
   *
   * All three `_auto_on` keys are seeded TRUE, and auto ON means the fluid
   * tokens apply through static CSS. So the correct output is the *absence* of
   * a `.apex-page` block — not a block restating the defaults.
   */
  public function testAStockInstallEmitsNoSpacingOverrides(): void {
    $this->loginAsWidthAdmin();
    $this->drupalGet('<front>');

    $rules = $this->injectedWidthRules();
    $this->assertStringNotContainsString('.apex-page{', $rules);
    foreach (
      [
        '--apex-container-gap',
        '--apex-region-padding-block',
        '--apex-region-padding-inline',
      ] as $property
    ) {
      $this->assertStringNotContainsString($property, $rules);
    }
  }

  /**
   * A stock install removes the primary navigation's padding, and only it.
   *
   * Nothing on the install path stores the setting, so the default owned by
   * ApexWidthDefaults::PADDING_OFF_BY_DEFAULT decides. A stored FALSE (the
   * owner unticking it) brings the padding back.
   */
  public function testAStockInstallTurnsOffThePrimaryNavigationPadding(): void {
    $this->drupalGet('<front>');
    $session = $this->assertSession();
    $session->elementExists('css', '#nav-primary-inner.apex-padding-inline-off.apex-padding-block-off');
    $session->elementNotExists('css', '#header-inner.apex-padding-inline-off');
    $session->elementNotExists('css', '#header-inner.apex-padding-block-off');
    $this->assertNull($this->config('apex_theme.settings')->get('width__nav_primary_padding_inline_off_on'));
    $this->assertNull($this->config('apex_theme.settings')->get('width__nav_primary_padding_block_off_on'));

    $this->setWidthSettings([
      ['width__nav_primary_padding_inline_off_on', FALSE],
      ['width__nav_primary_padding_block_off_on', FALSE],
    ]);
    $this->drupalGet('<front>');
    $session->elementExists('css', '#nav-primary-inner');
    $session->elementNotExists('css', '#nav-primary-inner.apex-padding-inline-off');
    $session->elementNotExists('css', '#nav-primary-inner.apex-padding-block-off');
  }

  /**
   * Side padding and top and bottom padding switch off independently.
   *
   * The owner's complaint: one switch removed both. Each axis now adds only
   * its own class, which only its own half of the region padding rule skips.
   */
  public function testInlineAndBlockPaddingSwitchOffIndependently(): void {
    $session = $this->assertSession();

    $this->setWidthSettings([['width__header_padding_block_off_on', TRUE]]);
    $this->drupalGet('<front>');
    $session->elementExists('css', '#header-inner.apex-padding-block-off');
    $session->elementNotExists('css', '#header-inner.apex-padding-inline-off');

    $this->setWidthSettings([
      ['width__header_padding_block_off_on', FALSE],
      ['width__header_padding_inline_off_on', TRUE],
    ]);
    $this->drupalGet('<front>');
    $session->elementExists('css', '#header-inner.apex-padding-inline-off');
    $session->elementNotExists('css', '#header-inner.apex-padding-block-off');
  }

  /**
   * Unticking one auto toggle emits that property and only that property.
   *
   * The three dimensions are independent, so overriding the gap must not drag
   * the two padding values into the output — which is the failure mode of
   * building one block for the whole fieldset.
   */
  public function testUntickingOneAutoEmitsOnlyThatProperty(): void {
    $this->setWidthSettings([['width__container_gap_auto_on', FALSE]]);
    $this->loginAsWidthAdmin();
    $this->drupalGet('<front>');

    $rules = $this->injectedWidthRules();
    $this->assertStringContainsString(
      '.apex-page{--apex-container-gap:24px;}',
      $rules,
    );
    $this->assertStringNotContainsString('--apex-region-padding-block', $rules);
    $this->assertStringNotContainsString('--apex-region-padding-inline', $rules);
  }

  /**
   * All three overrides emit together, in one `.apex-page` block.
   *
   * One block rather than three is what keeps the injected string a single
   * rule set; the values are the theme's seeded 24/24/16.
   */
  public function testAllThreeSpacingOverridesShareOneBlock(): void {
    $this->setWidthSettings([
      ['width__container_gap_auto_on', FALSE],
      ['width__region_padding_block_auto_on', FALSE],
      ['width__region_padding_inline_auto_on', FALSE],
    ]);
    $this->loginAsWidthAdmin();
    $this->drupalGet('<front>');

    $this->assertStringContainsString(
      '.apex-page{--apex-container-gap:24px;'
      . '--apex-region-padding-block:24px;'
      . '--apex-region-padding-inline:16px;}',
      $this->injectedWidthRules(),
    );
  }

  /**
   * A key that was never saved reads as auto ON, not as auto off.
   *
   * `isAutoOn()` answers TRUE for NULL as well as TRUE. That is deliberate —
   * an unseeded install must run on the fluid tokens — and it is the one place
   * a plain `(bool)` cast would invert the default and start overriding every
   * page on a site that had never opened the form.
   */
  public function testAnUnsetAutoKeyReadsAsAutoOn(): void {
    $this->clearWidthSettings(['width__container_gap_auto_on']);
    $this->loginAsWidthAdmin();
    $this->drupalGet('<front>');

    $this->assertStringNotContainsString(
      '--apex-container-gap',
      $this->injectedWidthRules(),
    );
  }

  /**
   * The render path clamps a value the form would never have accepted.
   *
   * This is the rule-29 fourth layer, and the only one config import passes
   * through. Spacing is genuinely capped at 200px, so a 5000 that arrived by
   * import — never through `validateDimensionValue()` — must still leave the
   * hook as 200px rather than reaching a custom property intact.
   */
  public function testAnImportedOversizeSpacingIsClampedOnRender(): void {
    $this->setWidthSettings([
      ['width__container_gap_auto_on', FALSE],
      ['width__container_gap_value', 5000],
    ]);
    $this->loginAsWidthAdmin();
    $this->drupalGet('<front>');

    $this->assertStringContainsString(
      '--apex-container-gap:200px;',
      $this->injectedWidthRules(),
    );
  }

  /**
   * The rem ceiling is the px ceiling, not the px number.
   *
   * 200 in rem is 3200px, so measuring a rem value against the px bound would
   * wave it straight through. `DimensionFieldRange::fromPx()` derives the rem
   * pair (200/16 = 12.5) and `sanitizeDimension()` reads the bound for the
   * unit the value is *stored* in, which is what this asserts end to end.
   */
  public function testARemSpacingIsClampedAgainstTheRemCeiling(): void {
    $this->setWidthSettings([
      ['width__container_gap_auto_on', FALSE],
      ['width__container_gap_value', 200],
      ['width__container_gap_unit', 'rem'],
    ]);
    $this->loginAsWidthAdmin();
    $this->drupalGet('<front>');

    $this->assertStringContainsString(
      '--apex-container-gap:12.5rem;',
      $this->injectedWidthRules(),
    );
  }

  /**
   * The site width is deliberately unbounded, so a huge one is emitted intact.
   *
   * The companion to the clamp above, and the half that is easy to "fix" by
   * mistake. `PX_RANGES['width']` declares `max: NULL` because the old 2560
   * ceiling was a select-list leftover already narrower than a 5K display.
   * Magnitude is not a safety property here — the floor and the px/rem
   * allowlist are the guards — so an absurd width must stay absurd rather than
   * be silently re-capped.
   */
  public function testAnAbsurdSiteWidthIsNotReCapped(): void {
    $this->setWidthSettings([['width__global_value', 99999]]);
    $this->loginAsWidthAdmin();
    $this->drupalGet('<front>');

    $this->assertStringContainsString(
      '--apex-site-width:99999px;',
      $this->injectedWidthRules(),
    );
  }

  /**
   * Off a node route the width is the site's, and the class says so.
   *
   * The debug class is the only externally visible statement of which level
   * won, so it is asserted alongside the value everywhere below.
   */
  public function testAPageWithNoNodeReportsTheSiteSource(): void {
    $this->loginAsWidthAdmin();
    $this->drupalGet('<front>');

    $this->assertSame('apex-width-source--site', $this->widthSourceClass());
  }

  /**
   * A per-content-type width wins over the site width, on that type only.
   *
   * Two content types exist so the assertion is genuinely per-bundle: a
   * calculator that returned the first stored entity for any node would pass a
   * single-type fixture.
   */
  public function testAContentTypeWidthOverridesTheSiteWidth(): void {
    $this->setWidthSettings([['width__per_type_on', TRUE]]);
    $overridden = $this->widthNode('Overridden', self::FIXTURE_TYPE);
    $plain = $this->widthNode('Plain', self::OTHER_TYPE);
    $this->storeTypeWidth(self::FIXTURE_TYPE, 90.0, 'rem');
    $this->loginAsWidthAdmin();

    $this->drupalGet($overridden->toUrl());
    $this->assertSame('apex-width-source--bundle', $this->widthSourceClass());
    $this->assertStringContainsString(
      '--apex-site-width:90rem;',
      $this->injectedWidthRules(),
    );

    $this->drupalGet($plain->toUrl());
    $this->assertSame('apex-width-source--site', $this->widthSourceClass());
    $this->assertStringContainsString(
      '--apex-site-width:1400px;',
      $this->injectedWidthRules(),
    );
  }

  /**
   * A per-node width beats the content-type width on the same node.
   *
   * Both overrides are configured and stored, so this asserts the priority
   * order rather than merely that the node level works at all.
   */
  public function testAPerNodeWidthBeatsThePerTypeWidth(): void {
    $this->setWidthSettings([
      ['width__per_type_on', TRUE],
      ['width__per_node_on', TRUE],
    ]);
    $node = $this->widthNode('Both levels');
    $this->storeTypeWidth(self::FIXTURE_TYPE, 90.0, 'rem');
    $this->storeNodeWidth((int) $node->id(), 60.0, 'rem');
    $this->loginAsWidthAdmin();
    $this->drupalGet($node->toUrl());

    $this->assertSame('apex-width-source--node', $this->widthSourceClass());
    $this->assertStringContainsString(
      '--apex-site-width:60rem;',
      $this->injectedWidthRules(),
    );
  }

  /**
   * A stored override is inert while its own toggle is off.
   *
   * Both stores are consulted only after the matching theme setting passes, so
   * data surviving a switched-off feature must not reach the page. This is the
   * read-side half of rule 27a: the per-node rows deliberately survive (they
   * are unrecoverable content), so they have to be *ignored*, not applied.
   */
  public function testStoredOverridesAreInertWhileTheirTogglesAreOff(): void {
    $node = $this->widthNode('Ignored overrides');
    $this->setWidthSettings([
      ['width__per_type_on', TRUE],
      ['width__per_node_on', TRUE],
    ]);
    $this->storeTypeWidth(self::FIXTURE_TYPE, 90.0, 'rem');
    $this->storeNodeWidth((int) $node->id(), 60.0, 'rem');

    $this->setWidthSettings([
      ['width__per_type_on', FALSE],
      ['width__per_node_on', FALSE],
    ]);
    $this->loginAsWidthAdmin();
    $this->drupalGet($node->toUrl());

    $this->assertSame('apex-width-source--site', $this->widthSourceClass());
    $this->assertStringContainsString(
      '--apex-site-width:1400px;',
      $this->injectedWidthRules(),
    );
  }

  /**
   * Turning the per-type toggle off alone drops back to the site width.
   *
   * Separated from the test above so the two toggles are proved independent:
   * the node level stays on and still has nothing stored for this node, so the
   * only thing that changed is the type level.
   */
  public function testTheTypeToggleAloneGatesTheTypeWidth(): void {
    $this->setWidthSettings([['width__per_type_on', TRUE]]);
    $node = $this->widthNode('Type gated');
    $this->storeTypeWidth(self::FIXTURE_TYPE, 90.0, 'rem');
    $this->loginAsWidthAdmin();

    $this->drupalGet($node->toUrl());
    $this->assertSame('apex-width-source--bundle', $this->widthSourceClass());

    $this->setWidthSettings([['width__per_type_on', FALSE]]);
    $this->drupalGet($node->toUrl());
    $this->assertSame('apex-width-source--site', $this->widthSourceClass());
  }

  /**
   * A stored per-type width of 0 means inherit, not "cap at nothing".
   *
   * Zero is overloaded on purpose and means something different at each level
   * — uncapped for the site, inherit for a content type — so the same number
   * has to produce two different outcomes two lines apart in the calculator.
   */
  public function testAZeroTypeWidthInheritsTheSiteWidth(): void {
    $this->setWidthSettings([['width__per_type_on', TRUE]]);
    $node = $this->widthNode('Inheriting type');
    $this->storeTypeWidth(self::FIXTURE_TYPE, 0.0, 'rem');
    $this->loginAsWidthAdmin();
    $this->drupalGet($node->toUrl());

    $this->assertSame('apex-width-source--site', $this->widthSourceClass());
    $this->assertStringContainsString(
      '--apex-site-width:1400px;',
      $this->injectedWidthRules(),
    );
  }

  /**
   * The page carries the theme-settings cache tag the module declares.
   *
   * Without it a width change would render correctly only after a cache
   * clear, which is exactly the class of bug the tag exists to prevent.
   */
  public function testThePageCarriesTheThemeSettingsCacheTag(): void {
    $this->loginAsWidthAdmin();
    $this->drupalGet('<front>');

    $this->assertSession()->responseHeaderContains(
      'X-Drupal-Cache-Tags',
      'config:apex_theme.settings',
    );
  }

  /**
   * Saving a new width changes the next page render with no cache clear.
   *
   * The behavioral half of the assertion above: the tag is only worth having
   * if the invalidation it drives actually reaches the injected string, so
   * this writes config without rebuilding anything and re-reads the page.
   */
  public function testANewWidthAppliesWithoutACacheRebuild(): void {
    $this->loginAsWidthAdmin();
    $this->drupalGet('<front>');
    $this->assertStringContainsString(
      '--apex-site-width:1400px;',
      $this->injectedWidthRules(),
    );

    $this->setWidthSettings([['width__global_value', 1180]], FALSE);
    $this->drupalGet('<front>');

    $this->assertStringContainsString(
      '--apex-site-width:1180px;',
      $this->injectedWidthRules(),
    );
  }

  /**
   * Under a non-APEX theme the module renders nothing at all.
   *
   * Both hooks open with `ThemeDetectionService::isApexTheme()`, so neither
   * the style tag nor the debug class may appear. Worth pinning explicitly:
   * every selector this module writes is prefixed `.apex-container` or
   * `.apex-page`, which only an APEX theme emits, and the sibling `apex_table`
   * was found shipping its stylesheet under any theme for want of this gate.
   */
  public function testNothingIsEmittedUnderANonApexTheme(): void {
    $this->config('system.theme')->set('default', 'stark')->save();
    $this->rebuildAll();
    $this->loginAsWidthAdmin();
    $this->drupalGet('<front>');

    $this->assertSame('', $this->injectedWidthCss());
    $this->assertNull($this->widthSourceClass());
  }

}
