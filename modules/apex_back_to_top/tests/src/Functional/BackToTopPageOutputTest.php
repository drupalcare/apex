<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_back_to_top\Functional;

use Drupal\apex_back_to_top\BackToTopDefaults;
use Drupal\Tests\apex\Functional\ApexThemeBrowserTestBase;
use Drupal\Tests\apex_back_to_top\Traits\ApexBackToTopFixtureTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The output half: what reaches the page, and when it does not.
 *
 * The structural fact that shapes every test here is that **this module has no
 * off switch**. `BackToTopDecisionService::getDecision()` returns `show =>
 * TRUE` for any APEX-themed request except one from an authenticated user while
 * "Hide for authenticated users" is set, and there is no `back_to_top__on` key
 * anywhere. So installing the module *is* the decision: a stock install puts a
 * floating button on every page for every visitor, anonymous included. That one
 * gate is therefore the whole of the module's visibility contract, and it is
 * pinned in both directions.
 *
 * The second fact is that the module paints through three mechanisms at once
 * and each can fail on its own. The markup is an SDC —
 * `apex_back_to_top:button` — rendered by the theme's `include()`; the values
 * are custom properties in an inline `<style>` written by
 * `ApexInlineCssInjector`; the behavior reads a three-key `drupalSettings`
 * payload. A setting can therefore reach one and not the others, which is why
 * the same value is asserted on both sides wherever it travels twice (the
 * scroll threshold is a CSS length *and* a JS number).
 *
 * FINDING (c) — **FIXED 2026-12-08.** The module's defaults and the values
 * `apex_theme` ships are now the same.
 *
 * FINDING (a) — **FIXED 2026-09-27.** The progress stroke size had no
 * effect: `button.twig` set it as an SVG presentation attribute holding a
 * `var()`, which browsers do not substitute. The ring is now a CSS border
 * on `.apex-back-to-top__progress`.
 *
 * FINDING (b) — **FIXED by `ea8608b05`.** Half the numeric settings were
 * clamped and half were not, and the unclamped half was the half that becomes
 * CSS lengths: both scroll values, the border size and the progress size passed
 * through `clamp()`, while the button size, the icon size and both margins
 * reached the page unchanged. A config-set 5000 painted a 5000px button that
 * covered the viewport, with no way back except editing config, and the
 * schema's own `Range` said that value was never legal. All six now clamp
 * through `BackToTopDefaults::BOUNDS`.
 *
 * FINDING (g), not asserted because no assertion can see it: **the button
 * borrows another component's z-index token and outranks the panels it should
 * sit under.** `button.css` sets `z-index: var(--apex-z-notification, 440)`,
 * while the off-canvas panel uses `--apex-z-offcanvas` (410) and its scrim 409,
 * and modals sit at 430. A floating button that paints on top of an open
 * off-canvas menu is the visible consequence; the naming is the cause, since
 * nothing about this button is a notification.
 *
 * **The open question above the assertions here was SETTLED on `dd.local`
 * 2026-08-13, and it was a real defect.** The scroll threshold is a sentinel of
 * that height inside `.apex-back-to-top-sentinel-wrapper`, which `button.css`
 * used to give `height: 0` + `overflow: clip`. That wrapper is the sentinel's
 * containing block, and IntersectionObserver clips a target's rect against
 * every containing block in the chain — so the observed 800px sentinel reported
 * `boundingClientRect.height 800` against `intersectionRect.height 0`, a
 * zero-height line at its own top edge. The button appeared at `scrollY` 54
 * with the threshold at 800 and at 55 with it at 200: the setting had never
 * controlled anything, on every install, with the injected CSS and the JS
 * payload both perfectly correct.
 *
 * The sentinel is absolutely positioned inside a non-clipping wrapper now, and
 * the same measurement gives 854 for 800 and 254 for 200 (the 53px offset is
 * the admin toolbar). **Note what these non-JS assertions can and cannot
 * see:** they prove the configured value reaches both the custom property and
 * the sentinel rule, and they were green throughout the entire period the
 * feature was dead — the failure lived in the geometry, which only a browser
 * resolves. Pinning it against regression belongs to the
 * FunctionalJavascript half (6b.3).
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_back_to_top')]
#[RunTestsInSeparateProcesses]
final class BackToTopPageOutputTest extends ApexThemeBrowserTestBase {

