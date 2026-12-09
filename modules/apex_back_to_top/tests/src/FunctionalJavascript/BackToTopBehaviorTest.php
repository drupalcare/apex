<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_back_to_top\FunctionalJavascript;

use Drupal\Tests\apex\FunctionalJavascript\ApexThemeWebDriverTestBase;
use Drupal\Tests\apex_back_to_top\Traits\ApexBackToTopFixtureTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Pins the two invariants of this module that only a real browser can show.
 *
 * WHAT THESE ARE, AND WHY THEY WERE UNPINNED UNTIL NOW. The Stage 2 walk of
 * 2026-08-21 listed rows 14 and 15 as `UNPINNED — DEFER [Stage 2 · FJS]`: the
 * visibility toggle and the progress ring live entirely in
 * `components/button/button.js`, behind an `IntersectionObserver` and a
 * scroll-driven `requestAnimationFrame`. Neither exists until a browser
 * lays the page out and scrolls it, so no Unit, Kernel or Functional test in
 * this module could reach them — and the module carried no
 * FunctionalJavascript file at all. The defect class this covers is the one
 * this codebase keeps hitting: **a control you can set and watch do nothing.**
 *
 * THE PAGE IS MADE TALL DELIBERATELY, and it is not a shortcut. Both
 * behaviors are functions of scroll position, and `updateProgress()` divides
 * by `document.documentElement.scrollHeight - window.innerHeight`, which is
 * zero on a page that does not scroll — the ring would sit at its maximum and
 * the test would pass while measuring nothing. The spacer creates the only
 * condition under which either invariant is observable.
 *
 * BOTH TESTS CARRY THEIR OWN CONTROL, because both assert a change: each
 * records the state before scrolling and fails if it did not move. An
 * assertion that only checked the after-state would pass on a button stuck
 * visible and on a ring stuck full.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_back_to_top')]
#[RunTestsInSeparateProcesses]
final class BackToTopBehaviorTest extends ApexThemeWebDriverTestBase {

  use ApexBackToTopFixtureTrait;

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex_back_to_top'];

