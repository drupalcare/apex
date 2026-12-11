<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_preloader\FunctionalJavascript;

use Drupal\Tests\apex\FunctionalJavascript\ApexThemeWebDriverTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Archetype 6 — a full-viewport overlay that intercepts navigation.
 *
 * THE ARCHETYPE, and why `STAGE-2-CHECKLIST.md` § S2-E gives it a row of its
 * own rather than folding it into "a panel opens". This overlay is painted from
 * a **capture-phase** listener on `document`, *before* the navigation it
 * accompanies — which is the finding behind CLAUDE.md rule 30a, where it
 * photographed itself at both ends of a view transition and made the transition
 * do nothing.
 *
 * **The whole mechanism is a discrimination.** `isRealNavigationClick()` has
 * THIRTEEN rejection branches — no link, a non-left button, any modifier key, a
 * missing href, a `#` fragment, `javascript:`, a `download` attribute, a
 * `target` other than `_self`, a cross-origin URL, the admin toolbar, an
 * explicit opt-out attribute, a link that opens a modal, and any click while a
 * modal is open. Every one of them exists because **an overlay shown without a
 * navigation is STRANDED**: opaque, full-viewport, and unhideable, because the
 * load event that would have hidden it fired long ago.
 *
 * So the two halves are equally important, and the second is the one no other
 * tier can reach: it must appear for a real navigation, and it must **not**
 * appear for anything else.
 *
 * WHAT IS ALREADY COVERED. `PreloaderPageOutputTest` and
 * `PreloaderSettingsFormTest` pin the served half — the markup, the critical
 * CSS, the settings round-trip. **They prove the overlay is DELIVERED. Nothing
 * there can press a link.**
 *
 * HOW A NAVIGATION IS OBSERVED WITHOUT LEAVING THE PAGE. A bubble-phase
 * listener calls `preventDefault()`. The module's listener is capture-phase, so
 * it has already run and already decided by the time the bubble phase cancels
 * the navigation — the decision under test is unaffected, and the page stays
 * put so it can be asserted on. That is also, precisely, the stranded state the
 * failsafe exists for, which is why test 3 can use it.
 *
 * DETACH IS ASSERTED, in both directions. The click and submit listeners are
 * bound to `document` behind a `data-apex-preloader-nav` stamp on `<body>`.
 * `detach(…, 'unload')` aborts them and clears the stamp when its context
 * holds `#apex-preloader` (the last test below, detaching `document.body`),
 * and leaves them armed for any other fragment, because core detaches Ajax,
 * BigPipe and dialog fragments with 'unload' too
 * (`PreloaderSurvivesFragmentDetachTest`).
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_preloader')]
#[RunTestsInSeparateProcesses]
final class PreloaderNavigationInterceptTest extends ApexThemeWebDriverTestBase {

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex_preloader', 'node'];

  /**
   * The overlay element.
   */
  private const OVERLAY = '#apex-preloader';

  /**
   * The failsafe window, in milliseconds.
   *
   * This is `preloader__max_display_time_value`, which the JS floors at 500 and
   * uses as the stranded-overlay timeout. Short so test 3 does not idle, and
   * comfortably above the floor so the value under test is the one stored.
   */
  private const FAILSAFE_MS = 1500;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->drupalCreateContentType(['type' => 'article', 'name' => 'Article']);
    $this->drupalCreateNode([
      'type' => 'article',
      'title' => 'Preloader target',
      'promote' => 1,
    ]);

