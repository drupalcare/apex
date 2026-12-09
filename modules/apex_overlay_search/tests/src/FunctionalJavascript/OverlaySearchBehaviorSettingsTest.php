<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_overlay_search\FunctionalJavascript;

use Drupal\Tests\apex\FunctionalJavascript\ApexThemeWebDriverTestBase;
use Drupal\Tests\apex_overlay_search\Traits\ApexOverlaySearchFixtureTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The four settings whose EFFECT only a live browser can see.
 *
 * `OverlaySearchRenderTest` proves all fifteen settings reach
 * `drupalSettings`; this class proves that `autoFocusInput`,
 * `returnFocusOnClose`, `focusTrap` and `animationDuration` do something.
 * They act inside `requestAnimationFrame` or `transitionend`, which a DOM-only
 * test cannot observe. An automated browser tab reports
 * `document.hidden === true`, where `requestAnimationFrame` never fires and
 * transitions freeze, so a frozen clock looks like a dead feature.
 *
 * Every test sets its setting both ways: an ON-only test passes on a build
 * where the setting is ignored.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_overlay_search')]
#[RunTestsInSeparateProcesses]
final class OverlaySearchBehaviorSettingsTest extends ApexThemeWebDriverTestBase {

  use ApexOverlaySearchFixtureTrait;

  /**
   * {@inheritdoc}
   *
   * Transitions stay on here. `WebDriverTestBase` defaults this to TRUE and
   * installs core's `css_disable_transitions_test`, whose bare
   * `* { transition: none !important }` beats even the overlay's inline
   * `transition`, so `transitionend` never fires and `focusFirstInput()` and
   * the focus return are skipped. Core's docblock says "Set to FALSE to test
   * CSS animations."
   *
   * The tests wait on real animations, so they are slower; each wait is an
   * `assertJsCondition` with a generous timeout rather than a sleep.
   *
   * @var bool
   */
  protected $disableCssAnimations = FALSE;

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = [
    'apex_overlay_search',
    'block',
    'node',
    // The overlay region's block is `apex_search_form`, which depends on
    // apex_search; without it core skips the optional config.
    'apex_search',
    'search_api',
    'search_api_db',
    // Views: the search box renders only when a results page exists.
    'views',
  ];

  /**
   * The trigger the theme renders into the header.
   */
  private const TRIGGER = '.apex-overlay-search__trigger--open button';

  /**
   * The autoFocusInput setting decides whether the field takes focus on open.
   */
  public function testAutoFocusInputFocusesTheFieldOnlyWhenItIsOn(): void {
    $this->enableSearchEngine();

    // ON.
    $this->openOverlayWith([['overlay_search__auto_focus_input', TRUE]]);
    $this->assertJsCondition(
      "document.activeElement && document.activeElement.type === 'search'",
      5000,
      'With autoFocusInput ON the search field never took focus, so a keyboard '
      . 'user lands on an open overlay with focus still behind it.',
    );

    // OFF: the control. The wait matters: `onOpenEnd` flips aria-hidden to
    // "false" and then schedules the focus 100ms later, so the assertion must
    // come after that window or it passes even when focus is unconditional.
    $this->openOverlayWith([['overlay_search__auto_focus_input', FALSE]]);
    $this->assertJsCondition(
      "document.getElementById('overlay-search')"
      . ".getAttribute('aria-hidden') === 'false'",
      10000,
      'The open transition never completed, so the focus window never opened '
      . 'and this control would pass without testing anything.',
    );
    // Comfortably past focusFirstInput()'s 100ms timer.
    usleep(600000);
    $this->assertSame(
      'false',
      $this->getSession()->evaluateScript(
        "String(!!document.activeElement && document.activeElement.type === 'search')",
      ),
      'With autoFocusInput OFF the search field took focus anyway, so the '
      . 'setting is ignored and only its ON state ever worked.',
    );
  }

  /**
   * With no transition, the overlay still completes: exposed and focused.
   *
   * `transitionend` never fires when the height transition does not run (a
   * 0ms duration here; prefers-reduced-motion in real browsers, where
   * apex_theme sets `transition: none !important`). Both paths go through
   * finishAfterTransition().
   */
  public function testAnOverlayWithNoTransitionStillCompletes(): void {
    $this->enableSearchEngine();

    $this->openOverlayWith([
      ['overlay_search__animation_duration', 0],
      ['overlay_search__auto_focus_input', TRUE],
    ]);

    $this->assertJsCondition(
      "document.getElementById('overlay-search')"
      . ".getAttribute('aria-hidden') === 'false'",
      5000,
      'With no transition the open overlay stayed hidden from assistive tech.',
    );
    $this->assertJsCondition(
      "document.activeElement && document.activeElement.type === 'search'",
      5000,
      'With no transition the search field never took focus.',
    );
  }