  /**
   * How far down the page the tests scroll, in pixels.
   *
   * Comfortably past any sentinel height the module can be configured with,
   * so the observer has unambiguously left the sentinel behind.
   */
  private const SCROLL_TO = 2500;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    // Pinned rather than inherited: `hide_below_width` switches the whole
    // behavior off below a viewport width, and a default that later moves
    // above the test window would disable the JS and leave both tests
    // asserting on a feature that deliberately did nothing.
    $this->setBackToTopSettings([
      ['back_to_top__hide_below_width_value', 0],
      ['back_to_top__progress_on', TRUE],
      // The keyboard test waits for an ANIMATED scroll to land, so the
      // duration is pinned to the floor of its own range rather than left on
      // a default that may move: at the range's 1000ms ceiling a generous
      // wait and a broken handler look the same. The two tests above scroll
      // with window.scrollTo and never touch this path.
      ['back_to_top__scroll_duration_value', 100],
    ]);
  }

  /**
   * The button appears once the sentinel scrolls away, and detach stops that.
   *
   * Row 14. Visibility is not a scroll-offset comparison anywhere in the JS —
   * it is whatever the IntersectionObserver says about the sentinel, so the
   * only honest way to assert it is to scroll a real viewport past a real
   * element.
   *
   * The detach half is the part with teeth. `detach(..., 'unload')` is
   * expected to disconnect the observer, and a leaked observer is invisible in
   * every other tier: the page still works, it just also keeps a live observer
   * per attach for the lifetime of the document. Scrolling back to the top
   * after detaching asks the only question that distinguishes them — if the
   * observer were still connected it would toggle the class back.
   */
  public function testVisibilityTogglesAtTheSentinelAndDetachStopsIt(): void {
    $this->drupalGet('<front>');
    $session = $this->getSession();

    // The behavior attached: `once()` stamps the wrapper it claimed.
    $this->assertSession()->waitForElement(
      'css',
      '.apex-back-to-top-sentinel-wrapper[data-once~="apex-back-to-top"]',
    );

    $this->makeThePageScrollable();

    // BEFORE: at the top the sentinel is on screen, so the button is hidden.
    $this->assertJsCondition($this->notVisibleExpression());
    $this->assertSame(
      'true',
      $this->buttonAriaHidden(),
      'At the top of the page the button is hidden from assistive tech.',
    );

    // AFTER: scrolled past the sentinel, the observer reveals the button.
    $session->executeScript('window.scrollTo(0, ' . self::SCROLL_TO . ');');
    $this->assertJsCondition($this->visibleExpression());
    $this->assertSame(
      'false',
      $this->buttonAriaHidden(),
      'Once the sentinel is off screen the button is exposed.',
    );

    // Detach as core does on unload, then return to the top. The class must
    // NOT change back, because the observer is gone.
    $session->executeScript(
      "Drupal.detachBehaviors(document.body, drupalSettings, 'unload');",
    );
    $session->executeScript('window.scrollTo(0, 0);');

    // Give the observer that SHOULD be gone every chance to fire: without the
    // wait this passes on timing rather than on teardown.
    $this->assertJsCondition('window.scrollY === 0');
    $session->wait(500);

    $this->assertJsCondition(
      $this->visibleExpression(),
      1000,
      'After detach("unload") the observer must be disconnected, so returning '
      . 'to the top leaves the button exactly as it was. A class that flipped '
      . 'back means the observer outlived the behavior.',
    );
  }

  /**
   * The progress ring is drawn and fills as the page scrolls.
   *
   * Row 15. The assertion is on the `--_scroll` value the JS writes, not on
   * the markup, so it fails if the ring renders but nothing ever drives it.
   */
  public function testTheProgressRingTracksScroll(): void {
    $this->drupalGet('<front>');
    $session = $this->getSession();

    $this->assertSession()->waitForElement(
      'css',
      '.apex-back-to-top-sentinel-wrapper[data-once~="apex-back-to-top"]',
    );
    $this->assertSession()->elementExists(
      'css',
      '.apex-back-to-top__progress',
    );

    $this->makeThePageScrollable();

    $atTop = $this->ringProgress();
    $this->assertSame(0.0, $atTop, 'The ring is empty before any scrolling.');

    $session->executeScript('window.scrollTo(0, ' . self::SCROLL_TO . ');');

    // The handler is rAF-driven, so the value is not updated within the same
    // frame as the scroll -- poll for the change rather than reading once.
    $this->assertJsCondition(
      'parseFloat(document.querySelector(".apex-back-to-top__progress")'
      . '.style.getPropertyValue("--_scroll")) > 0',
      5000,
      'Scrolling down must fill the ring.',
    );

    $this->assertLessThanOrEqual(
      100.0,
      $this->ringProgress(),
      'The ring is never driven past full.',
    );
  }

  /**
   * Enter and Space reach the button, and detach removes that listener too.
   *
   * THE BRIEF THIS CLOSES. The Stage 2 record deferred an archetype-2 FJS
   * exemplar and named five things it must assert. Three are covered by the
   * two tests above: visibility, detach, and sampling after the frame. This
   * closes the fourth. `button.js:138` returns early unless the key is
   * `Enter` or `' '`, then calls `preventDefault()` and scrolls; `:165`
   * removes that listener on detach. **Nothing in the module reached either
   * branch before now** — the click path was covered, the key path was not.
   *
   * THE FIFTH — "the console is clean across the interaction" — NEEDS NO
   * ASSERTION OF ITS OWN, and saying why is worth more than adding a
   * decorative one. Core already fails a WebDriver test on console output:
   * `WebDriverTestBase.php:34` sets `$failOnJavascriptConsoleErrors = TRUE`
   * and `:123` acts on it in `tearDown()`. Nothing in `modules/apex` or
   * `modules/apex_builder` sets it FALSE. So the console is already graded on
   * every test in this class; the one assertion below pins only that THIS
   * class never becomes the exception, because a class that quietly opted out
   * would report green on an actively erroring page — exactly the failure the
   * console rule exists to catch.
   *
   * THE CONTROL IS AN UNRELATED KEY, and it is what gives the rest meaning.
   * If the early return were dropped, every keystroke would scroll the page
   * and a test that only pressed Enter would still pass. Pressing `a` first
   * proves the handler discriminates rather than firing on anything.
   */
  public function testKeyboardActivatesTheButtonAndDetachRemovesIt(): void {
    $this->assertTrue(
      $this->failOnJavascriptConsoleErrors,
      'This class must not opt out of core\'s console-error gate. See the '
      . 'docblock: that gate IS this test class\'s console check, so '
      . 'disabling it would silently weaken every test here.',
    );

    $this->drupalGet('<front>');
    $session = $this->getSession();

    $this->assertSession()->waitForElement(
      'css',
      '.apex-back-to-top-sentinel-wrapper[data-once~="apex-back-to-top"]',
    );
    $this->makeThePageScrollable();

    // Reveal the button before touching it: at the top it is aria-hidden.
    $session->executeScript('window.scrollTo(0, ' . self::SCROLL_TO . ');');
    $this->assertJsCondition($this->visibleExpression());
    $this->focusTheButton();

    // CONTROL: an unrelated key must leave the page exactly where it is.
    $this->pressKey('a');
    $session->wait(600);
    $this->assertGreaterThan(
      0,
      $this->scrollY(),
      'An unrelated key scrolled the page, so the handler fires on any '
      . 'keystroke. Enter and Space passing would then prove nothing about '
      . 'the guard in button.js.',
    );

    $this->pressKey('Enter');
    $this->assertJsCondition(
      'window.scrollY === 0',
      5000,
      'Enter did not scroll the page to the top, so the button is reachable '
      . 'by mouse but not by keyboard.',
    );

    // Space is the OTHER half of the same guard, so it is pressed rather
    // than assumed to follow from Enter.
    $this->scrollDownAgain();
    $this->focusTheButton();
    $this->pressKey(' ');
    $this->assertJsCondition(
      'window.scrollY === 0',
      5000,
      'Space did not scroll the page to the top. It is a separate branch '
      . 'from Enter and fails separately.',
    );

    // Detach as core does on unload; the keydown listener goes with it.
    $this->scrollDownAgain();
    $this->focusTheButton();
    $session->executeScript(
      "Drupal.detachBehaviors(document.body, drupalSettings, 'unload');",
    );
    $this->pressKey('Enter');
    $session->wait(600);

    $this->assertGreaterThan(
      0,
      $this->scrollY(),
      'After detach("unload") Enter still scrolled, so the keydown listener '
      . 'outlived the behavior. button.js removes it at :165, and a listener '
      . 'that survives unload accumulates on every AJAX page update.',
    );
  }

  /**
   * Returns to the bottom of the page after a keyboard-driven scroll to top.
   *
   * THE SETTLE IS THE WHOLE POINT, and it cost two probe runs to find.
   * `scrollToTop()` animates with `requestAnimationFrame`, so reaching
   * `scrollY === 0` does NOT mean the loop has stopped — the last frames are
   * still scheduled and still calling `window.scrollTo`. Scrolling down in
   * that window works for a moment and is then dragged back to zero by the
   * module's own easing, which hides the button again. The symptom is a
   * "button never revealed" failure several assertions later, with nothing
   * wrong in the module: **a test racing the animation it just triggered.**
   *
   * The wait is longer than the pinned 100ms duration, so no frame of the
   * previous animation can survive it.
   */
  private function scrollDownAgain(): void {
    $this->getSession()->wait(400);
    $this->getSession()->executeScript(
      'window.scrollTo(0, ' . self::SCROLL_TO . ');',
    );
    $this->assertJsCondition(
      'window.scrollY > ' . (self::SCROLL_TO - 500),
      5000,
      'The page did not stay scrolled down. If it slid back to the top, a '
      . 'previous smooth-scroll was still running when this one started.',
    );
  }

  /**
   * Waits for the button to be revealed, then focuses it and proves it took.
   *
   * The button is a real `<button type="button">`, so `focus()` reaches it.
   * Asserting the result rather than trusting it means a markup change to a
   * `<div>` with no `tabindex` fails HERE, naming the reason, instead of
   * three assertions later looking like a key-handling bug.
   *
   * THE WAIT IS NOT DECORATION, and it was found by a mutation probe rather
   * than by reading. A hidden button cannot take focus, and this method is
   * called after a scroll that RE-ENTERS the sentinel: the observer strips
   * `is-visible` asynchronously, so focusing straight after `scrollTo` races
   * the callback. It happened to win on the first green run and lost under a
   * probe — which is the definition of a flaky test, and it would have been
   * committed as a passing one.
   */
  private function focusTheButton(): void {
    $this->assertJsCondition(
      $this->visibleExpression(),
      5000,
      'The button was never revealed, so there is nothing to focus. Waiting '
      . 'here rather than assuming keeps the observer off the critical path.',
    );
    $this->getSession()->executeScript(
      'document.querySelector("#apex-back-to-top").focus();',
    );
    $this->assertJsCondition(
      'document.activeElement === '
      . 'document.querySelector("#apex-back-to-top")',
      2000,
      'The button did not take focus, so a keyboard user cannot reach it at '
      . 'all and the key assertions would be dispatching at the wrong node.',
    );
  }

  /**
   * Sends a keydown for one named key to whatever currently has focus.
   *
   * Borrowed from `MenuKeyboardTraversalTest`, and the reason comes with it
   * (CLAUDE.md rule 32): `cancelable: true` because the handler calls
   * `preventDefault()` and an event that cannot be canceled would let that
   * silently fail; `bubbles: true` so the event behaves like a real one.
   *
   * @param string $key
   *   A `KeyboardEvent.key` value, e.g. `Enter` or a single space.
   */
  private function pressKey(string $key): void {
    $this->getSession()->executeScript(
      'document.activeElement.dispatchEvent(new KeyboardEvent("keydown", {'
      . 'key: ' . json_encode($key) . ', bubbles: true, cancelable: true}));',
    );
  }

  /**
   * The window's current vertical scroll offset.
   *
   * @return float
   *   The offset in pixels.
   */
  private function scrollY(): float {
    return (float) $this->getSession()->evaluateScript('window.scrollY');
  }

  /**
   * Appends a tall spacer so the document can actually scroll.
   *
   * Every assertion in this class is a function of scroll position, and the
   * rendered front page is shorter than the viewport, so without this the
   * page cannot scroll, the observer never fires and `updateProgress()`
   * divides by a zero document height.
   */
  private function makeThePageScrollable(): void {
    $this->getSession()->executeScript(<<<'JS'
      var spacer = document.createElement('div');
      spacer.id = 'apex-test-spacer';
      spacer.style.height = '4000px';
      document.body.appendChild(spacer);
    JS);

    $this->assertJsCondition(
      'document.documentElement.scrollHeight - window.innerHeight > 1000',
      5000,
      'The spacer must make the document taller than the viewport, or '
      . 'neither the observer nor the progress maths can do anything.',
    );
  }

  /**
   * The JS expression asserting the button carries its visible state.
   *
   * @return string
   *   A JavaScript boolean expression.
   */
  private function visibleExpression(): string {
    return 'document.querySelector("#apex-back-to-top")'
      . '.classList.contains("is-visible")';
  }

  /**
   * The JS expression asserting the button does not carry its visible state.
   *
   * @return string
   *   A JavaScript boolean expression.
   */
  private function notVisibleExpression(): string {
    return '!' . $this->visibleExpression();
  }

  /**
   * The button's current aria-hidden value.
   *
   * @return string
   *   The attribute value.
   */
  private function buttonAriaHidden(): string {
    return (string) $this->getSession()->evaluateScript(
      'document.querySelector("#apex-back-to-top").getAttribute("aria-hidden")',
    );
  }

  /**
   * How much of the progress ring is filled.
   *
   * @return float
   *   The percentage, or -1 when the JS never set it.
   */
  private function ringProgress(): float {
    return (float) $this->getSession()->evaluateScript(
      'parseFloat(document.querySelector(".apex-back-to-top__progress")'
      . '.style.getPropertyValue("--_scroll") || "-1")',
    );
  }

}