  use ApexBackToTopFixtureTrait;

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex_back_to_top'];

  /**
   * A stock install shows the button to a visitor who never asked for it.
   *
   * There is no enable toggle — no `back_to_top__on` key exists anywhere — so
   * installing the module is the only decision, and an anonymous visitor on the
   * front page gets the button. Asserted for anonymous specifically, because
   * every other test here is anonymous or authenticated by accident rather than
   * by intent, and an regression that made the button admin-only would pass all
   * of them.
   */
  public function testStockInstallShowsTheButtonToAnonymous(): void {
    $this->drupalGet('<front>');

    self::assertTrue($this->buttonIsPresent());
    $this->assertSession()
      ->elementExists('css', '.apex-back-to-top-sentinel-wrapper');
    $this->assertSession()->elementExists('css', '#apex-back-to-top-sentinel');
    self::assertNull($this->storedSetting('back_to_top__on'));
  }

  /**
   * The button's three keyword settings become its modifier classes.
   *
   * Position, shape and style travel config → decision service → SDC prop →
   * `clean_class`, and the classes are what `button.css` selects on. This is
   * the one assertion that the theme's `include()` passes them at all.
   */
  public function testTheKeywordSettingsBecomeModifierClasses(): void {
    $this->setBackToTopSettings([
      ['back_to_top__position', 'bottom-left'],
      ['back_to_top__shape', 'square'],
      ['back_to_top__style', 'outline'],
    ]);
    $this->drupalGet('<front>');

    $classes = $this->buttonClasses();
    self::assertStringContainsString('apex-back-to-top--bottom-left', $classes);
    self::assertStringContainsString('apex-back-to-top--square', $classes);
    self::assertStringContainsString('apex-back-to-top--outline', $classes);
  }

  /**
   * A stock install paints the declared defaults, not the SDC's own.
   *
   * The component declares its own `default:` for all four keyword props and
   * the Twig adds a third layer of `|default()`, so a page could render the
   * right classes while the module's defaults never arrived. These are the
   * `BackToTopDefaults` values.
   */
  public function testTheDefaultKeywordsReachTheButton(): void {
    $this->drupalGet('<front>');

    $classes = $this->buttonClasses();
    self::assertStringContainsString(
      'apex-back-to-top--bottom-right',
      $classes,
    );
    self::assertStringContainsString('apex-back-to-top--circle', $classes);
    self::assertStringContainsString('apex-back-to-top--solid', $classes);
  }

  /**
   * An unrecognized keyword falls back instead of reaching the component.
   *
   * The counter-example to `apex_social`, where an out-of-enum `platform` in
   * block config raises InvalidComponentException from SDC prop validation and
   * takes down every page the block is on. All four keyword props here carry
   * the same kind of `enum`, but `BackToTopDecisionService` sanitizes each one
   * against its own allowlist before the value can reach the component, so a
   * hand-edited config or a `drush` config edit outside the roster degrades to
   * the default rather than to a white screen.
   */
  public function testAnUnknownKeywordFallsBackInsteadOfBreakingThePage(): void {
    $this->setBackToTopSettings([
      ['back_to_top__position', 'top-left'],
      ['back_to_top__shape', 'triangle'],
      ['back_to_top__style', 'ghost'],
      ['back_to_top__icon', 'rocket'],
    ]);
    $this->drupalGet('<front>');

    $this->assertSession()->statusCodeEquals(200);
    $classes = $this->buttonClasses();
    self::assertStringContainsString(
      'apex-back-to-top--bottom-right',
      $classes,
    );
    self::assertStringContainsString('apex-back-to-top--circle', $classes);
    self::assertStringContainsString('apex-back-to-top--solid', $classes);
    self::assertStringNotContainsString('apex-back-to-top--ghost', $classes);
    // The arrow-up default icon, not one of the other two.
    $this->assertSession()
      ->elementExists('css', '#apex-back-to-top path[d^="M12 19V5.5"]');
  }