    $settings = $this->config('apex_theme.settings');
    // ACTIVATES THE FEATURE. Every setting below narrows HOW the overlay
    // behaves; none of them turns it on. `782fca86` gave apex_preloader
    // an activating key defaulted FALSE (PreloaderDefaults::ON), so
    // without this the overlay never renders and all four tests failed
    // on 'The overlay must be on the page before anything can intercept
    // with it' -- the first time this tier was ever run, 2026-09-11.
    $settings->set('preloader__on', TRUE);
    $settings->set('preloader__max_display_time_value', self::FAILSAFE_MS);
    // Anonymous visitors are the case under test, and the test user is
    // authenticated — without this the module stands down and every assertion
    // below would be measuring a feature that deliberately did nothing.
    $settings->set('preloader__disable_authenticated_on', FALSE);
    $settings->save();
    $this->resetAll();
  }

  /**
   * A real navigation click paints the overlay before the page leaves.
   */
  public function testARealNavigationClickPaintsTheOverlay(): void {
    $this->drupalGet('<front>');
    $this->assertNotNull(
      $this->assertSession()->waitForElement('css', self::OVERLAY),
      'The overlay must be on the page before anything can intercept with it.',
    );
    $this->holdTheNavigation();

    $this->assertFalse(
      $this->overlayIsShowing(),
      'The overlay is at rest before the click — the baseline that makes the '
      . 'assertion below a change rather than a coincidence.',
    );

    $this->clickASameOriginLink();

    $this->assertJsCondition(
      'document.querySelector("' . self::OVERLAY . '")'
      . '.getAttribute("aria-hidden") === "false"',
      5000,
      'A same-origin left-click on a plain link must paint the overlay. This '
      . 'is the archetype: it happens in the capture phase, before the '
      . 'navigation, so the visitor never sees a blank gap.',
    );
    $this->assertTrue(
      (bool) $this->getSession()->evaluateScript(
        'document.documentElement.classList.contains("apex-preloader-active")',
      ),
      'The page is locked while the overlay is up, which is what stops the '
      . 'visitor interacting with a page that is on its way out.',
    );
  }

  /**
   * Clicks that will never navigate must leave the overlay alone.
   *
   * THE CONTROL, and the half that matters most. Each case below is a distinct
   * branch of `isRealNavigationClick()`, and each one getting this wrong
   * produces the same user-visible disaster: an opaque full-viewport overlay
   * with no navigation behind it to clear it.
   *
   * They are asserted in one test on purpose — they share a fixture and a
   * single failure message would be ambiguous, so each carries its own.
   */
  public function testClicksThatWillNotNavigateAreIgnored(): void {
    $this->drupalGet('<front>');
    $this->assertNotNull(
      $this->assertSession()->waitForElement('css', self::OVERLAY),
    );
    $this->holdTheNavigation();

    $cases = [
      'a #fragment link' => "a.href = '#somewhere';",
      'a target=_blank link' => "a.href = '/node/1'; a.target = '_blank';",
      'an opted-out link' => "a.href = '/node/1'; "
      . "a.setAttribute('data-apex-preloader-ignore', '');",
      'a cross-origin link' => "a.href = 'https://example.com/x';",
    ];

    foreach ($cases as $label => $setup) {
      $this->getSession()->executeScript(
        'const a = document.createElement("a");'
        . $setup
        . 'a.id = "apex-probe-link"; a.textContent = "probe";'
        . 'document.body.appendChild(a); a.click(); a.remove();',
      );
      $this->getSession()->wait(300);
      $this->assertFalse(
        $this->overlayIsShowing(),
        sprintf(
          'Clicking %s must NOT show the overlay. It never navigates, so '
          . 'nothing would ever clear the overlay again — the visitor is left '
          . 'staring at an opaque screen.',
          $label,
        ),
      );
    }

    // A modifier click on an otherwise perfectly real link: the browser opens
    // it in a new tab, so this page does not navigate either.
    $this->getSession()->executeScript(
      'const a = document.createElement("a");'
      . 'a.href = "/node/1"; a.textContent = "probe";'
      . 'document.body.appendChild(a);'
      . 'a.dispatchEvent(new MouseEvent("click", '
      . '{bubbles: true, cancelable: true, button: 0, ctrlKey: true}));'
      . 'a.remove();',
    );
    $this->getSession()->wait(300);
    $this->assertFalse(
      $this->overlayIsShowing(),
      'A ctrl-click opens a new tab and leaves this page where it is, so the '
      . 'overlay must stay down.',
    );
  }

  /**
   * The failsafe clears an overlay that was shown and then stranded.
   *
   * This is the net under every one of the thirteen branches above. When a
   * click arms the overlay and no navigation follows — a canceled unload, a
   * handler that calls `preventDefault()` later, a branch nobody thought of —
   * `showPreloader()`'s timer is the only thing that takes it back down.
   */
  public function testTheFailsafeClearsAStrandedOverlay(): void {
    $this->drupalGet('<front>');
    $this->assertNotNull(
      $this->assertSession()->waitForElement('css', self::OVERLAY),
    );
    $this->holdTheNavigation();

    // LET THE PAGE-LOAD TIMERS SPEND THEMSELVES FIRST. `init()` arms its OWN
    // fallback -- `setTimeout(doHide, maxDisplayTime)` -- which hides the
    // overlay after the same interval as the click failsafe. Click while both
    // are pending and "the overlay went away" says nothing about which one did
    // it. MEASURED: with the click failsafe deleted outright, the first version
    // of this test still passed, because the init fallback was quietly covering
    // for it. Waiting here leaves exactly one timer able to hide the overlay.
    $this->assertJsCondition(
      'document.querySelector("' . self::OVERLAY . '")'
      . '.getAttribute("aria-hidden") === "true"',
      self::FAILSAFE_MS * 4,
      'The page-load hide completes before the click, so the only timer left '
      . 'that can hide the overlay is the one under test.',
    );
    $this->getSession()->wait(self::FAILSAFE_MS + 500);
    $this->assertFalse(
      $this->overlayIsShowing(),
      'Settled: no page-load timer is still pending.',
    );

    $this->clickASameOriginLink();
    $this->assertJsCondition(
      'document.querySelector("' . self::OVERLAY . '")'
      . '.getAttribute("aria-hidden") === "false"',
      5000,
      'The click re-arms the overlay on a settled page — the stranded state, '
      . 'reproduced with nothing else able to clear it.',
    );

    $this->assertJsCondition(
      'document.querySelector("' . self::OVERLAY . '")'
      . '.getAttribute("aria-hidden") === "true"',
      self::FAILSAFE_MS * 4,
      'The failsafe must take the overlay back down. Without it a stranded '
      . 'overlay is permanent: opaque, full-viewport, and unhideable, because '
      . 'the load event that would have hidden it fired long ago.',
    );
  }

  /**
   * Cancels navigation in the BUBBLE phase, after the module has decided.
   *
   * The module listens in the capture phase, so its decision is already made
   * and its overlay already painted by the time this runs. Cancelling here
   * changes nothing about what is under test and keeps the page available to
   * assert on.
   */

  /**
   * Detach(…, 'unload') removes the listeners it put on document and window.
   *
   * THE DEFECT THIS EXISTS FOR, fixed 2026-08-26. `detach()` called
   * `once.remove()` and stopped. That clears the stamp which stops `init()`
   * running twice; it does nothing about the three listeners `init()` had
   * added to `document` and `window` — `click` and `submit` in the capture
   * phase, and `pageshow`. All three were anonymous arrow functions, so
   * nothing held a reference that could remove them.
   *
   * TWO FAILURES, AND THE FIRST IS THE ONE A USER MEETS. The guard attribute
   * `data-apex-preloader-nav` was never cleared either, so a re-attach returned
   * EARLY and the new preloader got no listeners at all — while the old closure
   * kept firing against an element no longer in the document. A click then
   * called `showPreloader()` on a detached node, which locks the page against
   * an overlay nobody can see. The second is accumulation: `pageshow` is
   * created inside `init()`, and clearing the stamp makes a re-attach re-run
   * `init()` on the same element, adding one more window listener every cycle.
   *
   * WHY NO GATE SAW IT, and it is the reason this is worth a test rather than
   * a comment: both are invisible on a page that never detaches, which is
   * nearly every page. They need AJAX, BigPipe or a Views refresh to surface
   * at all, and the two tests above never detach anything.
   *
   * THE RE-ATTACH HALF IS THE CONTROL. Asserting only that the guard is gone
   * would pass just as well against a `detach()` that tore everything down and
   * never let the behavior work again — which is a worse bug than the leak,
   * because the leak at least still intercepts navigation.
   */
  public function testDetachOnUnloadRemovesTheDocumentLevelListeners(): void {
    $this->drupalGet('<front>');
    $this->assertNotNull(
      $this->assertSession()->waitForElement('css', self::OVERLAY),
      'The overlay must be on the page before there is anything to detach.',
    );

    // The guard attribute is the observable proof that attach() ran and put
    // its listeners on `document` — it is set in the same function, beside
    // them.
    $this->assertTrue(
      $this->navListenersArmed(),
      'attach() must arm the navigation listeners first. Without this the '
      . 'assertion below would pass on a page where they were never added.',
    );

    $this->getSession()->evaluateScript(
      'Drupal.detachBehaviors(document.body, drupalSettings, "unload");',
    );

    $this->assertFalse(
      $this->navListenersArmed(),
      'detach(…, "unload") must disarm the document-level listeners. While '
      . 'this attribute survives, a re-attach returns early and the NEXT '
      . 'preloader gets no listeners, while the previous closure keeps firing '
      . 'against an element that has left the document.',
    );

    // THE CONTROL. Re-attaching must arm them again; a detach that leaves the
    // behavior permanently dead would satisfy the assertion above.
    $this->getSession()->evaluateScript(
      'Drupal.attachBehaviors(document.body, drupalSettings);',
    );
    $this->assertTrue(
      $this->navListenersArmed(),
      'A re-attach must arm the listeners again. If it does not, detach() has '
      . 'broken the behavior rather than cleaned it up — worse than the leak, '
      . 'because the leak at least still intercepted navigation.',
    );
  }

  /**
   * Whether the document-level navigation listeners are currently armed.
   *
   * `attachNavigationListener()` sets `data-apex-preloader-nav` on the body in
   * the same function that adds the listeners, and the fixed `detach()` removes
   * it in the same block that aborts them. It is the only handle the DOM
   * exposes: listeners added with a signal cannot be enumerated from script,
   * so this asserts on the flag that shares their lifetime.
   *
   * @return bool
   *   TRUE when the guard attribute is present.
   */
  private function navListenersArmed(): bool {
    return (bool) $this->getSession()->evaluateScript(
      'document.body.hasAttribute("data-apex-preloader-nav")',
    );
  }

  /**
   * Holds the pending navigation open long enough to observe the overlay.
   */
  private function holdTheNavigation(): void {
    $this->getSession()->executeScript(
      'document.addEventListener("click", (e) => {'
      . 'const a = e.target.closest("a"); if (a) { e.preventDefault(); }'
      . '}, false);',
    );
  }

  /**
   * Clicks a plain same-origin link that the module should act on.
   */
  private function clickASameOriginLink(): void {
    $this->getSession()->executeScript(
      'const a = document.createElement("a");'
      . 'a.href = "/node/1"; a.textContent = "go";'
      . 'a.id = "apex-real-link";'
      . 'document.body.appendChild(a); a.click();',
    );
  }

  /**
   * Whether the overlay is currently presented to the visitor.
   *
   * Reads `aria-hidden`, which `showPreloader()` and `hidePreloader()` both
   * set, rather than a class — the classes differ between the instant-show and
   * transition paths, and this is the one signal both agree on.
   *
   * @return bool
   *   TRUE when the overlay is showing.
   */
  private function overlayIsShowing(): bool {
    return (bool) $this->getSession()->evaluateScript(
      '(() => { const el = document.querySelector("' . self::OVERLAY . '");'
      . 'return el ? el.getAttribute("aria-hidden") === "false" : false; })()',
    );
  }

}
