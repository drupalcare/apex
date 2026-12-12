<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_typography\Functional;

use Drupal\Tests\apex\Traits\SourceTreeWalkerTrait;
use Drupal\apex_typography\ApexTypographyDefaults;
use Drupal\Tests\apex\Functional\ApexThemeBrowserTestBase;
use Drupal\Tests\apex\Traits\LadderParseOrderTrait;
use Drupal\Tests\apex_typography\Traits\ApexTypographyFixtureTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The render half: the one style tag this module puts on the page.
 *
 * `apex_typography` ships no CSS file and no markup. Its entire visible output
 * is a single inline `<style>` built by `TypographyInlineCssBuilder` and
 * injected by `ApexInlineCssInjector`, plus a date format applied in
 * `preprocess_node`. Every assertion below is scoped to that tag.
 *
 * Three structural facts shape the class.
 *
 * **Three independent Auto toggles, not one.** `typography__fluid_auto_on`
 * decides whether the base size and the whole h1-h6 scale come from the fluid
 * `clamp()` tokens or from static values; `typography__site_name_auto_on` and
 * `typography__title_auto_on` decide the same for their one element each. They
 * compose freely, and the tests exercise them separately for that reason. All
 * three read NULL as ON, so a site that never opened the settings form is
 * fluid.
 *
 * **In auto mode this module emits a `var()` reference to a token it does not
 * own.** `font-size:var(--apex-site-name-lg)` is written here; the custom
 * property itself is defined by the PARENT module's `ApexTokenHooks`, in the
 * `apex.tokens` layer, from the same `typography__*` settings. So the parent
 * reads this sub-module's setting keys directly, and the sub-module depends on
 * the parent having emitted a property whose name it hardcodes.
 *
 * **A stored value beats a module constant, always.** `ApexTypographyDefaults`
 * is the fallback for a key that is absent, and on a real install no key is
 * absent: `apex_theme`'s own `config/install` seeds all thirteen. Three of the
 * theme's numbers disagree with the constants, which is the whole-suite
 * "fourth copy of the defaults" problem already measured in
 * `docs/planning/DEFAULTS-FOURTH-COPY-SWEEP.md` § 5 and still awaiting the
 * maintainer's choice of fix. `testTheStoredValueIsWhatReachesThePage()` states
 * the invariant in terms of the stored value rather than the number, so it
 * stays true whichever way that decision goes.
 *
 * FINDINGS (c), (d) and (f) are FIXED — 2026-08-17, one dead-output pass. Each
 * was a NEGATIVE claim, so each was re-proved before anything was deleted, at
 * the code that decides it and with a positive control proving the search could
 * find a hit. The tests below now assert the removal instead of the defect.
 *
 * FINDING (c) FIXED: **six custom properties were emitted that nothing read.**
 * In manual mode step 2 of `buildCss()` wrote `.apex-page{--apex-typography-…}`
 * for all six values, and no CSS, Twig or JS file in any tree the site runs
 * contains `var(--apex-typography-` (control: `var(--apex-h1-font-size)` is
 * read by `apex_theme`'s apex-typography-base.css:86). The builder uses the PHP
 * array, not the custom property, and emits literal lengths into the rules that
 * follow — so the block was inert bytes on every manual-mode page and its
 * removal changes no pixel.
 *
 * FINDING (d) FIXED: **the same two numbers were compiled twice, by two
 * modules, into two different strategies.** This module turns the sm/lg pair
 * into a hard switch at the site breakpoint (`@media(min-width:62rem){…36px}`);
 * the parent's `ApexTokenHooks::buildSmLgOverrides()` turned the same pair into
 * a fluid `--apex-site-name-lg:clamp(…)` that nothing read, because the only
 * `var()` reference to it lives on this module's auto-ON branch. The parent now
 * emits nothing when auto is off, so the fact has one owner per state: the
 * parent when auto is ON, this module when it is OFF.
 *
 * FINDING (e): **manual mode serves the mobile heading scale at every width.**
 * `buildManualHeadingCss()` requests a five-breakpoint scale and loops it
 * emitting `@media` overrides, and the loop body never runs: `array_merge()`
 * renumbers the numeric-string breakpoint keys, so `isset($scale['576'])` is
 * always FALSE and only the mobile-first `base` entry — computed at
 * `MIN_VIEWPORT` — is emitted. The two `@phpstan-ignore` annotations on those
 * lines are static analysis having already said so. This one is a live-gated
 * one-line repair inside a shared parent service, which is why it is filed
 * rather than fixed; `testTheManualHeadingScaleNeverReachesItsBreakpoints()`
 * pins the current behavior and is meant to go red when it lands.
 *
 * FINDING (f) FIXED: **four template variables had no consumer.**
 * `preprocessPage()` published the resolved site name and title sizes as
 * `typography_site_name_sm` … `typography_title_lg` "for use in classes or
 * attributes", and no Twig template in any tree the site runs mentioned one
 * (control: `site_name` is read by 9). The sizes reach the page through the
 * style tag instead. The hook, the two getters that existed only to feed it and
 * the two methods already left uncalled beside them are all removed; `FINDING
 * (e)` above is the one of the original four that was fixed separately.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_typography')]
#[RunTestsInSeparateProcesses]
final class TypographyInlineCssTest extends ApexThemeBrowserTestBase {

  use ApexTypographyFixtureTrait;
  use LadderParseOrderTrait;
  use SourceTreeWalkerTrait;

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex_typography', 'block', 'node'];

  /**
   * The selector pair this module targets for the site name.
   */
  private const SITE_NAME_SELECTOR = '.site-branding__name,.site-name';

  /**
   * The selector pair this module targets for the page title.
   */
  private const TITLE_SELECTOR = 'h1.title-text,.apex-title h1';

  /**
   * Turns every Auto toggle off, leaving the stored sizes in charge.
   */
  private function goManual(): void {
    $this->setTypographySettings([
      ['typography__fluid_auto_on', FALSE],
      ['typography__site_name_auto_on', FALSE],
      ['typography__title_auto_on', FALSE],
    ]);
  }

  /**
   * Nothing is emitted under a theme that is not an APEX theme.
   *
   * Both hooks open with `ThemeDetectionService::isApexTheme()`, so the module
   * being enabled is not enough — this is what keeps it from styling an admin
   * theme or a site that has switched away.
   */
  public function testNoStyleTagIsEmittedUnderNonApexTheme(): void {
    $this->goManual();
    $this->drupalGet('<front>');
    $this->assertNotSame('', $this->typographyCss());

    $this->config('system.theme')->set('default', 'stark')->save();
    $this->rebuildAll();
    $this->drupalGet('<front>');

    $this->assertSame('', $this->typographyCss());
  }

  /**
   * The ladder is declared before this module's layered block, and only it.
   *
   * Rule 28's parse-order contract. Drupal renders `html_head` items before the
   * CSS `<link>` tags, so an inline `@layer apex.base{…}` parsed on its own
   * would fix the wrong nested order — `apex-layers.css` would arrive too late
   * to define it. Going through `ApexInlineCssInjector` is what declares the
   * ladder; hand-rolling the `html_head` entry is the bug this pins.
   *
   * The expected prelude is obtained from the injector rather than written out
   * here, for the same reason the cascade-layer lint refuses to let any third
   * file carry it: the ladder has one owner, and a test that restates it is a
   * copy that can agree with itself while disagreeing with the page.
   *
   * **Why this test changed shape on 2026-08-17.** The ladder used to be
   * repeated inside every injected block, and this asserted that the block
   * STARTED with it. `1e7040b48` (2026-08-05, "emit the cascade ladder once per
   * response, not once per block") moved it into its own
   * `<style data-apex-layers="ladder">` at `#weight -1000` — the same guarantee
   * for a fraction of the bytes — but `typographyCss()` collects
   * `data-apex-typography` tags only, so the ladder left this assertion's reach
   * and the test had been failing ever since. Nothing caught it: Functional
   * suites are not gated on push. `apex_table` carried the identical failure
   * from the identical cause and was repaired the same way, which is the
   * precedent followed here: assert against the tag that owns the ladder now,
   * and assert the ordering by document position rather than by string prefix.
   *
   * **The third assertion pins a repair, not a preference.** This module emits
   * TWO tags and the split is load-bearing: `="css"` is layered, `="elements"`
   * is deliberately UN-layered so the site-name and page-title rules can beat
   * `apex_theme`'s un-layered `h1` rule. That is the whole fix for FAIL A
   * (2026-08-16) — before it, the Page Title Font Size setting computed
   * 43.7952px against a stored 70px on every page, because a layered rule loses
   * to an un-layered one at any specificity. Layering the elements tag would
   * silently restore that defect, so the absence of `@layer` there is asserted
   * rather than left to the docblock that explains it.
   */
  public function testThePageDeclaresTheLadderBeforeThisModulesLayeredBlock(): void {
    $this->drupalGet('<front>');

    $this->assertLadderDeclaredOnce();

    $this->assertStringContainsString(
      '@layer apex.base{',
      $this->typographyTag('css'),
    );
    $this->assertStringNotContainsString(
      '@layer',
      $this->typographyTag('elements'),
      'The element rules stay un-layered so they can beat the theme.',
    );

    // The ladder has to be parsed first, or it fixes nothing.
    $this->assertLadderPrecedes('data-apex-typography="css"');
  }

  /**
   * With fluid auto on, the module defers to the token and emits no variables.
   *
   * The default state of every install. `.apex-page` gets `font-size` and
   * `line-height` pointing at tokens `ApexTokenHooks` owns, and this module
   * adds nothing else — no `--apex-typography-*` block and no heading scale,
   * because in fluid mode those belong to the parent.
   */
  public function testFluidAutoOnDefersToTheTokenAndEmitsNoVariables(): void {
    $this->drupalGet('<front>');
    $css = $this->typographyCss();

    $this->assertStringContainsString(
      '.apex-page{font-size:var(--apex-text-base);line-height:calc(var(--apex-body-line-height) * var(--apex-font-lh-adjust))}',
      $css,
    );
    $this->assertStringNotContainsString('--apex-typography-', $css);
    $this->assertStringNotContainsString('--apex-h1-font-size', $css);
    $this->assertStringNotContainsString('--apex-text-base:', $css);
  }

  /**
   * With fluid auto off, the module owns the base value and the heading scale.
   *
   * The mirror image: `--apex-text-base` becomes a static length, and this
   * module — not `ApexTokenHooks` — emits the type scale steps, the heading
   * margin and the body line height, computed by
   * `FluidScaleCalculator::buildManualTypeScale()`.
   *
   * INVERTED (headings brief, Amendment 1): the h1-h6 sizes and line heights
   * are no longer emitted. apex_theme maps them onto the steps in
   * apex-typography-base.css, so this module writes the steps and no
   * heading variable.
   */
  public function testFluidAutoOffOwnsTheBaseValueAndTheHeadingScale(): void {
    $this->setTypographySettings([
      ['typography__fluid_auto_on', FALSE],
      ['typography__base_size_value', 18.0],
      ['typography__base_size_unit', 'px'],
    ]);
    $this->drupalGet('<front>');
    $css = $this->typographyCss();

    $this->assertStringContainsString('.apex-page{--apex-text-base:18px;', $css);
    $this->assertStringContainsString('--apex-heading-margin:', $css);
    $this->assertStringContainsString('--apex-body-line-height:', $css);
    foreach (['h1', 'h2', 'h3', 'h4', 'h5', 'h6'] as $heading) {
      $this->assertStringNotContainsString('--apex-' . $heading . '-font-size:', $css);
      $this->assertStringNotContainsString('--apex-' . $heading . '-line-height:', $css);
    }
    foreach (['lg', 'xl', '2xl', '3xl', '4xl'] as $step) {
      $this->assertStringContainsString('--apex-text-' . $step . ':', $css);
    }
  }

  /**
   * FINDING (e), FIXED 2026-08-17: the manual scale reaches its breakpoints.
   *
   * `buildManualHeadingCss()` asks for a scale at five breakpoints and then
   * loops them emitting `@media(min-width:…rem)` overrides. Until 2026-08-17
   * that loop body never ran. `FluidScaleCalculator::buildManualTypeScale()`
   * built its result with `array_merge(['base' => …], array_combine(['576',
   * …], …))`, and PHP canonicalizes a numeric-string key to an integer, which
   * `array_merge` then **renumbers** — so the returned keys were `base`, `0`,
   * `1`, `2`, `3`, `4`, and the builder's `isset($scale['576'])` was always
   * FALSE. Static analysis had already said so twice, in two
   * `@phpstan-ignore` annotations (`isset.offset`, `deadCode.unreachable`)
   * sitting on those exact lines; both are gone with the fix, and
   * `reportUnmatchedIgnoredErrors` means they cannot come back unnoticed.
   *
   * The consequence was not cosmetic. The surviving `base` entry is computed
   * at `MIN_VIEWPORT`, the smallest end of the interpolation, so manual mode
   * served the mobile heading scale at every screen width — the exact thing
   * the five breakpoints exist to prevent. It was invisible on a phone and on
   * any test that only checks that headings have sizes, which is why this test
   * asserts the media queries rather than the variables.
   *
   * The fix is the union operator in place of `array_merge()`. This test
   * pins both halves: the calculator's key shape, and the five media queries
   * actually reaching the page.
   */
  public function testTheManualHeadingScaleReachesItsBreakpoints(): void {
    $scale = $this->container->get('apex.fluid_scale_calculator')
      ->buildManualTypeScale(18.0, [576, 768, 992, 1200, 1400]);

    $this->assertArrayHasKey('base', $scale);
    foreach ([576, 768, 992, 1200, 1400] as $breakpoint) {
      $this->assertArrayHasKey($breakpoint, $scale);
    }
    // The renumbered keys the bug produced are gone. 0 is the one that cannot
    // be explained away: no breakpoint is 0px wide, so its presence would mean
    // array_merge() had renumbered again.
    $this->assertArrayNotHasKey(0, $scale);

    $this->setTypographySettings([
      ['typography__fluid_auto_on', FALSE],
      ['typography__base_size_value', 18.0],
    ]);
    $this->drupalGet('<front>');
    $css = $this->typographyCss();

    foreach ([576, 768, 992, 1200, 1400] as $breakpoint) {
      $this->assertStringContainsString(
        '@media(min-width:' . round($breakpoint / ApexTypographyDefaults::BASE_FONT_SIZE, 4) . 'rem){.apex-page{',
        $css,
      );
    }

    // Each breakpoint must carry a DIFFERENT h1 step (4xl; the h1 size itself
    // is apex_theme's map since the headings brief) — five identical media
    // queries would satisfy the assertions above while still serving one
    // scale everywhere, which is the defect wearing a disguise.
    $sizes = [];
    foreach ([576, 768, 992, 1200, 1400] as $breakpoint) {
      $sizes[] = $scale[$breakpoint]['4xl_size'];
    }
    $this->assertSame($sizes, array_values(array_unique($sizes)));
  }

  /**
   * The three Auto toggles are independent of each other.
   *
   * Turning the site name manual must not drag the base size out of fluid mode:
   * a site builder who wants one fixed site name should not silently lose the
   * whole fluid type scale. `buildCss()` keeps them separate, and this is the
   * test that says so.
   */
  public function testEachAutoToggleActsAlone(): void {
    $this->setTypographySettings([
      ['typography__site_name_auto_on', FALSE],
      ['typography__site_name_font_size_lg', 41.0],
      ['typography__site_name_unit', 'px'],
    ]);
    $this->drupalGet('<front>');
    $css = $this->typographyCss();

    // Site name is manual ….
    $this->assertStringContainsString(self::SITE_NAME_SELECTOR . '{font-size:41px}', $css);
    // … while base and page title are still fluid.
    $this->assertStringContainsString(
      '.apex-page{font-size:var(--apex-text-base);',
      $css,
    );
    $this->assertStringContainsString(
      self::TITLE_SELECTOR . '{font-size:var(--apex-title-lg)}',
      $css,
    );
  }

  /**
   * Both element rules switch at the site breakpoint, in both directions.
   *
   * The pair is min-width for large and max-width for small, wrapped by
   * `SiteBreakpointService` so the switch point follows the layout settings
   * rather than being restated here. Asserting both halves matters: emitting
   * only the min-width rule would leave small screens on the inherited size and
   * look correct on a desktop test.
   */
  public function testBothElementRulesSwitchAtTheSiteBreakpoint(): void {
    $this->goManual();
    $this->drupalGet('<front>');
    $css = $this->typographyCss();

    $breakpoint = $this->container->get('apex.site_breakpoint');
    $min = '@media(min-width:' . $breakpoint->getMinWidthRem() . '){';
    $max = '@media(max-width:' . $breakpoint->getMaxWidthRem() . '){';

    foreach ([self::SITE_NAME_SELECTOR, self::TITLE_SELECTOR] as $selector) {
      $this->assertStringContainsString($min . $selector . '{font-size:', $css);
      $this->assertStringContainsString($max . $selector . '{font-size:', $css);
    }
  }

  /**
   * What reaches the page is the stored value, not the module constant.
   *
   * `ApexTypographyDefaults` is a fallback for an absent key, and on a real
   * install no key is absent — `apex_theme`'s `config/install` seeds all
   * thirteen, and three of its numbers disagree with the constants (the
   * fourth-copy problem measured in DEFAULTS-FOURTH-COPY-SWEEP.md § 5). Stating
   * the invariant in terms of the stored value keeps this test correct
   * whichever way that decision goes, and it still catches a render path that
   * started preferring its own constant.
   */
  public function testTheStoredValueIsWhatReachesThePage(): void {
    $this->goManual();
    $this->drupalGet('<front>');
    $css = $this->typographyCss();

    $stored = $this->storedSetting('typography__site_name_font_size_lg');
    $this->assertIsNumeric($stored);
    $this->assertStringContainsString(
      self::SITE_NAME_SELECTOR . '{font-size:' . (int) $stored . 'px}',
      $css,
    );
  }

  /**
   * The clamp measures against the bound for the unit the value is stored in.
   *
   * The module's central design argument, and the reason it does not carry one
   * unit-blind pair of bounds: 999 is absurd in px and equally absurd in rem,
   * but the ceilings that catch them are 32 and 2, which are the same ceiling
   * expressed twice. A single shared number would either reject valid px values
   * or wave through a rem value worth sixteen times its px twin.
   */
  public function testTheClampMeasuresAgainstTheBoundForTheStoredUnit(): void {
    $range = ApexTypographyDefaults::dimensionRange('typography__base_size');

    $this->setTypographySettings([
      ['typography__fluid_auto_on', FALSE],
      ['typography__base_size_value', 999.0],
      ['typography__base_size_unit', 'px'],
    ]);
    $this->drupalGet('<front>');
    $this->assertStringContainsString(
      '--apex-text-base:' . $range->maxFor('px') . 'px',
      $this->typographyCss(),
    );

    $this->setTypographySettings([
      ['typography__base_size_unit', 'rem'],
    ]);
    $this->drupalGet('<front>');
    $this->assertStringContainsString(
      '--apex-text-base:' . $range->maxFor('rem') . 'rem',
      $this->typographyCss(),
    );
  }

  /**
   * A unit outside the allowlist never reaches the style tag.
   *
   * The schema's `Choice` constraint guards config *import*; it does not guard
   * a value written by any other route, and the sanitizer is what stands
   * between stored config and a style block. `vw` is a perfectly valid CSS unit
   * and still rejected — the allowlist is px/rem because those are the two
   * units the form, the clamp and the px-to-rem conversion all understand.
   */
  public function testUnitOutsideTheAllowlistNeverReachesTheStyleTag(): void {
    $this->setTypographySettings([
      ['typography__fluid_auto_on', FALSE],
      ['typography__base_size_value', 20.0],
      ['typography__base_size_unit', 'vw'],
    ]);
    $this->drupalGet('<front>');
    $css = $this->typographyCss();

    $this->assertStringNotContainsString('20vw', $css);
    $this->assertStringContainsString(
      '--apex-text-base:'
      . ApexTypographyDefaults::GLOBAL_FONT_SIZE
      . ApexTypographyDefaults::SIZE_UNIT,
      $css,
    );
  }

  /**
   * An injection payload in hand-edited config never reaches the style tag.
   *
   * The trust boundary this module actually has: a value+unit pair is
   * concatenated into a CSS declaration, so a stored value that closes the rule
   * and opens another would be emitted verbatim by a naive builder. The
   * sanitizer's regex requires the whole string to be a number plus an
   * allowlisted unit, so anything else collapses to the known-safe fallback.
   */
  public function testAnInjectionPayloadNeverReachesTheStyleTag(): void {
    $this->setTypographySettings([
      ['typography__fluid_auto_on', FALSE],
      ['typography__base_size_value', '16px}body{display:none'],
    ]);
    $this->drupalGet('<front>');
    $css = $this->typographyCss();

    $this->assertStringNotContainsString('display:none', $css);
    // The builder writes its own body rules (the setting reaches text
    // outside the page wrapper), so the guard is on their content: every
    // body declaration is an --apex-* custom property, never a payload.
    $bodies = [];
    preg_match_all('/(?:^|\})body\{([^}]*)\}/', $css, $bodies);
    $this->assertNotEmpty($bodies[1], 'Fixed mode writes body rules.');
    foreach ($bodies[1] as $body) {
      foreach (explode(';', $body) as $declaration) {
        $this->assertStringStartsWith('--apex-', $declaration);
      }
    }
    $this->assertStringContainsString(
      '--apex-text-base:'
      . ApexTypographyDefaults::GLOBAL_FONT_SIZE
      . ApexTypographyDefaults::SIZE_UNIT,
      $css,
    );
  }

  /**
   * FINDING (c) FIXED: the six unread custom properties are no longer emitted.
   *
   * Three halves, because "it is gone" alone would also pass if the whole style
   * tag had disappeared: the six properties are absent, the values they carried
   * still reach the page through the rules that consume them, and no file in
   * either tree reads the removed names. Removing the block changed no pixel,
   * which is exactly why it needs a test to be noticed at all.
   */
  public function testTheTypographyCustomPropertiesAreEmittedAndReadByNothing(): void {
    $this->goManual();
    $this->drupalGet('<front>');
    $css = $this->typographyCss();

    foreach ([
      '--apex-typography-global-font-size:',
      '--apex-typography-line-height:',
      '--apex-typography-site-name-sm:',
      '--apex-typography-site-name-lg:',
      '--apex-typography-title-sm:',
      '--apex-typography-title-lg:',
    ] as $property) {
      $this->assertStringNotContainsString($property, $css);
    }

    // The control: the style tag is still there and still carries the base
    // size and the heading scale. Without this the test above would pass on
    // an empty string, which is the failure mode of every absence assertion.
    // INVERTED (headings brief): the scale is the steps; apex_theme maps h1
    // onto 4xl, so the h1 variable itself is no longer in this tag.
    $this->assertStringContainsString('--apex-text-base:', $css);
    $this->assertStringContainsString('--apex-text-4xl:', $css);
    $this->assertStringNotContainsString('--apex-h1-font-size:', $css);

    $this->assertSame(
      [],
      $this->filesReading('var(--apex-typography-'),
      'A consumer appeared for the typography custom properties; they were '
      . 'removed as unread, so a reader means the removal must be revisited.',
    );
  }

  /**
   * FINDING (d) FIXED: the sm/lg pair now has ONE owner in each state.
   *
   * With auto OFF this module emits a hard breakpoint switch to a literal
   * length and the parent emits nothing; with auto ON the parent emits the
   * token and this module references it. Both directions are asserted in one
   * test on purpose — the auto-ON half is the control that proves the parent
   * still emits at all, so the auto-OFF absence means "not in this state"
   * rather than "never".
   */
  public function testTheSizePairHasOneOwnerInEachState(): void {
    $this->goManual();
    $this->drupalGet('<front>');

    $page = $this->getSession()->getPage()->getHtml();
    $this->assertStringNotContainsString('--apex-site-name-lg:clamp(', $page);
    $this->assertStringNotContainsString('--apex-title-lg:clamp(', $page);
    $this->assertStringContainsString(
      self::SITE_NAME_SELECTOR . '{font-size:',
      $this->typographyCss(),
    );

    // Control: with auto back on, the parent owns it and this module defers.
    $this->setTypographySettings([
      ['typography__site_name_auto_on', TRUE],
      ['typography__title_auto_on', TRUE],
    ]);
    $this->drupalGet('<front>');
    $page = $this->getSession()->getPage()->getHtml();
    $this->assertStringContainsString('--apex-site-name-lg:', $page);
    $this->assertStringContainsString('var(--apex-site-name-lg)', $page);
  }

  /**
   * Saving theme settings alone invalidates the page.
   *
   * `pageAttachments()` adds the `config:<theme>.settings` cache tag, so a
   * config save is enough — no cache rebuild. Written without ::rebuildAll()
   * deliberately: rebuilding would make this pass whether or not the tag is
   * declared, which is the usual way a missing cache tag hides in a test suite.
   */
  public function testSavingTheSettingsAloneInvalidatesThePage(): void {
    $this->setTypographySettings([
      ['typography__fluid_auto_on', FALSE],
      ['typography__base_size_value', 18.0],
    ]);
    $this->drupalGet('<front>');
    $this->assertStringContainsString('--apex-text-base:18px', $this->typographyCss());

    $this->setTypographySettings([['typography__base_size_value', 21.0]], rebuild: FALSE);
    $this->drupalGet('<front>');

    $this->assertStringContainsString('--apex-text-base:21px', $this->typographyCss());
  }

  /**
   * FINDING (f) FIXED: the four consumerless template variables are gone.
   *
   * `preprocessPage()` published the site name and title sizes "for use in
   * classes or attributes" and no Twig template in either tree ever read one;
   * the sizes reach the page through the style tag instead. Asserted at the
   * source rather than at runtime because "this module no longer publishes it"
   * is a claim about the shipped code, and a runtime check could only show the
   * variable is unused on the one page the test happens to request.
   */
  public function testThePreprocessVariablesAreNoLongerPublished(): void {
    foreach ([
      'typography_site_name_sm',
      'typography_site_name_lg',
      'typography_title_sm',
      'typography_title_lg',
    ] as $variable) {
      $this->assertSame(
        [],
        $this->filesReading($variable, ['php', 'twig']),
        sprintf('%s came back; it was removed as having no consumer.', $variable),
      );
    }

    // Control: the settings these were derived from are still read, so the
    // empty results above are an absence of the variables, not of the scan.
    $this->assertNotSame(
      [],
      $this->filesReading('typography__site_name_font_size_sm', ['php']),
    );
  }

  /**
   * The configured date format is the one a node renders with.
   *
   * The module's third hook, and the only one that touches content rather than
   * CSS. `preprocessNode()` re-formats `$variables['date']`, but only when the
   * node type shows the submitted line and the format is neither empty nor
   * 'none' — the empty check is there because loading a date format entity with
   * an empty ID raises an AssertionError on a fresh install.
   */
  public function testTheConfiguredDateFormatIsWhatNodeRendersWith(): void {
    $this->drupalCreateContentType([
      'type' => 'typography_fixture',
      'name' => 'Typography fixture',
      'display_submitted' => TRUE,
    ]);
    $node = $this->drupalCreateNode([
      'type' => 'typography_fixture',
      'title' => 'Typography fixture node',
    ]);

    $formatter = $this->container->get('date.formatter');
    $created = $node->getCreatedTime();

    $this->setTypographySettings([['typography__date_format', 'apex_date_s']]);
    $this->drupalGet($node->toUrl());
    $this->assertSession()->pageTextContains($formatter->format($created, 'apex_date_s'));

    $this->setTypographySettings([['typography__date_format', 'apex_date_m']]);
    $this->drupalGet($node->toUrl());
    $this->assertSession()->pageTextContains($formatter->format($created, 'apex_date_m'));
  }

  /**
   * One of this module's two style tags, by its feature name.
   *
   * `typographyCss()` concatenates both because most assertions here are about
   * "what this module put on the page". The layer contract is the exception:
   * it is precisely about WHICH tag a rule landed in, so it reads them apart.
   *
   * @param string $feature
   *   The `data-apex-typography` value — `css` (layered) or `elements`.
   *
   * @return string
   *   The tag's contents, or an empty string when it was not emitted.
   */
  private function typographyTag(string $feature): string {
    $node = $this->getSession()->getPage()->find(
      'css',
      'style[data-apex-typography="' . $feature . '"]',
    );

    return $node === NULL ? '' : $node->getHtml();
  }

  /**
   * Files in the APEX module and theme trees containing a needle.
   *
   * Source-level rather than runtime on purpose: "nothing reads this" is a
   * claim about the whole codebase, and the only honest way to assert it is to
   * look at the whole codebase. Test directories are skipped so a test naming
   * the thing it documents does not answer its own question.
   *
   * @param string $needle
   *   The literal string to look for.
   * @param list<string> $extensions
   *   File extensions to scan.
   *
   * @return list<string>
   *   Paths of the files that contain the needle.
   */
  private function filesReading(string $needle, array $extensions = ['css', 'twig', 'js']): array {
    $found = [];

    // Resolved through the extension lists: the trees sit under
    // modules/contrib and themes/contrib on a Composer site.
    $trees = [
      $this->container->get('extension.list.module')->getPath('apex'),
      $this->container->get('extension.list.theme')->getPath('apex_theme'),
    ];
    foreach ($trees as $tree) {
      $root = $this->root . '/' . $tree;
      if (!is_dir($root)) {
        continue;
      }

      $files = self::sourceTreeWalker($root);
      foreach ($files as $file) {
        $path = $file->getPathname();
        if (str_contains($path, '/tests/') || !in_array($file->getExtension(), $extensions, TRUE)) {
          continue;
        }
        if (str_contains((string) file_get_contents($path), $needle)) {
          $found[] = str_replace($this->root . '/', '', $path);
        }
      }
    }

    return $found;
  }

}