  /**
   * Each icon choice renders its own SVG path and only its own.
   */
  public function testEachIconChoiceRendersItsOwnPath(): void {
    $icons = [
      ['arrow-up', 'M12 19V5.5M6 11.5l6-6 6 6'],
      ['chevron-up', 'M5 15.5l7-7 7 7'],
      ['arrow-minimal', 'M12 8l5.5 7.5h-11z'],
    ];
    foreach ($icons as [$icon, $path]) {
      $this->setBackToTopSettings([['back_to_top__icon', $icon]]);
      $this->drupalGet('<front>');

      $svg = $this->assertSession()
        ->elementExists('css', '#apex-back-to-top .apex-back-to-top__icon-svg');
      self::assertStringContainsString($path, $svg->getHtml());
    }
  }

  /**
   * The progress ring follows its toggle in both directions.
   *
   * `progress_on` is the module's one true feature toggle: it is the only
   * setting that adds or removes markup rather than changing an attribute.
   *
   * Note which way round the stock install sits. The module declares
   * `BackToTopDefaults::PROGRESS_ON = TRUE`, the schema agrees and the
   * theme's install config also sets TRUE, so on a real APEX install the ring
   * is on out of the box, which is what this asserts first.
   */
  public function testTheProgressRingFollowsItsToggle(): void {
    $this->drupalGet('<front>');
    $this->assertSession()->elementExists('css', '.apex-back-to-top__progress');

    $this->setBackToTopSettings([['back_to_top__progress_on', FALSE]]);
    $this->drupalGet('<front>');
    $this->assertSession()
      ->elementNotExists('css', '.apex-back-to-top__progress');
  }

  /**
   * A stock site stores the module's own defaults and paints them.
   */
  public function testTheShippedSettingsAreTheModulesDefaults(): void {
    foreach (BackToTopDefaults::SCHEMA_DEFAULTS as $key => $default) {
      self::assertSame($default, $this->storedSetting($key), $key);
    }

    $this->drupalGet('<front>');
    $this->assertButtonDeclaration('--apex-back-to-top-size:48px');
    $this->assertButtonDeclaration('--apex-back-to-top-background:#1c1917');
    $this->assertButtonDeclaration('--apex-back-to-top-margin-vertical:24px');
  }

  /**
   * The ring's width and corners come from the stored settings.
   *
   * The ring is a CSS border, so its thickness must read the progress size
   * and its corners must follow the button shape through the radius.
   */
  public function testTheRingFollowsTheSettings(): void {
    $css = (string) file_get_contents(
      dirname(__DIR__, 3) . '/components/button/button.css',
    );
    $matches = [];
    // The ring's own block, not the one it shares with the track.
    self::assertSame(1, preg_match(
      '/^\s*\.apex-back-to-top__progress::after \{([^}]*border:[^}]*)\}/m',
      $css,
      $matches,
    ));
    self::assertStringContainsString('border: var(--apex-back-to-top-progress-size)', $matches[1]);
    self::assertMatchesRegularExpression(
      '/__progress::after \{[^}]*border-radius: var\(--apex-back-to-top-radius\)/',
      $css,
    );

    $radii = ['circle' => '9999px', 'rounded-square' => '12px', 'square' => '0'];
    foreach ($radii as $shape => $radius) {
      $this->setBackToTopSettings([
        ['back_to_top__progress_on', TRUE],
        ['back_to_top__progress_size_value', 6],
        ['back_to_top__shape', $shape],
      ]);
      $this->drupalGet('<front>');
      $this->assertSession()->elementExists('css', '.apex-back-to-top__progress');
      $this->assertButtonDeclaration('--apex-back-to-top-progress-size:6px');
      $this->assertButtonDeclaration('--apex-back-to-top-radius:' . $radius);
    }
  }

