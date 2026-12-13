<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_animation\Functional;

use Drupal\Component\Utility\DeprecationHelper;
use Drupal\Core\Extension\ModuleWeight;
use Drupal\apex_animation\ApexAnimationDefaults;
use Drupal\apex_animation\Service\Animation\AnimationOptionsProviderInterface;
use Drupal\Tests\apex\Functional\ApexThemeBrowserTestBase;
use Drupal\Tests\apex_animation\Traits\ApexAnimationFixtureTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The output half: what an APEX page carries once an animation is switched on.
 *
 * This module has no template and no static library file. Everything it does to
 * a page is one of four things — a class on <body>, a class on a container div,
 * a dynamically-built library, or one of two injected <style> blocks — and
 * three structural facts about that set are worth writing down.
 *
 * **The speed <style> is unconditional.** Every APEX-themed page carries a
 * `data-apex-animation="speed"` block declaring four custom properties, whether
 * or not any animation is enabled and whether or not the module has anything to
 * animate. Nothing else about this module is unconditional, so "is
 * apex_animation doing something?" cannot be answered by looking for its
 * markup.
 *
 * **Library attachment is deduplicated in two different places.** The 24
 * gradient stylesheets are per-selection, and `AnimationAttacher` keys them by
 * gradient name so picking the same gradient for the site name and the page
 * title attaches one file, not two; the region-border and region-hover
 * stylesheets are shared, and `ApexAnimationHooks` guards each with its own
 * flag so three enabled regions still attach one file each. Both are cheap to
 * break and invisible when broken.
 *
 * **The scroll animation's admin-route guard is reachable only when apex_theme
 * is also the admin theme.** `attachAnimations()` skips the scroll library on
 * admin routes, but every hook in the module returns early unless the *active*
 * theme is an APEX theme — so under the usual Claro-admin install the guard can
 * never fire, and the thing it protects against only exists on a site that
 * themes its admin pages with APEX. The test sets that up explicitly rather
 * than asserting a skip that would pass for the wrong reason.
 *
 * **FINDING (d) — FIXED 2026-08-11. The page-load class lives on `#apex-page`,
 * not on `<body>`.** It used to be added from `preprocess_html()` while the
 * `--apex-animation-page-load-duration` property it needs was declared on
 * `.apex-page`, a *descendant* div — and custom properties inherit downward
 * only, so `page-load.css`'s `var(…, 800ms)` fallback won for every value a
 * site builder could enter. The number field was real, its `#max` enforced, the
 * value stored, the CSS emitted, and the page always faded in over 800ms. The
 * class moved rather than the property being duplicated onto `:root`, on the
 * maintainer's rule: *keep things related to their own element*. Two things
 * always said the wrapper was the intent — `page-load.css`'s own docblock ("The
 * class is added to the page wrapper"), and the fact that the same injected
 * block duplicates the *view-transition* duration onto `:root` precisely
 * because `::view-transition-*` cannot inherit from `.apex-page`, so the author
 * knew the scoping rule and applied it to the neighboring property.
 * Visible side effect, and it is real: the fade now covers `#apex-page` rather
 * than the whole `<body>`, so the admin toolbar no longer fades with it.
 *
 * **FINDING (f) — FIXED 2026-08-11, and nothing changed on screen.** The
 * text-animation speed default had been declared three times and every
 * declaration was dead: the schema said `5s`, `AnimationFormBuilder::
 * buildAnimationSpeedSelect()` fell back to `5s`, `ApexAnimationHooks::
 * pageAttachments()` fell back to `5s` — while `apex_theme`'s install config
 * shipped `10s` for both keys, so every APEX install painted at 10s and none of
 * the three fallbacks was ever reached. `ApexAnimationDefaults` had left the
 * two settings out of its constants on purpose ("which value is canonical for
 * those is a separate question"), which was honest and left the drift test
 * blind to them. Settled at **10s** — the value every install had actually
 * rendered — so this is a declaration catching up with observed behavior, not a
 * change of behavior. `ApexAnimationDefaults::TEXT_ANIMATION_SPEED` is now the
 * one owner and the schema, the form builder and the render hook all read it.
 *
 * **FINDING (e) — FIXED 2026-08-11.** `hasScrollRevealAnimation()` read a
 * setting that did not exist: `SETTING_SCROLL_REVEAL` named
 * `animation__scroll_reveal_on`, which was in no schema, no form and no default
 * — so the method was a permanent FALSE — and nothing in `modules/apex` or
 * `themes/apex_theme` called it. Dead API on a public interface is worse than
 * dead code, because it reads as a supported capability. Constant, interface
 * method and implementation deleted; pre-release mode, so no deprecation cycle.
 * The pin that replaces it asserts the general rule — every whole setting key
 * the interface names has a schema entry — because the absence of a deleted
 * name is not something a test can usefully fail on.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_animation')]
#[RunTestsInSeparateProcesses]
final class AnimationPageOutputTest extends ApexThemeBrowserTestBase {

  use ApexAnimationFixtureTrait;

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex_animation', 'block'];

  /**
   * The animated region used for the container assertions.
   */
  private const PROBE_REGION = 'top';

  /**
   * A stock install attaches no animation asset at all.
   *
   * Every one of this module's libraries is gated on a setting, and all of
   * those settings default to off / empty, so the baseline is zero files.
   * Asserted first because every other test in this class is a delta from it.
   */
  public function testStockInstallAttachesNoAnimationAssets(): void {
    $this->drupalGet('<front>');
    $this->assertSession()->statusCodeEquals(200);

    $this->assertSame([], $this->animationAssets());
  }

  /**
   * The speed <style> is injected even with every animation switched off.
   *
   * All four properties carry their effective values, and the view-transition
   * duration appears a second time on `:root` — the module's own answer to the
   * fact that `::view-transition-*` pseudo-elements sit outside the DOM tree
   * and cannot inherit from `.apex-page`.
   *
   * The two text speeds come out at 10s, which is now what the schema, the
   * owner constant and `apex_theme`'s install config all say — see FINDING (f).
   * Asserted at the value a real install actually paints with, because that is
   * what this class is for.
   */
  public function testTheSpeedStyleIsAlwaysInjected(): void {
    $this->drupalGet('<front>');

    $css = $this->injectedCss('speed');
    $this->assertNotSame('', $css, 'The speed style block was not injected.');

    $this->assertStringContainsString('.apex-page{', $css);
    $this->assertStringContainsString('--apex-animation-site-name-speed:10s;', $css);
    $this->assertStringContainsString('--apex-animation-title-speed:10s;', $css);
    $this->assertStringContainsString('--apex-animation-page-load-duration:800ms;', $css);
    $this->assertStringContainsString('--apex-animation-view-transition-duration:300ms;', $css);
    $this->assertStringContainsString(
      ':root{--apex-animation-view-transition-duration:300ms;}',
      $css,
      'The view-transition duration is no longer duplicated on :root.',
    );

    // The border block has nothing to say until a region is switched on.
    $this->assertSame('', $this->injectedCss('border'));
  }

  /**
   * The configured speeds reach the properties that carry them.
   *
   * The two text speeds are the ones that work end to end: both selectors the
   * gradient CSS uses sit inside `#apex-page`, so a property declared on
   * `.apex-page` inherits down to them. Contrast FINDING (d) below.
   */
  public function testTheConfiguredSpeedsAreEmitted(): void {
    $this->setAnimationSettings([
      ['animation__site_name_speed', '15s'],
      ['animation__title_speed', '3s'],
      ['animation__view_transitions_duration_value', 750],
    ]);
    $this->drupalGet('<front>');

    $css = $this->injectedCss('speed');
    $this->assertStringContainsString('--apex-animation-site-name-speed:15s;', $css);
    $this->assertStringContainsString('--apex-animation-title-speed:3s;', $css);
    $this->assertStringContainsString(
      ':root{--apex-animation-view-transition-duration:750ms;}',
      $css,
    );
  }

  /**
   * The page-load duration reaches the element that carries the animation.
   *
   * Asserted structurally, which is the only honest way without a browser: the
   * class and the custom property have to be on the *same* element, because
   * custom properties inherit downward only. `#apex-page` is where the
   * property is declared, so `#apex-page` is where the class has to be — and
   * `<body>`, its ancestor, is where it must NOT be. Those two assertions
   * together are the fix for FINDING (d); either one alone would pass while
   * the value stayed inert.
   */
  public function testThePageLoadDurationReachesTheAnimatedElement(): void {
    $this->setAnimationSettings([
      ['animation__page_load_on', TRUE],
      ['animation__page_load_duration_value', 1600],
    ]);
    $this->drupalGet('<front>');
    $assert = $this->assertSession();

    // The class is on the wrapper that declares the property ….
    $assert->elementExists('css', '#apex-page.apex-page.apex-animation-page__fade-in');
    // … and not on <body>, which would never see the property.
    $assert->elementNotExists('css', 'body.apex-animation-page__fade-in');
    // … and the stylesheet that reads the property is attached.
    $this->assertSame(1, $this->countAnimationAssets('css/page-load.css'));

    // The stored value is emitted on that same element, once.
    $css = $this->injectedCss('speed');
    $this->assertStringContainsString(
      '--apex-animation-page-load-duration:1600ms;',
      $css,
    );
    $this->assertSame(
      1,
      substr_count($css, '--apex-animation-page-load-duration'),
      'The page-load duration is declared more than once.',
    );
  }

  /**
   * This module's wrapper class survives another module's Attribute object.
   *
   * `apex_layout` adds `apex-layout__collapse-order` to the same
   * `attributes_apex_page` variable from its own hook_preprocess_page().
   * Whichever module preprocesses second replaces the other's Attribute object
   * unless it checks for one first — and a replaced object drops a class
   * silently rather than failing.
   *
   * `apex_layout` is given a lower weight on purpose, so it writes the
   * variable FIRST and this module's `instanceof` guard is the thing under
   * test. Left at the default alphabetical order, `apex_animation` would write
   * first and the test would pass on `apex_layout`'s guard instead of its own.
   */
  public function testThePageWrapperClassSurvivesAnotherModulesAttribute(): void {
    $this->container->get('module_installer')->install(['apex_layout']);
    DeprecationHelper::backwardsCompatibleCall(\Drupal::VERSION, '11.5.0', fn() => \Drupal::service(ModuleWeight::class)->set('apex_layout', -10), fn() => module_set_weight('apex_layout', -10));

    $this->setAnimationSettings([
      ['animation__page_load_on', TRUE],
      ['layout__collapse_on', TRUE],
    ]);
    $this->drupalGet('<front>');

    $this->assertSession()->elementExists(
      'css',
      '#apex-page.apex-animation-page__fade-in.apex-layout__collapse-order',
    );
  }

  /**
   * A selected gradient attaches its own stylesheet and the shared base.
   *
   * The 23 gradients that were not selected must stay off the page — this is
   * the whole reason the libraries are built per gradient instead of shipped as
   * one file.
   */
  public function testOnlyTheSelectedGradientIsAttached(): void {
    $this->setAnimationSettings([
      ['animation__site_name', 'animate-site-aurora-wave'],
    ]);
    $this->drupalGet('<front>');

    $this->assertSame(1, $this->countAnimationAssets('gradients/aurora-wave.css'));
    $this->assertSame(1, $this->countAnimationAssets('text-animation-base.css'));

    foreach (AnimationOptionsProviderInterface::ANIMATION_TYPES as $gradient) {
      if ($gradient === 'aurora-wave') {
        continue;
      }
      $this->assertSame(
        0,
        $this->countAnimationAssets('gradients/' . $gradient . '.css'),
        $gradient . ' was attached without being selected.',
      );
    }

    $this->assertSession()->elementExists(
      'css',
      'body.animate-site-aurora-wave',
    );
  }

  /**
   * One gradient chosen for both targets is attached once, not twice.
   *
   * `AnimationAttacher::getSelectedGradients()` keys by gradient name for
   * exactly this case; without it the same stylesheet would be requested twice
   * on every page of the site.
   */
  public function testTheSameGradientOnBothTargetsIsAttachedOnce(): void {
    $this->setAnimationSettings([
      ['animation__site_name', 'animate-site-solar-flare'],
      ['animation__title', 'animate-title-solar-flare'],
    ]);
    $this->drupalGet('<front>');

    $this->assertSame(1, $this->countAnimationAssets('gradients/solar-flare.css'));
    $this->assertSession()->elementExists('css', 'body.animate-site-solar-flare');
    $this->assertSession()->elementExists('css', 'body.animate-title-solar-flare');
  }

  /**
   * Two different gradients attach both stylesheets.
   *
   * The other side of the deduplication: keying by name must not collapse two
   * genuinely different selections into one.
   */
  public function testTwoDifferentGradientsAttachBoth(): void {
    $this->setAnimationSettings([
      ['animation__site_name', 'animate-site-aurora-wave'],
      ['animation__title', 'animate-title-cosmic-drift'],
    ]);
    $this->drupalGet('<front>');

    $this->assertSame(1, $this->countAnimationAssets('gradients/aurora-wave.css'));
    $this->assertSame(1, $this->countAnimationAssets('gradients/cosmic-drift.css'));
  }

  /**
   * The scroll animation ships its JS and its settings from stored config.
   *
   * The three numbers are transformed on the way into drupalSettings — the zone
   * becomes a ratio, the durations become CSS time strings — so the assertion
   * has to be on the transformed values, not the stored ones.
   */
  public function testScrollOpacityPassesItsConfiguredValuesToJs(): void {
    $this->setAnimationSettings([
      ['animation__scroll_opacity_on', TRUE],
      ['animation__scroll_opacity_fade_in_value', 2000],
      ['animation__scroll_opacity_fade_out_value', 250],
      ['animation__scroll_opacity_zone_value', 40],
    ]);
    $this->drupalGet('<front>');

    $this->assertSame(1, $this->countAnimationAssets('js/scroll-opacity.js'));

    $settings = $this->getDrupalSettings()['apex_theme']['fullOpacity'];
    $this->assertSame(0.4, $settings['animationHeightRatio']);
    $this->assertSame('2s', $settings['fadeInDuration']);
    $this->assertSame('0.25s', $settings['fadeOutDuration']);
    $this->assertTrue($settings['useIntersectionObserver']);

    // The mobile cut-off comes from the service that owns the site's
    // breakpoint. The JS used to look it up in a namespace that does not
    // carry it and fall back to a hardcoded 577 on every device (NEW-2).
    $this->assertSame(
      $this->container->get('apex.site_breakpoint')->getBreakpointPx(),
      $settings['mobileBreakpoint'],
    );
  }

  /**
   * The scroll animation is skipped on admin routes it would otherwise reach.
   *
   * Reachable only because the admin theme is switched to apex_theme here: with
   * the usual admin theme every hook in the module returns early on
   * `isApexTheme()`, and a "not attached" assertion would pass without the
   * guard existing at all. The front page in the same test is the control.
   *
   * The theme settings form is the admin route used, because any admin route
   * proves the same thing and this one is already known to render under this
   * fixture's permission set.
   */
  public function testScrollOpacityIsSkippedOnAdminRoutes(): void {
    $this->config('system.theme')->set('admin', 'apex_theme')->save();
    $this->setAnimationSettings([['animation__scroll_opacity_on', TRUE]]);

    $this->drupalGet('<front>');
    $this->assertSame(1, $this->countAnimationAssets('js/scroll-opacity.js'));

    $this->loginAsThemeAdmin();
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSame(0, $this->countAnimationAssets('js/scroll-opacity.js'));
  }

  /**
   * An enabled region border scopes its variables to that container's ID.
   *
   * The selector is the container's element ID rather than a class, so the rule
   * lands whether or not the region has blocks — but the class that turns the
   * animation on only exists where the container renders, which is why a block
   * is placed here.
   */
  public function testAnEnabledRegionBorderScopesVariablesToItsContainer(): void {
    $region = self::PROBE_REGION;
    $this->placeRegionBlock($this->probeRegionFor($region), 'probe_top');
    $this->setAnimationSettings([
      ["animation__region_{$region}_border_on", TRUE],
      ["animation__region_{$region}_border_width", 5],
      ["animation__region_{$region}_border_style", 'dashed'],
      ["animation__region_{$region}_border_color", '#ff8800'],
      ["animation__region_{$region}_border_radius", 12],
    ]);
    $this->drupalGet('<front>');

    $css = $this->injectedCss('border');
    $this->assertStringContainsString('#top-container{', $css);
    $this->assertStringContainsString('--apex-animated-border-width:5px', $css);
    $this->assertStringContainsString('--apex-animated-border-style:dashed', $css);
    $this->assertStringContainsString('--apex-animated-border-color:#ff8800', $css);
    $this->assertStringContainsString('--apex-animated-border-radius:12px', $css);
    $this->assertStringContainsString(
      'var(--apex-animated-border-color,var(--r-border))',
      $css,
      'The composite shorthand lost its CSS-native fallback.',
    );

    $this->assertSame(1, $this->countAnimationAssets('css/region-border.css'));
    $this->assertSession()->elementExists(
      'css',
      '#top-container.apex-animation-border--active',
    );
  }

  /**
   * An unsafe color is dropped so the CSS fallback keeps the region painted.
   *
   * `CssColorSanitizer` returns NULL for anything it does not recognize and the
   * declaration is omitted entirely — which matters because the composite
   * shorthand's `var(…, var(--r-border))` only reaches the fallback when the
   * property is *unset*, not when it holds a bad value.
   */
  public function testAnUnsafeBorderColorIsOmittedEntirely(): void {
    $region = self::PROBE_REGION;
    $this->setAnimationSettings([
      ["animation__region_{$region}_border_on", TRUE],
      ["animation__region_{$region}_border_color", 'red;}body{display:none'],
    ]);
    $this->drupalGet('<front>');

    $css = $this->injectedCss('border');
    $this->assertStringContainsString('#top-container{', $css);
    $this->assertStringNotContainsString('display:none', $css);
    $this->assertStringNotContainsString('--apex-animated-border-color:', $css);
    $this->assertStringContainsString(
      'var(--apex-animated-border-color,var(--r-border))',
      $css,
    );
  }

  /**
   * A radius of zero is omitted rather than emitted as `0px`.
   *
   * The default is 0 and the declaration is skipped for it, so the CSS file's
   * own default is what applies. Worth pinning because an emitted `0px` would
   * silently override a value the stylesheet may want to set itself.
   */
  public function testZeroRadiusEmitsNoRadiusDeclaration(): void {
    $region = self::PROBE_REGION;
    $this->setAnimationSettings([
      ["animation__region_{$region}_border_on", TRUE],
      ["animation__region_{$region}_border_radius", 0],
    ]);
    $this->drupalGet('<front>');

    $css = $this->injectedCss('border');
    $this->assertStringContainsString('--apex-animated-border-width:2px', $css);
    $this->assertStringNotContainsString('--apex-animated-border-radius', $css);
  }

  /**
   * Three enabled regions get three rules but one stylesheet each.
   *
   * `ApexAnimationHooks::pageAttachments()` guards both region libraries with
   * their own flag; without the guards the same file would be attached once per
   * enabled region.
   */
  public function testTheRegionLibrariesAreAttachedOncePerPage(): void {
    $settings = [];
    foreach ($this->animatedRegions() as $region) {
      $settings[] = ["animation__region_{$region}_border_on", TRUE];
      $settings[] = ["animation__region_{$region}_hover_on", TRUE];
    }
    $this->setAnimationSettings($settings);
    $this->drupalGet('<front>');

    $this->assertSame(1, $this->countAnimationAssets('css/region-border.css'));
    $this->assertSame(1, $this->countAnimationAssets('css/region-hover.css'));

    $css = $this->injectedCss('border');
    foreach ($this->animatedRegions() as $region) {
      $this->assertStringContainsString('#' . $region . '-container{', $css);
    }
  }

  /**
   * A container carries the class for each of its two toggles, independently.
   *
   * The two are separate settings that both addClass() onto the same
   * `attributes_{region}_container` Attribute object
   * (ApexAnimationHooks::preprocessPage()), so a bug that let one
   * overwrite the other would still leave a class on the element and pass a
   * laxer assertion.
   */
  public function testTheContainerClassesTrackTheirTogglesIndependently(): void {
    $region = self::PROBE_REGION;
    $this->placeRegionBlock($this->probeRegionFor($region), 'probe_top');

    $this->setAnimationSettings([["animation__region_{$region}_hover_on", TRUE]]);
    $this->drupalGet('<front>');
    $assert = $this->assertSession();
    $assert->elementExists('css', '#top-container.apex-animation-hover--active');
    $assert->elementNotExists('css', '#top-container.apex-animation-border--active');

    $this->setAnimationSettings([["animation__region_{$region}_border_on", TRUE]]);
    $this->drupalGet('<front>');
    $assert->elementExists('css', '#top-container.apex-animation-hover--active');
    $assert->elementExists('css', '#top-container.apex-animation-border--active');
  }

  /**
   * The schema's speed default is what an install actually gets.
   *
   * Three sources are compared, each read from its own end: the owner constant,
   * the typed-config default, and the value a real install RESOLVES for the
   * theme. FINDING (f) was these disagreeing silently, so each is asserted
   * rather than any two.
   *
   * ⚠ THE THIRD SOURCE CHANGED ON 2026-09-02 AND THIS TEST DID NOT, so it was
   * red from then until 2026-09-11. It used to read `storedSetting()` — the raw
   * `apex_theme.settings` value — because the theme's install preset carried a
   * fourth copy of every default. **Commit `bb6220e1` (B5) deliberately removed
   * it**, and for a reason bigger than tidiness: `apex_theme` was shipping 46
   * keys owned by six modules it does not depend on, and on a site without
   * those modules the keys have no schema, so installing the theme threw
   * `SchemaIncompleteException` from core outright.
   *
   * The same commit made the read path `stored value -> schema default ->
   * caller default`, so the module still gets `10s` on a real install; what
   * changed is that nothing STORES it any more. This test was therefore
   * asserting a mechanism that had been retired on purpose — a stale fixture,
   * not a defect, and the failure it printed
   * (*"apex_theme's install value disagrees with the module again"*) named the
   * wrong culprit with real confidence.
   *
   * So it now reads the chain the RUNTIME reads, and keeps a control asserting
   * the key is genuinely unstored: if a future change re-seeds it into the
   * theme preset, that is B5's install crash coming back and this test says so.
   */
  public function testTheSpeedSchemaDefaultIsWhatAnInstallGets(): void {
    $mapping = $this->container->get('config.typed')
      ->getDefinition('apex_apex_animation.theme_settings')['mapping'];
    $resolver = $this->container->get('apex.config.schema_defaults');

    foreach (array_keys(ApexAnimationDefaults::textAnimationDefaults()) as $key) {
      $this->assertSame(
        ApexAnimationDefaults::TEXT_ANIMATION_SPEED,
        $mapping[$key]['default_value'],
        $key . ': the schema default drifted from its owner constant.',
      );

      // The control, and it is the half that would catch B5 regressing. The
      // theme must NOT ship this key; a stored value here means apex_theme is
      // carrying a setting for a module it does not depend on again.
      $this->assertNull(
        $this->storedSetting($key),
        $key . ": apex_theme's install preset is carrying this key again. "
        . 'B5 (bb6220e1) removed it because a key with no schema on a site '
        . 'without apex_animation makes installing the theme throw '
        . 'SchemaIncompleteException.',
      );

      // What an install RESOLVES: stored value, then schema default. This is
      // the chain ThemeSettingsAccessTrait walks, so it is what the module
      // actually reads at runtime.
      $this->assertSame(
        ApexAnimationDefaults::TEXT_ANIMATION_SPEED,
        $this->storedSetting($key) ?? $resolver->getDefault($key),
        $key . ': a fresh install does not resolve the speed the module owns.',
      );
    }
  }

  /**
   * The view-transitions stylesheet follows its own toggle.
   *
   * Its duration property is emitted unconditionally — see
   * ::testTheSpeedStyleIsAlwaysInjected() — so the toggle's only observable
   * effect is the stylesheet, and this is the test that says so.
   */
  public function testViewTransitionsAttachOnlyWithTheirToggle(): void {
    $this->drupalGet('<front>');
    $this->assertSame(0, $this->countAnimationAssets('css/view-transitions.css'));

    $this->setAnimationSettings([['animation__view_transitions_on', TRUE]]);
    $this->drupalGet('<front>');
    $this->assertSame(1, $this->countAnimationAssets('css/view-transitions.css'));
  }

}
