<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_preloader\Functional;

use Drupal\apex_preloader\PreloaderDefaults;
use Drupal\Tests\apex\Functional\ApexThemeBrowserTestBase;
use Drupal\Tests\apex_preloader\Traits\ApexPreloaderFixtureTrait;
use Drupal\filter\Entity\FilterFormat;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The output half: what reaches the page, and when it does not.
 *
 * The structural fact that shapes every test here is that **this module has no
 * off switch**. `PreloaderDecisionService::getDecision()` returns `show => TRUE`
 * for any APEX-themed request that clears four gates — not a Layout Builder
 * route, not an authenticated user when "Hide for authenticated users" is set,
 * inside the chosen visibility scope, and matching the path rules — and there is
 * no `preloader__on` key anywhere. The parent's `ThemeSettingsResetService` even
 * documents the convention this module does not follow ("Modules without this
 * key are always-active; no reset applies"). So enabling the module *is* the
 * switch: a stock install covers every page, for every visitor, with a
 * full-viewport overlay. The four gates are therefore the whole of the module's
 * visibility contract, and each is pinned below in both directions.
 *
 * The second fact is that the module paints twice through different mechanisms
 * and only one of them is conditional. The critical `<style>` block is
 * unconditional on any page that shows the overlay; the hide-below-width block
 * is emitted only for a positive width. Both go through `ApexInlineCssInjector`,
 * so both are wrapped in the full cascade-layer ladder — which is why every
 * assertion goes through the trait's ::criticalDeclarations() rather than
 * matching the tag body.
 *
 * NO FIX. Findings are filed, not fixed — the maintainer's call:
 *
 * FINDING (a): **the critical CSS puts the overlay at the wrong z-index token.**
 * `ApexPreloaderHooks::buildCriticalCss()` emits
 * `z-index:var(--apex-z-overlay,420)` while `overlay.css` — the component
 * stylesheet, at higher specificity and loading later — uses
 * `var(--apex-z-preloader)`, and `apex-variables.css` gives those tokens
 * **different values: 420 and 500**. Between them sit modal (430), notification
 * (440), popover (450), tooltip (460), skip-link (490) and debug (498). The
 * final painted page is fine, because the stylesheet wins; the window in which
 * the critical CSS is the only rule — which is the entire reason a preloader
 * ships critical CSS at all — is the window in which the overlay sits *under*
 * six other layers. The module has a token of its own and its critical CSS does
 * not use it.
 *
 * FINDING (b) — **FIXED theme-side 2026-08-17, and the three tests that pinned
 * it are inverted below.** It read: the welcome message never reaches the page,
 * because the theme embeds the component with `{% embed 'apex_preloader:
 * overlay' with {…} only %}` and Twig's `only` replaces the context for
 * everything inside that embed, block bodies included — so
 * `preloader_message_html`, which `ApexPreloaderHooks::preprocessHtml()` sets on
 * the *html* template's variables, was undefined there and the slot's
 * condition was always false. The module side was correct end to end the whole
 * time. The theme lane took the handoff in `8f3f1c396` and added
 * `preloader_message_html: preloader_message_html` to the `with` hash
 * (`html.html.twig:63`); the message renders for the first time.
 *
 * **The cross-lane lesson, because it cost a suite run to notice:** that commit
 * landed at 00:26 and was merged here at 00:30, four minutes after this suite
 * was last recorded green — so a passing record went stale without anything in
 * this tree changing. A test that pins someone else's bug is a test that fails
 * the moment they fix it, which is the design working, not a regression. When a
 * handoff comes back closed, re-run the suite that pinned it before trusting an
 * earlier green.
 *
 * The finding that rode on it was **a message format allowlist of three
 * hardcoded core format names**: any other stored format rendered through
 * `basic_html`, and on a site without `basic_html` it rendered nothing.
 * **Fixed 2026-10-10 (Plan A, B3):** the stored format id is now trusted as
 * core's text formatter trusts it, and a missing or disabled format fails
 * closed in core's ProcessedText. The pin was inverted, not deleted:
 * ::testAnOffAllowlistFormatIsStoredButRenderedAsBasicHtml now asserts the
 * chosen format's own filter runs.
 *
 * Not a finding, but worth recording so nobody spends the time twice: **the
 * hook's `url.path` cache context is not observable from the response.** The
 * decision service returns it alongside the decision whenever visibility or
 * path rules make the answer path-dependent, and the hook merges it — but an
 * APEX-themed page already declares `url.path` for other reasons, so
 * `X-Drupal-Cache-Contexts` carries it either way and no assertion on that
 * header can tell whether this module contributed. The conditional contribution
 * is covered where it is visible: in the unit-testable service return value.
 *
 * FINDING (c): **a relative path outside `themes/` is resolved against the
 * public filesystem.** `resolvePathOrUriToUrl()` special-cases `themes/` and
 * sends everything else that is not a URL or a stream wrapper through
 * `generateAbsoluteString('public://' . $s)`. A site builder who types the
 * root-relative path their file actually has — `modules/custom/x/logo.svg`,
 * `sites/default/files/logo.svg`, `libraries/brand/logo.svg` — gets a URL under
 * `sites/default/files/` with that path appended, which resolves to nothing. The
 * field's own description only ever shows a `themes/` example, so the shape that
 * works is discoverable but the shape that silently fails is not rejected.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_preloader')]
#[RunTestsInSeparateProcesses]
final class PreloaderPageOutputTest extends ApexThemeBrowserTestBase {

  use ApexPreloaderFixtureTrait;

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex_preloader', 'filter'];

  /**
   * An anonymously reachable path that is not the front page.
   *
   * The install's front page is `/user/login`, so this is the sibling route
   * that needs no account, no content type and no extra module to reach.
   */
  private const OFF_FRONT_PATH = 'user/password';

  /**
   * The shipped default is `entire_site`, which the next test depends on.
   *
   * ⚠ WRITTEN BECAUSE THE FIRST DRAFT ASSUMED `front_only` AND WAS WRONG.
   * `apex_preloader.schema.yml:64` declares `default_value: 'entire_site'`.
   * Keeping this as its own test is the point: if the default ever moves, this
   * fails BY NAME instead of the sanitizer test below failing and sending the
   * next reader after the wrong code.
   */
  public function testTheShippedDefaultShowsNothingUntilItIsSwitchedOn(): void {
    // INVERTED 2026-09-11. This asserted the opposite -- that a stock install
    // covers every page -- and it was RIGHT when written: apex_preloader had
    // no activating key, so enabling the module was the switch, exactly as
    // this class's docblock above still describes.
    //
    // `782fca86` added `preloader__on`, defaulted it FALSE and put the other
    // 30 keys under rule 27a. All three layers now agree the shipped default
    // is OFF: PreloaderDefaults::ON = FALSE, the schema's
    // `default_value: false`, and PreloaderDecisionService.php:105 falling
    // back to the constant. Shipping it off is deliberate -- CLAUDE.md rule
    // 30a names this module in its account of five features that all acted on
    // the same click moment and all shipped switched on.
    //
    // So the honest assertion is the negative one, and it is worth keeping:
    // it fails the day the default flips back, which is the change rule 30a
    // exists to prevent.
    $this->drupalGet('<front>');
    self::assertFalse(
      $this->overlayIsPresent(),
      'A stock install rendered the preloader. The shipped default is OFF '
      . '(PreloaderDefaults::ON), and rule 30a is why.',
    );

    $this->drupalGet(self::OFF_FRONT_PATH);
    self::assertFalse($this->overlayIsPresent());

    // CONTROL: the overlay must be reachable at all, or the two assertions
    // above would pass on a site where the preloader is simply broken.
    $this->setPreloaderSettings([['preloader__on', TRUE]]);
    $this->drupalGet('<front>');
    self::assertTrue(
      $this->overlayIsPresent(),
      'Switching the preloader on did not render it, so the absence above '
      . 'proves nothing.',
    );
  }

  /**
   * A bogus enum value renders as the DEFAULT keyword, not as itself.
   *
   * THE BEHAVIORAL HALF OF THE ENUM CONTRACT. `EnumOwnershipDriftTest` pins
   * the schema `Choice` list against the PHP constants — a STATIC agreement
   * between two lists. It says nothing about a value outside BOTH, which is
   * the realistic case: config import and hand-edited YAML reach
   * `getDecision()` without meeting the form, and nothing here is
   * `FullyValidatable`, so `Choice` is not enforced on save.
   *
   * ⚠ IT IS TESTED ON `transition`, NOT ON `visibility`, AND THE REASON IS THE
   * WHOLE POINT. The first draft used `preloader__visibility` and **probing
   * showed it pinned nothing**: with `sanitizeVisibility()` gutted to return
   * its argument, the test still passed. A bogus visibility and one defaulted
   * to `entire_site` produce the SAME page — the unhandled branch and the
   * default coincide, so no page-level assertion can separate them. That is a
   * test which cannot fail, and it looked exactly like a passing one.
   *
   * `transition` has no such problem: its value is written straight into
   * `data-transition` on the overlay, so the sanitized and unsanitized
   * outcomes differ in the DOM. Hence the pair below — the default keyword
   * must be present AND the bogus string absent.
   */
  public function testABogusEnumValueRendersAsTheDefault(): void {
    // CONTROL: a valid non-default value is honored, so the setting is live
    // and reaches the attribute at all.
    $this->setPreloaderSettings([
      ['preloader__transition', 'zoom_out'],
    ]);
    $this->drupalGet('<front>');
    self::assertSame(
      'zoom_out',
      $this->overlay()->getAttribute('data-transition'),
      'A valid transition did not reach data-transition, so the assertions '
      . 'below would be about a channel that never carries anything.',
    );

    // A value no Choice list offers must be replaced by the default.
    $this->setPreloaderSettings([
      ['preloader__transition', 'no_such_transition'],
    ]);
    $this->drupalGet('<front>');
    $rendered = (string) $this->overlay()->getAttribute('data-transition');

    self::assertSame(
      PreloaderDefaults::TRANSITION,
      $rendered,
      'A bogus transition was not replaced by the default. Read from '
      . 'PreloaderDefaults rather than restated, so this follows the constant '
      . 'if it moves.',
    );
    self::assertStringNotContainsString(
      'no_such_transition',
      $rendered,
      'The unsanitized value reached the DOM.',
    );
  }

  /**
   * A `*` in a path rule stays inside one segment and does not cross `/`.
   *
   * COVERS `pathMatchesGlobPathname()`, which is PRIVATE and reachable only
   * through `getDecision()`. Driven from outside on purpose: a reflection test
   * would pin the regex, this pins the behavior a site builder configures,
   * over the same call path production uses.
   *
   * TWO RULES OVER ONE PATH, WHICH IS WHAT MAKES IT DECISIVE. Against
   * `user/password`:
   *   - `-/user*` must NOT exclude it. `*` compiles to `[^/]*`, so it cannot
   *     reach past `user`. A naive `.*` translation would wrongly exclude.
   *   - `-/user/*` MUST exclude it, proving the glob matches at all.
   * One rule alone proves nothing: "no match" is also what a broken rule
   * parser produces.
   *
   * ⚠ TWO FIXTURE MISTAKES OF MINE, both caught by these controls rather than
   * by review. `setPreloaderSettings()` takes PAIRS, not a keyed map — its own
   * docblock says so, and passing a map makes the destructure silently produce
   * garbage keys, so the settings never applied and both controls fired. And
   * THE EXCLUDE PREFIX IS `-/`, NOT `-`. A first draft used `-user/*`,
   * which `pathMatchesRules():224` parses as an INCLUDE — so it suppressed
   * every page that was not `user/...`, the opposite of the intent.
   */
  public function testAGlobRuleDoesNotCrossASlash(): void {
    // `*` cannot cross the slash, so this does not reach `user/password`.
    $this->setPreloaderSettings([
      ['preloader__visibility', 'entire_site'],
      ['preloader__path_rules', '-/user*'],
    ]);
    $this->drupalGet(self::OFF_FRONT_PATH);
    self::assertTrue(
      $this->overlayIsPresent(),
      '`-/user*` excluded `user/password`, so `*` crossed a slash — the '
      . 'matcher is behaving like `.*` rather than FNM_PATHNAME.',
    );

    // With the slash written explicitly it does match — the control proving
    // the rule is parsed and the glob works at all.
    $this->setPreloaderSettings([
      ['preloader__visibility', 'entire_site'],
      ['preloader__path_rules', '-/user/*'],
    ]);
    $this->drupalGet(self::OFF_FRONT_PATH);
    self::assertFalse(
      $this->overlayIsPresent(),
      '`-/user/*` did not exclude `user/password`, so the exclusion never '
      . 'matched and the assertion above passed for the wrong reason.',
    );
  }

  /**
   * A stock install covers every page, for a visitor who never asked for it.
   *
   * There is no enable toggle: installing the module is the only decision, and
   * an anonymous visitor on the front page gets the overlay. Asserted for
   * anonymous specifically, because every other test here is authenticated and
   * would not notice a regression that made the overlay admin-only.
   */
  public function testAStockInstallShowsTheOverlayToAnonymous(): void {
    // "Stock install" meant something different when this was written:
    // the module had no activating key, so enabling it was the switch.
    // Since 782fca86 the shipped default is OFF, so the equivalent
    // starting point is now "defaults, switched on" -- which is what
    // setPreloaderSettings([]) does. Nothing else about the test moves.
    $this->setPreloaderSettings([]);
    $this->drupalGet('<front>');

    self::assertTrue($this->overlayIsPresent());
    $this->assertSession()
      ->elementExists('css', 'html.apex-preloader-enabled');
  }

  /**
   * The overlay carries the three attributes its JavaScript reads.
   *
   * `overlay.js` branches on `data-transition`, `data-hide-on` and
   * `data-progress`; the classes are what `overlay.css` selects on. Both sets
   * come from the same config values, through the SDC props, so this is the one
   * assertion that the theme's `{% embed %}` is passing them at all.
   */
  public function testTheOverlayCarriesItsDataAttributesAndModifiers(): void {
    $this->setPreloaderSettings([
      ['preloader__style', 'text'],
      ['preloader__text_text', 'Loading the site'],
      ['preloader__animation', 'pulse'],
      ['preloader__transition', 'zoom_out'],
      ['preloader__hide_on', 'dom_ready'],
      ['preloader__progress', 'bar'],
    ]);
    $this->drupalGet('<front>');

    $overlay = $this->overlay();
    self::assertSame('zoom_out', $overlay->getAttribute('data-transition'));
    self::assertSame('dom_ready', $overlay->getAttribute('data-hide-on'));
    self::assertSame('bar', $overlay->getAttribute('data-progress'));
    self::assertSame('status', $overlay->getAttribute('role'));
    self::assertSame('polite', $overlay->getAttribute('aria-live'));

    $classes = (string) $overlay->getAttribute('class');
    self::assertStringContainsString('apex-preloader--style-text', $classes);
    self::assertStringContainsString(
      'apex-preloader--animation-pulse',
      $classes,
    );
    self::assertStringContainsString(
      'apex-preloader--transition-zoom-out',
      $classes,
    );
  }

  /**
   * The seven JavaScript settings arrive with their transformed values.
   *
   * The payload is not a copy of config: the two display times are clamped and
   * mutually ordered by the decision service before they get here, so a test
   * that only checked the keys existed would miss the transformation.
   *
   * B9-D: `force_show_30s_on` is now additionally gated to visitors holding
   * 'administer themes' (PreloaderDecisionService::getDecision()), so this
   * test logs in as such a visitor — the negative case (an ordinary visitor
   * never seeing the forced 30s) is pinned separately below.
   */
  public function testTheJavaScriptPayloadCarriesTheTransformedValues(): void {
    $this->drupalLogin($this->drupalCreateUser(['administer themes']));
    $this->setPreloaderSettings([
      ['preloader__hide_below_width_value', 768],
      ['preloader__min_display_time_value', 400],
      ['preloader__max_display_time_value', 9000],
      ['preloader__transition', 'blur'],
      ['preloader__progress', 'both'],
      ['preloader__force_show_30s_on', TRUE],
      ['preloader__hide_on', 'dom_ready'],
    ]);
    $this->drupalGet('<front>');

    self::assertSame(
      [
        'hideBelowWidth' => 768,
        'minDisplayTime' => 400,
        'maxDisplayTime' => 9000,
        'transition' => 'blur',
        'progress' => 'both',
        'forceShow30s' => TRUE,
        'hideOn' => 'dom_ready',
      ],
      $this->preloaderJsSettings(),
    );
  }

  /**
   * B9-D: `force_show_30s_on` never reaches a visitor without the permission.
   *
   * Before this fix, `PreloaderDecisionService::getDecision()` passed the
   * stored setting straight through, so switching it on forced a 30-second
   * overlay onto every visitor of the site — including anonymous traffic —
   * for as long as an administrator was tuning it. Both directions on the
   * same setting: anonymous gets the normal timing, the permission holder
   * gets the forced 30s.
   */
  public function testForceShow30sIsHiddenFromVisitorsWithoutAdministerThemes(): void {
    $this->setPreloaderSettings([
      ['preloader__force_show_30s_on', TRUE],
    ]);

    $this->drupalGet('<front>');
    self::assertFalse($this->preloaderJsSettings()['forceShow30s']);
    $contexts = (string) $this->getSession()
      ->getResponseHeader('X-Drupal-Cache-Contexts');
    self::assertStringContainsString('user.permissions', $contexts);

    $this->drupalLogin($this->drupalCreateUser(['administer themes']));
    $this->drupalGet('<front>');
    self::assertTrue($this->preloaderJsSettings()['forceShow30s']);
  }

  /**
   * A maximum below the minimum is raised to the minimum, not left inverted.
   *
   * Both bounds are individually valid here — 5000 and 800 are inside their own
   * schema ranges — so nothing but this rule catches the pair. Without it the
   * JavaScript would be told to force-hide before it is allowed to hide.
   */
  public function testAMaximumBelowTheMinimumIsRaisedToIt(): void {
    $this->setPreloaderSettings([
      ['preloader__min_display_time_value', 5000],
      ['preloader__max_display_time_value', 800],
    ]);
    $this->drupalGet('<front>');

    $settings = $this->preloaderJsSettings();
    self::assertSame(5000, $settings['minDisplayTime']);
    self::assertSame(5000, $settings['maxDisplayTime']);
  }

  /**
   * Out-of-range display times are clamped to the service's own bounds.
   *
   * The form enforces the same numbers and the schema declares them a third
   * time; this pins the only layer that runs for a value arriving by config
   * import, which is the layer the rendered page actually depends on.
   */
  public function testDisplayTimesOutsideTheirBoundsAreClamped(): void {
    $this->setPreloaderSettings([
      ['preloader__min_display_time_value', 999999],
      ['preloader__max_display_time_value', 10],
    ]);
    $this->drupalGet('<front>');

    $settings = $this->preloaderJsSettings();
    self::assertSame(10000, $settings['minDisplayTime']);
    self::assertSame(10000, $settings['maxDisplayTime']);
  }

  /**
   * The critical block is unconditional; the viewport block is not.
   *
   * A width of 0 means "show on all sizes", and the module expresses that by
   * emitting no media query at all rather than one that can never match — so
   * the absence of the second <style> tag is the feature, not an omission.
   */
  public function testTheViewportStyleBlockIsEmittedOnlyForAPositiveWidth(): void {
    // "Stock install" meant something different when this was written:
    // the module had no activating key, so enabling it was the switch.
    // Since 782fca86 the shipped default is OFF, so the equivalent
    // starting point is now "defaults, switched on" -- which is what
    // setPreloaderSettings([]) does. Nothing else about the test moves.
    $this->setPreloaderSettings([]);
    $this->drupalGet('<front>');
    self::assertNotSame('', $this->injectedCss('variables'));
    self::assertSame('', $this->injectedCss('hide-below-width'));

    $this->setPreloaderSettings([
      ['preloader__hide_below_width_value', 900],
    ]);
    $this->drupalGet('<front>');

    self::assertStringContainsString(
      '@media (max-width:900px)',
      $this->injectedCss('hide-below-width'),
    );
    self::assertStringContainsString(
      'html.apex-preloader-enabled .apex-preloader{display:none!important}',
      $this->injectedCss('hide-below-width'),
    );
  }

  /**
   * A stock install emits the four custom properties and a solid background.
   *
   * Every one of the four is consumed by `overlay.css`, so this is the contract
   * between the two files as much as it is a defaults assertion.
   */
  public function testTheCriticalCssCarriesTheFourCustomProperties(): void {
    // "Stock install" meant something different when this was written:
    // the module had no activating key, so enabling it was the switch.
    // Since 782fca86 the shipped default is OFF, so the equivalent
    // starting point is now "defaults, switched on" -- which is what
    // setPreloaderSettings([]) does. Nothing else about the test moves.
    $this->setPreloaderSettings([]);
    $this->drupalGet('<front>');

    $this->assertCriticalDeclaration('--apex-preloader-bg:#ffffff');
    $this->assertCriticalDeclaration('--apex-preloader-spinner:#1f2029');
    $this->assertCriticalDeclaration('--apex-preloader-text-size:24px');
    $this->assertCriticalDeclaration('--apex-preloader-logo-opacity:1');
    $this->assertCriticalDeclaration('background-color:#ffffff');
  }

  /**
   * FINDING (a): the critical CSS uses the overlay token, not the preloader one.
   *
   * Pinned as it stands so the disagreement is visible rather than latent. When
   * the maintainer decides which token is canonical, this assertion is the one
   * to flip.
   */
  public function testTheCriticalCssUsesTheOverlayZIndexToken(): void {
    // "Stock install" meant something different when this was written:
    // the module had no activating key, so enabling it was the switch.
    // Since 782fca86 the shipped default is OFF, so the equivalent
    // starting point is now "defaults, switched on" -- which is what
    // setPreloaderSettings([]) does. Nothing else about the test moves.
    $this->setPreloaderSettings([]);
    $this->drupalGet('<front>');

    $this->assertCriticalDeclaration('z-index:var(--apex-z-overlay,420)');
    $this->assertNoCriticalDeclaration('--apex-z-preloader');
  }

  /**
   * A partly transparent solid background becomes an rgba color.
   *
   * Opacity is merged into the color rather than applied to the element, so
   * that the spinner, text and logo inside stay fully opaque. An `opacity`
   * declaration on `.apex-preloader` would fade all of them.
   */
  public function testASolidBackgroundBelowFullOpacityBecomesRgba(): void {
    $this->setPreloaderSettings([
      ['preloader__background_type', 'solid'],
      ['preloader__background_color', '#336699'],
      ['preloader__background_opacity_value', 80],
    ]);
    $this->drupalGet('<front>');

    $this->assertCriticalDeclaration(
      '--apex-preloader-bg:rgba(51,102,153,0.8)',
    );
    $this->assertCriticalDeclaration(
      'background-color:rgba(51,102,153,0.8)',
    );
    $this->assertNoCriticalDeclaration('opacity:0.8');
  }

  /**
   * A fully opaque solid background keeps its hex, with no rgba conversion.
   */
  public function testAFullyOpaqueSolidBackgroundKeepsItsHex(): void {
    $this->setPreloaderSettings([
      ['preloader__background_type', 'solid'],
      ['preloader__background_color', '#336699'],
      ['preloader__background_opacity_value', 100],
    ]);
    $this->drupalGet('<front>');

    $this->assertCriticalDeclaration('background-color:#336699');
    $this->assertNoCriticalDeclaration('rgba(');
  }

  /**
   * A gradient below full opacity drops the background color underneath it.
   *
   * Leaving an opaque `background-color` there would show through the
   * semi-transparent gradient and defeat the setting, so the custom property is
   * deliberately set to `transparent` while both stops carry the alpha.
   */
  public function testAGradientBelowFullOpacityClearsTheColorUnderneath(): void {
    $this->setPreloaderSettings([
      ['preloader__background_type', 'gradient'],
      ['preloader__background_gradient_from', '#000000'],
      ['preloader__background_gradient_to', '#ffffff'],
      ['preloader__background_opacity_value', 50],
    ]);
    $this->drupalGet('<front>');

    $this->assertCriticalDeclaration('--apex-preloader-bg:transparent');
    $this->assertCriticalDeclaration(
      'background-image:linear-gradient(to bottom,rgba(0,0,0,0.5),rgba(255,255,255,0.5))',
    );
  }

  /**
   * A fully opaque gradient keeps both hex stops and no color underneath.
   */
  public function testAFullyOpaqueGradientKeepsBothHexStops(): void {
    $this->setPreloaderSettings([
      ['preloader__background_type', 'gradient'],
      ['preloader__background_gradient_from', '#112233'],
      ['preloader__background_gradient_to', '#445566'],
    ]);
    $this->drupalGet('<front>');

    $this->assertCriticalDeclaration(
      'background-image:linear-gradient(to bottom,#112233,#445566)',
    );
    $this->assertNoCriticalDeclaration('background-color:');
  }

  /**
   * A transparent background emits the shorthand, which also clears the image.
   *
   * `background:transparent` rather than `background-color:transparent` is what
   * makes switching away from an image type actually stop painting it in the
   * critical window, before the reverted config has anything to do with it.
   */
  public function testATransparentBackgroundEmitsTheShorthand(): void {
    $this->setPreloaderSettings([
      ['preloader__background_type', 'transparent'],
    ]);
    $this->drupalGet('<front>');

    $this->assertCriticalDeclaration('--apex-preloader-bg:transparent');
    $this->assertCriticalDeclaration('background:transparent');
  }

  /**
   * An image background emits a url() plus the color as its fallback.
   *
   * Unlike `apex_region_backgrounds`, a missing image here is not fatal: the
   * color is emitted whether or not a URL resolved, so the region never ends
   * up painting nothing.
   */
  public function testAnImageBackgroundEmitsAUrlAndKeepsTheColorBehindIt(): void {
    $this->setPreloaderSettings([
      ['preloader__background_type', 'image'],
      ['preloader__background_image_url', 'public://apex-test-bg.jpg'],
      ['preloader__background_color', '#010203'],
    ]);
    $this->drupalGet('<front>');

    $declarations = $this->criticalDeclarations();
    self::assertStringContainsString(
      'background-image:url("',
      $declarations,
    );
    self::assertStringContainsString('apex-test-bg.jpg', $declarations);
    self::assertStringContainsString('background-size:cover', $declarations);
    self::assertStringContainsString('background-color:#010203', $declarations);
  }

  /**
   * A hostile image path written straight to config cannot escape the rule.
   *
   * The write-path/read-path asymmetry pin. The settings form renders this key
   * as a plain textfield and the schema types it as an unconstrained string,
   * so config import, `drush cset`, a migration and REST all reach the render
   * path without passing any form validation — which is why the guard has to
   * live at render time, and why this test writes the value directly.
   *
   * `themes/` is the branch that used to compose its URL by hand with no
   * encoding at all, so it is the one that carried the payload. A newline
   * inside a CSS string token is not cosmetic: the tokenizer emits a
   * `<bad-string-token>`, drops the declaration, and resumes on the next line
   * *still inside the rule*, so the `}` below would have closed
   * `.apex-preloader{` and turned the rest into an author-controlled rule.
   *
   * Both guards are asserted because both now apply and either alone would
   * hold: `UrlHelper::encodePath()` percent-encodes the newline and the quote
   * on the way out of the resolver, and `CssUrlEscaper` is the render-time
   * backstop shared with `apex_region_backgrounds`.
   */
  public function testAHostileImagePathCannotBreakOutOfTheCriticalRule(): void {
    $this->setPreloaderSettings([
      ['preloader__background_type', 'image'],
      [
        'preloader__background_image_url',
        "themes/a\"b.jpg\n}html{background:red}\n.x{",
      ],
      ['preloader__background_color', '#010203'],
    ]);
    $this->drupalGet('<front>');

    $css = $this->injectedCss('variables');
    self::assertStringNotContainsString("\n", $css);
    self::assertStringNotContainsString('html{background:red}', $css);
    self::assertStringContainsString('%0A', $css);
    self::assertStringContainsString('%22', $css);

    // The rule survived intact: the declarations that follow the url() are
    // still inside `.apex-preloader{…}`, which is what a breakout would end.
    $this->assertCriticalDeclaration('background-size:cover');
    $this->assertCriticalDeclaration('background-color:#010203');
  }

  /**
   * An image type with no path still paints the fallback color.
   */
  public function testAnImageBackgroundWithNoPathPaintsTheColorAlone(): void {
    $this->setPreloaderSettings([
      ['preloader__background_type', 'image'],
      ['preloader__background_image_url', ''],
      ['preloader__background_color', '#0a0b0c'],
    ]);
    $this->drupalGet('<front>');

    $this->assertCriticalDeclaration('background-color:#0a0b0c');
    $this->assertNoCriticalDeclaration('background-image:url(');
  }

  /**
   * A color that is not six hex digits falls back to the module default.
   *
   * This is the render-time guard that makes the form's browser-only pattern
   * attribute survivable: a value arriving by config import cannot reach the
   * page, it is simply replaced. The cost is that the stored config and the
   * painted page then disagree with nothing to say so.
   */
  public function testAnInvalidColorFallsBackToTheDefault(): void {
    $this->setPreloaderSettings([
      ['preloader__background_color', 'red; }/*'],
      ['preloader__spinner_color', 'not-a-color'],
    ]);
    $this->drupalGet('<front>');

    $this->assertCriticalDeclaration('--apex-preloader-bg:#ffffff');
    $this->assertCriticalDeclaration('--apex-preloader-spinner:#1f2029');
    $this->assertNoCriticalDeclaration('red;');
  }

  /**
   * Only "Hide for authenticated users" varies the gate by session.
   *
   * Both directions on the same page, because the setting is stored once and
   * the difference has to come from the visitor.
   */
  public function testHideForAuthenticatedUsersAffectsOnlyAuthenticated(): void {
    $this->setPreloaderSettings([
      ['preloader__disable_authenticated_on', TRUE],
    ]);

    $this->drupalGet('<front>');
    self::assertTrue($this->overlayIsPresent());

    $this->drupalLogin($this->drupalCreateUser());
    $this->drupalGet('<front>');
    self::assertFalse($this->overlayIsPresent());
  }

  /**
   * Front-page-only visibility hides the overlay everywhere else.
   *
   * Run anonymously and against the install's own front page. Logging in first
   * would defeat the test: the default front page is `/user/login`, which
   * redirects an authenticated visitor to their profile, so `<front>` would no
   * longer be the front page and the assertion would pass for the wrong reason.
   */
  public function testFrontOnlyVisibilityHidesItOffTheFrontPage(): void {
    $this->setPreloaderSettings([
      ['preloader__visibility', 'front_only'],
    ]);

    $this->drupalGet('<front>');
    self::assertTrue($this->overlayIsPresent());

    $this->drupalGet(self::OFF_FRONT_PATH);
    self::assertFalse($this->overlayIsPresent());
  }

  /**
   * All-pages-except-front visibility is the exact mirror.
   */
  public function testExceptFrontVisibilityHidesItOnTheFrontPage(): void {
    $this->setPreloaderSettings([
      ['preloader__visibility', 'except_front'],
    ]);

    $this->drupalGet('<front>');
    self::assertFalse($this->overlayIsPresent());

    $this->drupalGet(self::OFF_FRONT_PATH);
    self::assertTrue($this->overlayIsPresent());
  }

  /**
   * An exclude rule hides the overlay on the path it names and nowhere else.
   *
   * Path rules are matched against the *internal* path, so that is what a rule
   * has to name — the alias a site may have given the page is not what is
   * compared.
   */
  public function testAnExcludeRuleHidesTheOverlayOnThatPathOnly(): void {
    $this->setPreloaderSettings([
      ['preloader__path_rules', '-/' . self::OFF_FRONT_PATH],
    ]);

    $this->drupalGet(self::OFF_FRONT_PATH);
    self::assertFalse($this->overlayIsPresent());

    $this->drupalGet('<front>');
    self::assertTrue($this->overlayIsPresent());
  }

  /**
   * A non-empty include list turns the rules into an allowlist.
   *
   * The asymmetry is worth pinning: an exclude-only list leaves every other
   * path showing, while adding a single include hides every path it does not
   * name. Both halves are the same textarea.
   */
  public function testAnIncludeListHidesEveryPathItDoesNotName(): void {
    $this->setPreloaderSettings([
      ['preloader__path_rules', self::OFF_FRONT_PATH],
    ]);

    $this->drupalGet(self::OFF_FRONT_PATH);
    self::assertTrue($this->overlayIsPresent());

    $this->drupalGet('<front>');
    self::assertFalse($this->overlayIsPresent());
  }

  /**
   * A wildcard matches within one path segment and does not cross a slash.
   *
   * `user/*` matches `user/2`; the same rule must not match `user/2/edit`,
   * which is what separates this glob from a plain prefix match.
   */
  public function testAWildcardDoesNotCrossASlash(): void {
    $account = $this->drupalCreateUser(['change own username']);
    $this->setPreloaderSettings([
      ['preloader__path_rules', 'user/*'],
    ]);
    $this->drupalLogin($account);

    $this->drupalGet('user/' . $account->id());
    self::assertTrue($this->overlayIsPresent());

    $this->drupalGet('user/' . $account->id() . '/edit');
    self::assertFalse($this->overlayIsPresent());
  }

  /**
   * The page varies by the two contexts the hook declares unconditionally.
   *
   * `user.roles` is the one the module genuinely needs and could plausibly
   * lose: "Hide for authenticated users" makes the answer depend on the
   * session, and without this context an anonymous visitor could be served a
   * page cached for an authenticated one. `url.path` is deliberately not
   * asserted in either direction here — see the class docblock.
   */
  public function testThePageVariesByTheContextsTheHookDeclares(): void {
    $this->drupalGet('<front>');

    $contexts = (string) $this->getSession()
      ->getResponseHeader('X-Drupal-Cache-Contexts');
    self::assertStringContainsString('user.roles', $contexts);
    self::assertStringContainsString('theme', $contexts);
  }

  /**
   * A logo style with no resolvable logo falls back to the dot spinner.
   *
   * The template's final `{% else %}` is the only thing standing between a
   * misconfigured logo and an empty overlay, and it is reached whenever the
   * style says logo but `logo_url` is NULL — which a site with no theme logo
   * and no custom path produces without any user error.
   */
  public function testALogoStyleWithNoLogoFallsBackToTheSpinner(): void {
    $this->setPreloaderSettings([
      ['preloader__style', 'logo'],
      ['preloader__logo_use_default_on', FALSE],
      ['preloader__logo_url', ''],
    ]);
    $this->drupalGet('<front>');

    $assert = $this->assertSession();
    $assert->elementExists('css', '#apex-preloader .apex-preloader__dots');
    $assert->elementNotExists('css', '#apex-preloader .apex-preloader__logo');
  }

  /**
   * A custom logo path renders an img with the configured dimensions.
   */
  public function testACustomLogoRendersWithItsConfiguredDimensions(): void {
    $this->setPreloaderSettings([
      ['preloader__style', 'logo'],
      ['preloader__logo_use_default_on', FALSE],
      ['preloader__logo_url', 'public://apex-test-logo.svg'],
      ['preloader__logo_width_value', 200],
      ['preloader__logo_height_value', 90],
    ]);
    $this->drupalGet('<front>');

    $logo = $this->getSession()->getPage()
      ->find('css', '#apex-preloader .apex-preloader__logo');
    self::assertNotNull($logo);
    self::assertSame('200', $logo->getAttribute('width'));
    self::assertSame('90', $logo->getAttribute('height'));
    self::assertStringContainsString(
      'apex-test-logo.svg',
      (string) $logo->getAttribute('src'),
    );
  }

  /**
   * Progress "both" renders the bar and the percentage, above the loader.
   *
   * **The DOM-order assertions are the point, and they replaced a test that
   * could not fail.** Until 2026-08-17 this asserted only that the element
   * carried `apex-preloader__progress--above`, on the stated reasoning that
   * "the only difference the page can show is where it lands — asserted
   * through the modifier class rather than by comparing DOM order." Both
   * halves of that were wrong. The page can show DOM order, and DOM order is
   * the entire mechanism: `overlay.twig` prints the captured progress block
   * before the loader for `above` and after it for `below`, inside a
   * `flex-direction: column` box. The modifier class does nothing — it
   * matches **zero** CSS rules in the shipped stylesheets (measured live on
   * dd.local against two positive controls, `__message--above` and
   * `__progress-bar`, which matched 1 and 2 rules in the same 2505-rule
   * scan). So a test that asserts the class asserts the one part of the
   * output that has no effect.
   *
   * Mutation-probed, which is how that was established rather than argued:
   * with `overlay.twig`'s two `{% if progress_position … %}` branches forced
   * to `false`/`true` — `above` rendering exactly like `below`, the class
   * string untouched — the old test still passed, 3 assertions, green. The
   * version below fails under that same mutation.
   *
   * The class is deliberately **kept**: it is documented component markup
   * (`overlay.component.yml`), it is the symmetric partner of
   * `__message--above`, which does carry a rule (`order: -1`), and it costs a
   * site builder nothing. It is a state hook, not a leftover — what was wrong
   * was testing through it.
   */
  public function testProgressBothRendersTheBarAndThePercentageAbove(): void {
    $this->setPreloaderSettings([
      ['preloader__progress', 'both'],
      ['preloader__progress_position', 'above'],
    ]);
    $this->drupalGet('<front>');

    $assert = $this->assertSession();
    $assert->elementExists(
      'css',
      '#apex-preloader .apex-preloader__progress--above',
    );
    $assert->elementExists(
      'css',
      '#apex-preloader .apex-preloader__progress-fill',
    );
    $assert->elementExists(
      'css',
      '#apex-preloader [data-apex-preloader-percent]',
    );

    $children = $this->overlayInnerChildClasses();
    self::assertLessThan(
      $this->indexOfChild($children, 'apex-preloader__loader'),
      $this->indexOfChild($children, 'apex-preloader__progress'),
      'Progress must precede the loader in DOM order for "above".',
    );
  }

  /**
   * Progress "below" puts the same block after the loader.
   *
   * The counterpart to the test above, and the reason both exist: a single
   * position proves the markup renders, never that the setting moves it.
   */
  public function testProgressBelowPutsTheProgressAfterTheLoader(): void {
    $this->setPreloaderSettings([
      ['preloader__progress', 'both'],
      ['preloader__progress_position', 'below'],
    ]);
    $this->drupalGet('<front>');

    $this->assertSession()->elementExists(
      'css',
      '#apex-preloader .apex-preloader__progress--below',
    );

    $children = $this->overlayInnerChildClasses();
    self::assertGreaterThan(
      $this->indexOfChild($children, 'apex-preloader__loader'),
      $this->indexOfChild($children, 'apex-preloader__progress'),
      'Progress must follow the loader in DOM order for "below".',
    );
  }

  /**
   * Progress "none" renders no progress markup at all.
   */
  public function testProgressNoneRendersNoProgressMarkup(): void {
    $this->drupalGet('<front>');

    $this->assertSession()->elementNotExists(
      'css',
      '#apex-preloader .apex-preloader__progress',
    );
  }

  /**
   * An empty message renders no wrapper, not an empty one.
   *
   * The component decides on the trimmed slot body rather than on a prop, so an
   * empty message and no message are the same thing to it — which is what keeps
   * a stray empty div out of the overlay on a stock install. This is the only
   * message assertion that passes for the right reason today; the three below
   * show why.
   */
  public function testAnEmptyMessageRendersNoWrapper(): void {
    $this->drupalGet('<front>');

    $this->assertSession()->elementNotExists(
      'css',
      '#apex-preloader .apex-preloader__message',
    );
  }

  /**
   * A plain-text message is stored raw and rendered escaped.
   *
   * **Flipped 2026-08-17, when FINDING (b) was fixed theme-side** in
   * `8f3f1c396` (`html.html.twig:63` now passes `preloader_message_html`
   * into the `{% embed … only %}` hash). Until then this asserted the
   * opposite — that nothing reached the page — and it was correct to do so;
   * the module side always worked and the value died in the template. Both
   * halves are still asserted, so a future regression is attributed to the
   * right side of the boundary rather than blamed on the escaping.
   */
  public function testAPlainTextMessageIsStoredAndRenderedEscaped(): void {
    $this->setPreloaderSettings([
      ['preloader__message', 'Hold <em>on</em>'],
      ['preloader__message_format', 'plain_text'],
    ]);
    $this->drupalGet('<front>');

    self::assertSame(
      'Hold <em>on</em>',
      $this->storedSetting('preloader__message'),
    );
    $message = $this->getSession()->getPage()
      ->find('css', '#apex-preloader .apex-preloader__message');
    self::assertNotNull($message);
    // Escaped, so the tag is text the visitor reads, never markup.
    self::assertSame('Hold <em>on</em>', trim($message->getText()));
    self::assertSession()
      ->responseContains('Hold &lt;em&gt;on&lt;/em&gt;');
  }

  /**
   * A stored `basic_html` format renders through its own filter.
   *
   * The format is created rather than assumed — the testing profile ships only
   * `plain_text`, so naming `basic_html` without creating it would exercise
   * core's fallback-format path and prove nothing about this one.
   */
  public function testAFilteredMessageRendersThroughItsFormat(): void {
    FilterFormat::create([
      'format' => 'basic_html',
      'name' => 'Basic HTML',
      'filters' => [
        'filter_html' => [
          'status' => TRUE,
          'settings' => ['allowed_html' => '<em> <strong>'],
        ],
      ],
    ])->save();
    $this->setPreloaderSettings([
      ['preloader__message', 'Hold <em>on</em>'],
      ['preloader__message_format', 'basic_html'],
    ]);
    $this->drupalGet('<front>');

    $message = $this->getSession()->getPage()
      ->find('css', '#apex-preloader .apex-preloader__message');
    self::assertNotNull($message);
    // The tag survives the filter, so it is markup and not escaped text.
    self::assertStringContainsString('<em>on</em>', $message->getHtml());
  }

  /**
   * A format outside the old allowlist renders through its own filter.
   *
   * **INVERTED 2026-10-10 (Plan A, B3).** Until then this pinned the defect:
   * `sanitizeMessageFormat()` replaced any format other than `plain_text`,
   * `basic_html` and `full_html` with `basic_html` at render time, so the
   * site builder's choice survived storage while the page was filtered by
   * something else. The name is kept so the history stays traceable.
   *
   * `basic_html` is still created as well as `editorial_html`: it keeps the
   * old substitution target present, so a reintroduced allowlist would strip
   * `<abbr>` here and fail — the two branches produce different output.
   */
  public function testAnOffAllowlistFormatIsStoredButRenderedAsBasicHtml(): void {
    FilterFormat::create([
      'format' => 'basic_html',
      'name' => 'Basic HTML',
      'filters' => [
        'filter_html' => [
          'status' => TRUE,
          'settings' => ['allowed_html' => '<em> <strong>'],
        ],
      ],
    ])->save();
    FilterFormat::create([
      'format' => 'editorial_html',
      'name' => 'Editorial HTML',
      'filters' => [
        'filter_html' => [
          'status' => TRUE,
          'settings' => ['allowed_html' => '<em> <abbr title>'],
        ],
      ],
    ])->save();
    $this->setPreloaderSettings([
      ['preloader__message', 'Hold <abbr title="on">on</abbr>'],
      ['preloader__message_format', 'editorial_html'],
    ]);
    $this->drupalGet('<front>');

    self::assertSame(
      'editorial_html',
      $this->storedSetting('preloader__message_format'),
    );
    $message = $this->getSession()->getPage()
      ->find('css', '#apex-preloader .apex-preloader__message');
    self::assertNotNull($message);
    // Rendered by editorial_html, which allows <abbr title>; basic_html would
    // have stripped it.
    self::assertStringContainsString('<abbr title="on">on</abbr>', $message->getHtml());
  }

  /**
   * An unset format means the module's default, `basic_html`.
   *
   * Rule 34 and the dropper contract: a value equal to the default is not
   * stored, so "unset" must read as PreloaderDefaults::MESSAGE_FORMAT, never
   * as core's fallback format (plain_text, which would escape the tag).
   */
  public function testAnUnsetFormatRendersThroughTheDefaultFormat(): void {
    FilterFormat::create([
      'format' => 'basic_html',
      'name' => 'Basic HTML',
      'filters' => [
        'filter_html' => [
          'status' => TRUE,
          'settings' => ['allowed_html' => '<em> <strong>'],
        ],
      ],
    ])->save();
    $this->config('apex_theme.settings')
      ->clear('preloader__message_format')
      ->save();
    $this->setPreloaderSettings([
      ['preloader__message', '<strong>Hi</strong>'],
    ]);
    // Control: the format really is unset.
    self::assertNull($this->storedSetting('preloader__message_format'));
    $this->drupalGet('<front>');

    $this->assertSession()->responseContains('<strong>Hi</strong>');
    $this->assertSession()->responseNotContains('&lt;strong&gt;');
    $this->assertSession()->responseHeaderContains(
      'X-Drupal-Cache-Tags',
      'config:filter.format.basic_html',
    );
  }

  /**
   * A stored format renders on a site that has no `basic_html` at all.
   *
   * The reviewer's MAJOR: the old allowlist replaced `apex_test_html` with
   * `basic_html`, which this site lacks, so core's ProcessedText failed
   * closed and the message vanished.
   */
  public function testAStoredFormatRendersOnASiteWithoutBasicHtml(): void {
    // Control: the old substitution target really is absent.
    self::assertNull(FilterFormat::load('basic_html'));
    FilterFormat::create([
      'format' => 'apex_test_html',
      'name' => 'APEX test HTML',
    ])->save();
    $this->setPreloaderSettings([
      ['preloader__message', 'Hello'],
      ['preloader__message_format', 'apex_test_html'],
    ]);
    $this->drupalGet('<front>');

    $message = $this->getSession()->getPage()
      ->find('css', '#apex-preloader .apex-preloader__message');
    self::assertNotNull($message);
    self::assertSame('Hello', trim($message->getText()));
  }

  /**
   * A restricted stored format still strips what it strips.
   *
   * Trusting the stored id must not bypass its filters. `<strong>` is allowed
   * by `basic_html` and not by `strict_html`; the control below proves the
   * two formats really differ on it, so a pass is not a coincidence.
   */
  public function testARestrictedStoredFormatStillStripsWhatItStrips(): void {
    FilterFormat::create([
      'format' => 'basic_html',
      'name' => 'Basic HTML',
      'filters' => [
        'filter_html' => [
          'status' => TRUE,
          'settings' => ['allowed_html' => '<em> <strong>'],
        ],
      ],
    ])->save();
    FilterFormat::create([
      'format' => 'strict_html',
      'name' => 'Strict HTML',
      'filters' => [
        'filter_html' => [
          'status' => TRUE,
          'settings' => ['allowed_html' => '<em>'],
        ],
      ],
    ])->save();
    $text = 'Hold <strong>on</strong>';
    // Control: the chosen tag differs between the two formats.
    self::assertStringContainsString('<strong>', $this->filtered($text, 'basic_html'));
    self::assertStringNotContainsString('<strong>', $this->filtered($text, 'strict_html'));
    $this->setPreloaderSettings([
      ['preloader__message', $text],
      ['preloader__message_format', 'strict_html'],
    ]);
    $this->drupalGet('<front>');

    $message = $this->getSession()->getPage()
      ->find('css', '#apex-preloader .apex-preloader__message');
    self::assertNotNull($message);
    self::assertStringNotContainsString('<strong', $message->getHtml());
    self::assertStringContainsString('on', $message->getText());
  }

  /**
   * A disabled stored format renders nothing and carries its cache tag.
   *
   * Core's ProcessedText fails closed ('' plus a watchdog alert) and tags the
   * element with the format, so re-enabling it invalidates the page. That tag
   * reaches the response only because renderMessage() now merges the
   * isolated render's cache metadata into the page; renderInIsolation()
   * alone discarded it. `basic_html` exists so the old allowlist, which
   * substituted it, would have rendered the message here.
   */
  public function testADisabledStoredFormatRendersNothingAndCarriesItsTag(): void {
    FilterFormat::create([
      'format' => 'basic_html',
      'name' => 'Basic HTML',
    ])->save();
    $retired = FilterFormat::create([
      'format' => 'retired_html',
      'name' => 'Retired HTML',
    ]);
    $retired->save();
    $retired->disable()->save();
    $this->setPreloaderSettings([
      ['preloader__message', 'Hello'],
      ['preloader__message_format', 'retired_html'],
    ]);
    $this->drupalGet('<front>');

    // Control: the overlay itself rendered, so the message's absence is the
    // format failing closed and not the preloader being off.
    $this->assertSession()->elementExists('css', '#apex-preloader');
    $this->assertSession()->elementNotExists(
      'css',
      '#apex-preloader .apex-preloader__message',
    );
    $this->assertSession()->responseHeaderContains(
      'X-Drupal-Cache-Tags',
      'config:filter.format.retired_html',
    );
  }

  /**
   * A library a filter attaches reaches the page with the message.
   *
   * `filter_caption` wraps a captioned image in a figure and attaches
   * `filter/caption` (FilterCaption::process()). renderInIsolation() leaves
   * that attachment on the build, not on the page, so renderMessage() has to
   * carry the build's full bubbleable metadata into the variables. The
   * figure assertion is the control: the filter ran, so a missing stylesheet
   * is the attachment being dropped and not the filter being skipped.
   */
  public function testALibraryAFilterAttachesReachesThePage(): void {
    FilterFormat::create([
      'format' => 'caption_html',
      'name' => 'Caption HTML',
      'filters' => [
        'filter_caption' => ['status' => TRUE],
      ],
    ])->save();
    $this->setPreloaderSettings([
      ['preloader__message', '<img src="/core/misc/druplicon.png" alt="" data-caption="Welcome">'],
      ['preloader__message_format', 'caption_html'],
    ]);
    $this->drupalGet('<front>');

    $this->assertSession()->elementExists(
      'css',
      '#apex-preloader .apex-preloader__message figure',
    );
    $this->assertSession()->responseContains('filter.caption.css');
  }

  /**
   * HTML filtering that strips the image leaves no caption to attach.
   *
   * The same format carries `filter_caption` and a `filter_html` that does
   * not allow `<img>`, run first. The image is stripped, so the caption
   * filter finds nothing and attaches no library: stripping and attachment
   * must agree. The `<em>` control proves the message itself rendered
   * through this format, so the absences are the filters and not a blank
   * message.
   */
  public function testAStrippedCaptionedImageAttachesNoCaptionLibrary(): void {
    FilterFormat::create([
      'format' => 'caption_strict',
      'name' => 'Caption strict',
      'filters' => [
        'filter_html' => [
          'status' => TRUE,
          'weight' => -10,
          'settings' => ['allowed_html' => '<em>'],
        ],
        'filter_caption' => [
          'status' => TRUE,
          'weight' => 10,
        ],
      ],
    ])->save();
    $this->setPreloaderSettings([
      ['preloader__message', 'Hi <em>there</em> <img src="/core/misc/druplicon.png" alt="" data-caption="Welcome">'],
      ['preloader__message_format', 'caption_strict'],
    ]);
    $this->drupalGet('<front>');

    $message = $this->getSession()->getPage()
      ->find('css', '#apex-preloader .apex-preloader__message');
    self::assertNotNull($message);
    self::assertStringContainsString('<em>there</em>', $message->getHtml());
    self::assertStringNotContainsString('<img', $message->getHtml());
    self::assertStringNotContainsString('<figure', $message->getHtml());
    $this->assertSession()->responseNotContains('filter.caption.css');
  }

  /**
   * FINDING (c): a root-relative path outside themes/ resolves under files/.
   *
   * Pinned as it stands. The `themes/` branch is the counter-example in the
   * same test, so the assertion shows the rule rather than just the symptom.
   */
  public function testARootRelativePathOutsideThemesResolvesUnderFiles(): void {
    $this->setPreloaderSettings([
      ['preloader__style', 'logo'],
      ['preloader__logo_use_default_on', FALSE],
      ['preloader__logo_url', 'sites/default/files/brand/logo.svg'],
    ]);
    $this->drupalGet('<front>');

    $src = (string) $this->getSession()->getPage()
      ->find('css', '#apex-preloader .apex-preloader__logo')
      ->getAttribute('src');
    self::assertStringEndsWith(
      '/files/sites/default/files/brand/logo.svg',
      $src,
    );

    $this->setPreloaderSettings([
      ['preloader__logo_url', 'themes/custom/apex_theme/logo.svg'],
    ]);
    $this->drupalGet('<front>');

    $src = (string) $this->getSession()->getPage()
      ->find('css', '#apex-preloader .apex-preloader__logo')
      ->getAttribute('src');
    self::assertStringEndsWith('/themes/custom/apex_theme/logo.svg', $src);
  }

  /**
   * An off-site logo URL with a quote in it is rejected outright.
   *
   * The http(s) branch is the only one whose value is not same-origin, so it is
   * the only one where a character that could break out of an `src` attribute
   * or a CSS url() matters. Rejecting to NULL sends the template down its
   * spinner fallback rather than emitting a half-escaped URL.
   */
  public function testAnOffSiteLogoUrlWithAQuoteIsRejected(): void {
    $this->setPreloaderSettings([
      ['preloader__style', 'logo'],
      ['preloader__logo_use_default_on', FALSE],
      ['preloader__logo_url', 'https://example.com/a"onerror=alert(1).svg'],
    ]);
    $this->drupalGet('<front>');

    $assert = $this->assertSession();
    $assert->elementNotExists('css', '#apex-preloader .apex-preloader__logo');
    $assert->elementExists('css', '#apex-preloader .apex-preloader__dots');
  }

  /**
   * A well-formed off-site logo URL is passed through unchanged.
   */
  public function testAWellFormedOffSiteLogoUrlIsUsedAsIs(): void {
    $this->setPreloaderSettings([
      ['preloader__style', 'logo'],
      ['preloader__logo_use_default_on', FALSE],
      ['preloader__logo_url', 'https://example.com/brand/logo.svg'],
    ]);
    $this->drupalGet('<front>');

    $logo = $this->getSession()->getPage()
      ->find('css', '#apex-preloader .apex-preloader__logo');
    self::assertNotNull($logo);
    self::assertSame(
      'https://example.com/brand/logo.svg',
      $logo->getAttribute('src'),
    );
  }

  /**
   * Filters text through a format in the test process, for a control.
   *
   * The processed_text element, because check_markup() is deprecated in
   * drupal:11.4.0.
   *
   * @param string $text
   *   The raw text.
   * @param string $format
   *   The text format id.
   *
   * @return string
   *   The filtered markup.
   */
  private function filtered(string $text, string $format): string {
    $build = [
      '#type' => 'processed_text',
      '#text' => $text,
      '#format' => $format,
    ];
    return (string) $this->container->get('renderer')
      ->renderInIsolation($build);
  }

  /**
   * The overlay's direct inner children, in DOM order.
   *
   * Only direct children of `.apex-preloader__inner` — the progress block, the
   * message wrapper and the loader — so a nested `__progress-bar` cannot be
   * mistaken for the block that moves.
   *
   * @return list<string>
   *   Each child's class attribute, in source order.
   */
  private function overlayInnerChildClasses(): array {
    $children = $this->getSession()->getPage()->findAll(
      'xpath',
      '//div[@id="apex-preloader"]/div[@class="apex-preloader__inner"]/div',
    );

    return array_values(array_map(
      static fn ($child): string => (string) $child->getAttribute('class'),
      $children,
    ));
  }

  /**
   * The position of the child carrying a class, failing if there is none.
   *
   * @param list<string> $children
   *   Class attributes in source order, from ::overlayInnerChildClasses().
   * @param string $class
   *   The class token to look for.
   *
   * @return int
   *   The zero-based DOM position of the matching child.
   */
  private function indexOfChild(array $children, string $class): int {
    foreach ($children as $index => $classes) {
      if (in_array($class, preg_split('/\s+/', trim($classes)), TRUE)) {
        return $index;
      }
    }

    self::fail(sprintf(
      'No overlay child carries "%s". Children: %s',
      $class,
      $children === [] ? '(none)' : implode(' | ', $children),
    ));
  }

}