  /**
   * The eleven custom properties reach the page with their stored values.
   */
  public function testTheInjectedCssCarriesEveryCustomProperty(): void {
    $this->setBackToTopSettings([
      ['back_to_top__background_color', '#102030'],
      ['back_to_top__border_color', '#405060'],
      ['back_to_top__icon_color', '#708090'],
      ['back_to_top__progress_color', '#a0b0c0'],
      ['back_to_top__hover_color', '#d0e0f0'],
      ['back_to_top__margin_vertical_value', 12],
      ['back_to_top__margin_horizontal_value', 34],
      ['back_to_top__button_size_value', 56],
      ['back_to_top__border_size_value', 3],
      ['back_to_top__icon_size_value', 28],
      ['back_to_top__progress_size_value', 4],
    ]);
    $this->drupalGet('<front>');

    $this->assertButtonDeclaration('--apex-back-to-top-background:#102030');
    $this->assertButtonDeclaration('--apex-back-to-top-border:#405060');
    $this->assertButtonDeclaration('--apex-back-to-top-icon:#708090');
    $this->assertButtonDeclaration('--apex-back-to-top-progress:#a0b0c0');
    $this->assertButtonDeclaration('--apex-back-to-top-hover:#d0e0f0');
    $this->assertButtonDeclaration('--apex-back-to-top-margin-vertical:12px');
    $this->assertButtonDeclaration('--apex-back-to-top-margin-horizontal:34px');
    $this->assertButtonDeclaration('--apex-back-to-top-size:56px');
    $this->assertButtonDeclaration('--apex-back-to-top-border-size:3px');
    $this->assertButtonDeclaration('--apex-back-to-top-icon-size:28px');
    $this->assertButtonDeclaration('--apex-back-to-top-progress-size:4px');
  }

  /**
   * The shape decides the border radius, in PHP rather than in CSS.
   *
   * The radius is the one visual property the shape modifier class does not
   * carry: `buildScopedCss()` maps the keyword to a length and emits it as a
   * custom property, so `button.css` has one radius rule for all three shapes.
   */
  public function testTheShapeDecidesTheBorderRadius(): void {
    $radii = [
      ['circle', '9999px'],
      ['square', '0'],
      ['rounded-square', '12px'],
    ];
    foreach ($radii as [$shape, $radius]) {
      $this->setBackToTopSettings([['back_to_top__shape', $shape]]);
      $this->drupalGet('<front>');

      $this->assertButtonDeclaration(
        '--apex-back-to-top-radius:' . $radius,
      );
    }
  }

  /**
   * The sentinel's height is the scroll threshold, after clamping.
   *
   * The threshold is not a JavaScript number at all: the sentinel is a block of
   * exactly that height at the top of the page, and the IntersectionObserver
   * watches it. This custom property is the threshold's only consumer, so the
   * clamp is only observable here.
   */
  public function testTheSentinelHeightIsTheClampedThreshold(): void {
    $this->setBackToTopSettings([['back_to_top__scroll_threshold_value', 300]]);
    $this->drupalGet('<front>');
    self::assertStringContainsString(
      '--apex-back-to-top-sentinel-height:300px',
      $this->sentinelWrapperDeclarations(),
    );

    $this->setBackToTopSettings([['back_to_top__scroll_threshold_value', 50]]);
    $this->drupalGet('<front>');
    self::assertStringContainsString(
      '--apex-back-to-top-sentinel-height:200px',
      $this->sentinelWrapperDeclarations(),
    );

    $this->setBackToTopSettings([
      ['back_to_top__scroll_threshold_value', 5000],
    ]);
    $this->drupalGet('<front>');
    self::assertStringContainsString(
      '--apex-back-to-top-sentinel-height:800px',
      $this->sentinelWrapperDeclarations(),
    );
  }

  /**
   * The threshold does not travel in the JavaScript payload.
   *
   * A `scrollThreshold` key was attached and normalized by `button.js` for as
   * long as the module has existed, and nothing ever read it — visibility comes
   * from the observer, not from a number. Pinned so the dead key cannot come
   * back: an unread payload key is a second owner for a fact the CSS variable
   * already owns.
   */
  public function testTheThresholdIsNotInTheJavaScriptPayload(): void {
    $this->setBackToTopSettings([['back_to_top__scroll_threshold_value', 300]]);
    $this->drupalGet('<front>');

    self::assertArrayNotHasKey(
      'scrollThreshold',
      $this->backToTopJsSettings(),
    );
  }