  /**
   * The returnFocusOnClose setting decides whether focus goes back.
   *
   * Focus is parked outside the overlay first. Opening, focusing the field
   * and pressing Escape cannot discriminate: closing makes the panel `inert`
   * and the browser moves focus to the trigger itself. A button outside the
   * overlay is not moved by the browser, so focus on the trigger means the
   * module put it there. The overlay is closed through the module's public
   * API, since Escape and the close button need focus inside the panel.
   */
  public function testReturnFocusOnCloseSendsFocusBackOnlyWhenItIsOn(): void {
    $this->enableSearchEngine();

    $parkFocusOutside = <<<'JS'
(function () {
  var probe = document.getElementById('apex-focus-probe');
  if (!probe) {
    probe = document.createElement('button');
    probe.id = 'apex-focus-probe';
    probe.type = 'button';
    probe.textContent = 'probe';
    document.body.appendChild(probe);
  }
  probe.focus();
  return document.activeElement === probe ? 'PARKED' : 'NOT_PARKED';
})()
JS;

    $closeViaApi = "Drupal.apex.overlaySearchToggle(false);";

    $whereIsFocus = <<<'JS'
(function () {
  var ae = document.activeElement;
  if (!ae) { return 'NONE'; }
  if (ae.closest('.apex-overlay-search__trigger--open')) { return 'TRIGGER'; }
  if (ae.id === 'apex-focus-probe') { return 'PROBE'; }
  return 'OTHER:' + ae.tagName;
})()
JS;

    // ON — the module must move focus to the trigger.
    $this->openOverlayWith([
      ['overlay_search__auto_focus_input', FALSE],
      ['overlay_search__return_focus_on_close', TRUE],
    ]);
    $this->assertSame(
      'PARKED',
      $this->getSession()->evaluateScript($parkFocusOutside),
      'Could not park focus outside the overlay, so the comparison below '
      . 'would measure nothing.',
    );
    $this->getSession()->evaluateScript($closeViaApi);
    $this->assertJsCondition(
      "(function () { var p = document.getElementById('overlay-search');"
      . ' return p && !p.classList.contains("is-toggled"); })()',
      10000,
      'The overlay did not close through its own toggle API.',
    );
    $this->assertSame(
      'TRIGGER',
      $this->getSession()->evaluateScript($whereIsFocus),
      'With returnFocusOnClose ON focus was not sent back to the trigger, so '
      . 'a keyboard user is left wherever they happened to be.',
    );

    // OFF — the control. Focus must stay exactly where it was parked.
    $this->openOverlayWith([
      ['overlay_search__auto_focus_input', FALSE],
      ['overlay_search__return_focus_on_close', FALSE],
    ]);
    $this->assertSame(
      'PARKED',
      $this->getSession()->evaluateScript($parkFocusOutside),
      'Could not park focus outside the overlay for the control half.',
    );
    $this->getSession()->evaluateScript($closeViaApi);
    $this->assertJsCondition(
      "(function () { var p = document.getElementById('overlay-search');"
      . ' return p && !p.classList.contains("is-toggled"); })()',
      10000,
      'The overlay did not close through its own toggle API.',
    );
    $this->assertSame(
      'PROBE',
      $this->getSession()->evaluateScript($whereIsFocus),
      'With returnFocusOnClose OFF the module moved focus anyway, so the '
      . 'setting changes nothing.',
    );
  }

  /**
   * The focusTrap setting decides whether Tab cycles inside the overlay.
   *
   * The Tab is dispatched, not typed: a synthetic keydown moves focus only if
   * the module's handler (`preventDefault()` plus its own focus move) acts, so
   * with the trap off focus provably stays put.
   */
  public function testFocusTrapCyclesWithinTheOverlayOnlyWhenItIsOn(): void {
    $this->enableSearchEngine();

    $script = <<<'JS'
(function () {
  var panel = document.getElementById('overlay-search');
  var items = Array.prototype.slice.call(panel.querySelectorAll(
    'a[href], button, input, select, textarea, [tabindex]:not([tabindex="-1"])'
  )).filter(function (el) { return !el.disabled; });
  if (items.length < 2) { return 'TOO_FEW:' + items.length; }
  var first = items[0], last = items[items.length - 1];
  last.focus();
  if (document.activeElement !== last) { return 'LAST_NOT_FOCUSABLE'; }
  last.dispatchEvent(new KeyboardEvent('keydown', {
    key: 'Tab', bubbles: true, cancelable: true
  }));
  return document.activeElement === first ? 'WRAPPED' : 'STAYED';
})()
JS;

    // ON.
    $this->openOverlayWith([
      ['overlay_search__focus_trap', TRUE],
      ['overlay_search__auto_focus_input', TRUE],
    ]);
    $this->assertSame(
      'WRAPPED',
      $this->getSession()->evaluateScript($script),
      'With focusTrap ON, Tab from the last control did not cycle back to the '
      . 'first, so focus escapes an overlay that covers the page.',
    );

    // OFF — the control.
    $this->openOverlayWith([
      ['overlay_search__focus_trap', FALSE],
      ['overlay_search__auto_focus_input', TRUE],
    ]);
    $this->assertSame(
      'STAYED',
      $this->getSession()->evaluateScript($script),
      'With focusTrap OFF the handler still moved focus, so the setting is '
      . 'ignored and the trap is always on.',
    );
  }

  /**
   * The animationDuration setting reaches the transition that actually runs.
   *
   * The height transition is assigned inside a `requestAnimationFrame`, so no
   * Functional test can see it. The declared duration is asserted rather than
   * timing the animation, which would be flaky.
   */
  public function testTheConfiguredAnimationDurationReachesTheTransition(): void {
    $this->enableSearchEngine();

    $this->openOverlayWith([['overlay_search__animation_duration', 900]]);
    $this->assertJsCondition(
      "document.getElementById('overlay-search').style.transition.indexOf('900ms') !== -1",
      5000,
      'The stored animationDuration never reached the overlay\'s height '
      . 'transition, so the setting changes nothing a visitor can see.',
    );

    // A different value, so the assertion cannot pass on a hardcoded 900 or
    // a stale inline style.
    $this->openOverlayWith([['overlay_search__animation_duration', 120]]);
    $this->assertJsCondition(
      "document.getElementById('overlay-search').style.transition.indexOf('120ms') !== -1",
      5000,
      'A second, different duration did not reach the transition, so the first '
      . 'assertion was not measuring the setting.',
    );
  }

  /**
   * Stores settings, loads the front page and opens the overlay.
   *
   * Settings are written before login: `setOverlaySearchSettings()` calls
   * `rebuildAll()`, and logging in first leaves the session behind it so the
   * trigger never renders.
   *
   * @param list<array{0: string, 1: mixed}> $settings
   *   Theme settings to store before the page loads.
   */
  private function openOverlayWith(array $settings): void {
    $settings[] = ['overlay_search__use_default_trigger', TRUE];
    $this->setOverlaySearchSettings($settings);

    // Log in once, not per open: drupalLogin() again while authenticated
    // fails with `Form field "name" not found`.
    if ($this->loggedInUser === FALSE) {
      $this->loginAsOverlaySearchAdmin();
    }

    $this->drupalGet('<front>');

    $this->assertSession()->waitForElement('css', self::TRIGGER);
    $this->click(self::TRIGGER);

    // Wait for the overlay to be genuinely open, not merely class-flipped:
    // height is what reveals the content, and it is set across a transition.
    $this->assertJsCondition(
      "(function () { var p = document.getElementById('overlay-search');"
      . ' return p && p.classList.contains("is-toggled")'
      . ' && p.getBoundingClientRect().height > 0; })()',
      10000,
      'The overlay never reached a non-zero height, so nothing below is '
      . 'measuring an open overlay.',
    );
  }

  /**
   * Closes the overlay with Escape from inside it, and waits for it to settle.
   *
   * The key event goes to an element inside the panel: the handler is bound
   * to the overlay, not `document`.
   */
  private function closeOverlayWithEscape(): void {
    $this->getSession()->evaluateScript(
      "(function () { var p = document.getElementById('overlay-search');"
      . " var t = p.querySelector('input, button') || p;"
      . " t.dispatchEvent(new KeyboardEvent('keydown',"
      . " { key: 'Escape', bubbles: true, cancelable: true })); })()",
    );

    $this->assertJsCondition(
      "(function () { var p = document.getElementById('overlay-search');"
      . ' return p && !p.classList.contains("is-toggled")'
      . ' && p.getBoundingClientRect().height === 0; })()',
      10000,
      'The overlay did not close on Escape, so the focus assertion that '
      . 'follows would be measuring a still-open overlay.',
    );
  }

}