  /**
   * The JavaScript payload carries the two values its behavior reads.
   *
   * The payload is not a copy of config: the duration is clamped by the
   * decision service before it gets here, so a test that only checked the keys
   * existed would miss the transformation. Asserted as a whole array rather
   * than key by key, so an unread key added later fails this test.
   */
  public function testTheJavaScriptPayloadCarriesTheClampedValues(): void {
    $this->setBackToTopSettings([
      ['back_to_top__scroll_duration_value', 5000],
      ['back_to_top__hide_below_width_value', 768],
    ]);
    $this->drupalGet('<front>');

    self::assertSame(
      [
        'scrollDuration' => 1000,
        'hideBelowWidth' => 768,
      ],
      $this->backToTopJsSettings(),
    );
  }

  /**
   * A zero scroll value means "the default", not "the floor".
   *
   * Both scroll settings are read as `raw > 0 ? raw : DEFAULT` before the
   * clamp, so a stored 0 resolves to 400 / 500 rather than to the clamp minima
   * of 200 / 100. Since `ea8608b05` aligned the bounds, 0 is out of range for
   * both the schema and the form, so nothing supported can produce it — the
   * guard is what a fresh or hand-edited config lands on, and the two paths
   * differ only for this value.
   */
  public function testZeroScrollValueResolvesToTheDefault(): void {
    $this->setBackToTopSettings([
      ['back_to_top__scroll_threshold_value', 0],
      ['back_to_top__scroll_duration_value', 0],
    ]);
    $this->drupalGet('<front>');

    self::assertStringContainsString(
      '--apex-back-to-top-sentinel-height:400px',
      $this->sentinelWrapperDeclarations(),
    );
    self::assertSame(500, $this->backToTopJsSettings()['scrollDuration']);
  }

  /**
   * Sizes and margins are clamped before they become CSS lengths.
   *
   * FINDING (b), fixed by `ea8608b05` — and like the margin test in the form
   * half, this one was left asserting the defect. Four of the module's eight
   * numeric settings used to reach the page unclamped (button size, icon size,
   * both margins), and those four are precisely the ones that become CSS
   * lengths, so a value outside the schema's own `Range` painted: a 5000px
   * button covered the viewport with no path back except editing config.
   *
   * All six now clamp through `BackToTopDefaults::BOUNDS`, the one owner, so
   * config edited outside the form cannot paint an unusable page. The values
   * below are set directly rather than through the form for exactly that
   * reason — the form's `#max` is the other half of the same fix, and this
   * asserts the half that still has to hold without it.
   */
  public function testTheSizeSettingsAreClamped(): void {
    $this->setBackToTopSettings([
      ['back_to_top__button_size_value', 5000],
      ['back_to_top__icon_size_value', 4000],
      ['back_to_top__margin_vertical_value', 3000],
      ['back_to_top__margin_horizontal_value', 2000],
    ]);
    $this->drupalGet('<front>');

    $this->assertButtonDeclaration('--apex-back-to-top-size:80px');
    $this->assertButtonDeclaration('--apex-back-to-top-icon-size:48px');
    $this->assertButtonDeclaration('--apex-back-to-top-margin-vertical:200px');
    $this->assertButtonDeclaration(
      '--apex-back-to-top-margin-horizontal:200px',
    );
  }

  /**
   * The two clamped sizes stay inside their bounds.
   *
   * The counter-example to the test above, in the same form: border size is
   * clamped to 0-10 and progress size to 1-10, so the same out-of-range config
   * is contained for these two.
   */
  public function testTheClampedSizesStayInsideTheirBounds(): void {
    $this->setBackToTopSettings([
      ['back_to_top__border_size_value', 900],
      ['back_to_top__progress_size_value', 0],
    ]);
    $this->drupalGet('<front>');

    $this->assertButtonDeclaration('--apex-back-to-top-border-size:10px');
    $this->assertButtonDeclaration('--apex-back-to-top-progress-size:1px');
  }

  /**
   * An invalid color is omitted at render, whatever config holds.
   *
   * Config can hold anything — an import, drush and a recipe all reach it
   * without the form — so `sanitizeHex()` is the guard that matters, and it
   * delegates to the canonical `CssColorSanitizer`. A payload that would close
   * the declaration and inject a rule is rejected outright.
   *
   * **What "rejected" produces changed with CLAUDE.md rule 34, and this is
   * the stricter half of that change.** It used to substitute the module's own
   * constant, so a hostile value still produced a declaration — a safe one,
   * but one that also made `apex_theme`'s `@layer apex.tokens` default
   * unreachable. Nothing the sanitizer refuses now reaches the response in any
   * form. The visitor sees the same color either way, because the theme
   * declares these defaults and `BackToTopThemeDefaultsDriftTest` pins its
   * declaration to this module's constants.
   */
  public function testAnInvalidColorIsOmittedAtRender(): void {
    $this->setBackToTopSettings([
      ['back_to_top__background_color', 'red;}html{display:none'],
      ['back_to_top__icon_color', 'not-a-color'],
    ]);
    $this->drupalGet('<front>');

    $this->assertNoButtonDeclaration('--apex-back-to-top-background');
    $this->assertNoButtonDeclaration('--apex-back-to-top-icon');
    self::assertStringNotContainsString(
      'html{display:none',
      $this->injectedCss('variables'),
    );
  }

  /**
   * A key absent from config writes no declaration for that property.
   *
   * The rule-34 contract at its most direct, and the case that makes the
   * change visible on a real site: `apex_theme` ships all twenty keys in its
   * install config, so nothing is unset there, but a sub-theme that ships no
   * back-to-top preset leaves every one of them absent. The module must then
   * write nothing and let the theme's `@layer apex.tokens` declaration paint.
   *
   * Deleting the keys is how "absent" is reached, because it is the only way:
   * config has no third state between a stored value and no key at all, and
   * the settings form cannot produce this one — core's theme-settings submit
   * writes every form value, so a cleared field stores '' rather than removing
   * the key. That path is the form half's own test.
   *
   * The two properties left asserted are the control (rule 33): they prove the
   * rule was emitted and the reader is looking at real output, so the four
   * absences above cannot be an empty match dressed as a clean result.
   */
  public function testAnAbsentKeyWritesNoDeclaration(): void {
    $config = $this->config('apex_theme.settings');
    $config->clear('back_to_top__background_color');
    $config->clear('back_to_top__border_color');
    $config->clear('back_to_top__button_size_value');
    $config->clear('back_to_top__margin_vertical_value');
    $config->save();
    $this->rebuildAll();

    $this->drupalGet('<front>');

    $this->assertNoButtonDeclaration('--apex-back-to-top-background');
    $this->assertNoButtonDeclaration('--apex-back-to-top-border');
    $this->assertNoButtonDeclaration('--apex-back-to-top-size');
    $this->assertNoButtonDeclaration('--apex-back-to-top-margin-vertical');

    $this->assertButtonDeclaration('--apex-back-to-top-icon-size:24px');
    $this->assertButtonDeclaration('--apex-back-to-top-radius:9999px');
  }

  /**
   * A hex written without its hash still paints.
   *
   * `sanitizeHex()` prepends the '#' before validating, so the value a site
   * builder is most likely to paste — the six digits alone — is accepted rather
   * than silently replaced by the default.
   */
  public function testBareHexGainsItsHash(): void {
    $this->setBackToTopSettings([
      ['back_to_top__background_color', '00ff00'],
    ]);
    $this->drupalGet('<front>');

    $this->assertButtonDeclaration('--apex-back-to-top-background:#00ff00');
  }

  /**
   * The viewport guard is emitted only for a positive width.
   *
   * Zero means "show on all sizes" and has to emit no media query at all — a
   * `max-width:0px` query would be harmless but the absence is the contract,
   * and the JS reads the same 0 as "no guard".
   */
  public function testTheViewportGuardIsAbsentAtZero(): void {
    $this->drupalGet('<front>');

    self::assertSame(0, $this->backToTopJsSettings()['hideBelowWidth']);
    self::assertSame('', $this->injectedCss('hide-below-width'));
  }

  /**
   * A positive width emits the media query that hides the button.
   */
  public function testPositiveWidthEmitsTheMediaQuery(): void {
    $this->setBackToTopSettings([
      ['back_to_top__hide_below_width_value', 768],
    ]);
    $this->drupalGet('<front>');

    self::assertStringContainsString(
      '@media (max-width:768px){.apex-back-to-top{display:none!important}}',
      $this->injectedCss('hide-below-width'),
    );
  }

  /**
   * A negative width is floored to zero rather than inverted.
   *
   * The schema's `Range` has a `min` of 0 and the form's `#min` matches, so a
   * negative value can only arrive from config; `max(0, …)` contains it, and
   * the absent media query proves the floor applied rather than a `-5px` query
   * that no viewport can match.
   */
  public function testNegativeWidthIsFlooredToZero(): void {
    $this->setBackToTopSettings([
      ['back_to_top__hide_below_width_value', -5],
    ]);
    $this->drupalGet('<front>');

    self::assertSame(0, $this->backToTopJsSettings()['hideBelowWidth']);
    self::assertSame('', $this->injectedCss('hide-below-width'));
  }

  /**
   * Hiding for authenticated users removes the button and all of its CSS.
   *
   * The gate returns before any config is read, so nothing at all is emitted —
   * not the button, not the custom properties, not the JavaScript settings.
   * That is the whole of the module's one visibility rule.
   */
  public function testHidingForAuthenticatedUsersRemovesEverything(): void {
    $this->setBackToTopSettings([
      ['back_to_top__disable_authenticated_on', TRUE],
    ]);
    $this->drupalLogin($this->drupalCreateUser());
    $this->drupalGet('<front>');

    self::assertFalse($this->buttonIsPresent());
    self::assertSame('', $this->injectedCss('variables'));
    self::assertSame([], $this->backToTopJsSettings());
  }

  /**
   * The same setting leaves anonymous visitors alone.
   *
   * The other half of the gate, and the reason the hook declares a
   * `user.roles` cache context: two visitors on the same URL get different
   * markup.
   */
  public function testHidingForAuthenticatedUsersKeepsItForAnonymous(): void {
    $this->setBackToTopSettings([
      ['back_to_top__disable_authenticated_on', TRUE],
    ]);
    $this->drupalGet('<front>');

    self::assertTrue($this->buttonIsPresent());
  }

  /**
   * By default an authenticated user sees the button too.
   */
  public function testAnAuthenticatedUserSeesTheButtonByDefault(): void {
    $this->drupalLogin($this->drupalCreateUser());
    $this->drupalGet('<front>');

    self::assertTrue($this->buttonIsPresent());
  }

  /**
   * The component's assets are attached only when the button renders.
   *
   * The module declares no library of its own: the button's CSS and JS are the
   * SDC plugin manager's auto-generated `apex_back_to_top--button` library,
   * attached by the `include()` in the theme. So "is the asset on the page" is
   * also the assertion that the component rendered through SDC rather than as
   * plain markup — and that a hidden button costs a visitor nothing.
   */
  public function testTheComponentAssetsFollowTheButton(): void {
    $this->drupalGet('<front>');
    $this->assertSession()->responseContains('components/button/button.css');
    $this->assertSession()->responseContains('components/button/button.js');

    $this->setBackToTopSettings([
      ['back_to_top__disable_authenticated_on', TRUE],
    ]);
    $this->drupalLogin($this->drupalCreateUser());
    $this->drupalGet('<front>');
    $this->assertSession()
      ->responseNotContains('components/button/button.css');
    $this->assertSession()->responseNotContains('components/button/button.js');
  }

  /**
   * The button is inert until JavaScript makes it visible.
   *
   * It ships `aria-hidden="true"` and `button.css` gives it
   * `visibility: hidden`, so a no-JS visitor gets an element that is neither
   * announced nor focusable rather than a dead control in the tab order. The
   * `is-visible` class the behavior adds is deliberately not in the markup.
   */
  public function testTheButtonShipsHiddenAndUnannounced(): void {
    $this->drupalGet('<front>');

    $button = $this->button();
    self::assertSame('true', $button->getAttribute('aria-hidden'));
    self::assertSame('button', $button->getAttribute('type'));
    self::assertSame('Back to top', $button->getAttribute('aria-label'));
    self::assertStringNotContainsString('is-visible', $this->buttonClasses());
  }

}
