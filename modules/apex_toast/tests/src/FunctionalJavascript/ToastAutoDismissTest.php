<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_toast\FunctionalJavascript;

use Drupal\Tests\apex\FunctionalJavascript\ApexThemeWebDriverTestBase;
use Drupal\user\UserInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * A toast appears, then dismisses itself on a timer.
 *
 * Something happens here because time passed and nobody did anything, which a
 * Functional test cannot observe: the toast is built by JavaScript from markup
 * the module then hides. `ToastAttachmentTest` proves the toast can be built
 * (payload, allowlist, clamp, hidden server-rendered list); this proves one
 * appears and goes away.
 *
 * Three things, each failing for a different reason:
 *  1. A toast appears and removes itself once the delay elapses.
 *  2. Hovering pauses the timer, and it resumes from the remaining time.
 *  3. `detach(..., 'unload')` clears the timers, the toasts and the container.
 *
 * `scheduleDismiss()` returns early for `error`, so an error toast must never
 * auto-dismiss. That is the control for test 1, which would otherwise pass
 * against a build that tore everything down on a timer. Core's
 * `js_message_test` route raises status, warning and error messages in a
 * single request, so both travel the identical path and diverge only inside
 * `scheduleDismiss()`; front-end forms cannot provoke a reliable error.
 *
 * Every test proves the toast was there first, since "gone" and "never
 * arrived" give the same assertion result. The delay is read back from
 * `drupalSettings.apex_toast.delay` as the browser received it, because
 * `ToastSettingsBuilder` clamps the stored value.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_toast')]
#[RunTestsInSeparateProcesses]
final class ToastAutoDismissTest extends ApexThemeWebDriverTestBase {

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex_toast', 'js_message_test'];

  /**
   * The toast element, once JavaScript has built it.
   */
  private const TOAST = '.apex-toast-container .apex-toast';

  /**
   * A status toast — the half that must self-dismiss.
   *
   * `addToast()` writes `messages--{type}` onto every toast
   * (`apex-toast.js:125`), which makes the two halves separable in one
   * request; counting toasts could not tell which one went.
   */
  private const TOAST_STATUS = '.apex-toast-container .apex-toast.messages--status';

  /**
   * An error toast — the half that must NOT self-dismiss.
   */
  private const TOAST_ERROR = '.apex-toast-container .apex-toast.messages--error';

  /**
   * The delay stored for these tests, in milliseconds.
   *
   * Short enough to keep the suite fast, long enough that assertions before
   * the dismissal do not race it, and inside the schema's 0-30000 range.
   */
  private const DELAY = 2500;

  /**
   * The account whose name provokes a status message.
   */
  private UserInterface $messageUser;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->messageUser = $this->drupalCreateUser([]);

    $settings = $this->config('apex_theme.settings');
    $settings->set('toast__enabled_on', TRUE);
    $settings->set('toast__delay_value', self::DELAY);
    // Pinned: the animation decides whether removal waits for `animationend`.
    $settings->set('toast__animation_value', 'slide');
    $settings->save();
    $this->resetAll();
  }

  /**
   * A status toast dismisses itself; an error toast does not.
   *
   * The error half is the control, so this is one test rather than two: both
   * messages diverge only inside `scheduleDismiss()`. The status toast alone
   * would pass against a build that tears everything down on a timer.
   */
  public function testAStatusToastSelfDismissesAndAnErrorToastStays(): void {
    $this->provokeStatusAndErrorMessages();

    $status = $this->assertSession()->waitForElement('css', self::TOAST_STATUS);
    $this->assertNotNull(
      $status,
      'A status message must become a toast. Nothing below can distinguish '
      . '"dismissed" from "never built" without this.',
    );
    $error = $this->assertSession()->waitForElement('css', self::TOAST_ERROR);
    $this->assertNotNull(
      $error,
      'An error message must become a toast too. If it never arrived, the '
      . '"it stays" assertion below would pass for the wrong reason — an '
      . 'absent toast and a persistent one are indistinguishable once the '
      . 'timer has elapsed.',
    );

    // Whether the server-rendered list is hidden is a separate concern and is
    // not asserted here. It is hidden by `apex_toast_enabled` (set in
    // `ApexToastHooks`) adding `visually-hidden` in
    // `status-messages.html.twig:24-26`, which core's `.visually-hidden`
    // clips to 1x1px (`core/themes/stable9/css/system/components/
    // hidden.module.css:26-33`); nothing renders twice.
    $delay = $this->deliveredDelay();
    $this->assertSame(
      self::DELAY,
      $delay,
      'The delay the browser received is the one that was stored. If the '
      . 'builder clamped it, every wait below would be measuring the wrong '
      . 'number.',
    );

    // Still there just before the timer is due, so the disappearance below is
    // a dismissal rather than an absence.
    $this->getSession()->wait((int) ($delay * 0.4));
    $this->assertSession()->elementExists('css', self::TOAST_STATUS);

    $this->assertJsCondition(
      'document.querySelectorAll("' . self::TOAST_STATUS . '").length === 0',
      $delay * 3,
      'Once the delay elapses the status toast removes itself. A toast that '
      . 'stays is the defect this whole archetype exists to catch — it looks '
      . 'correct in every screenshot and never goes away.',
    );

    // Control: the error toast must still be here once the status toast has
    // gone, separated by the timer rather than by two page loads.
    $this->assertSession()->elementExists('css', self::TOAST_ERROR);

    // And still there well past the delay: dismissed late differs from never
    // dismissed, and one check at the boundary cannot tell them apart.
    $this->getSession()->wait($delay);
    $this->assertSession()->elementExists('css', self::TOAST_ERROR);
  }

  /**
   * Hovering pauses the countdown; leaving resumes it from what was left.
   *
   * `pauseDismiss()` clears the timeout and subtracts the elapsed time from
   * `remaining`; `resumeDismiss()` starts a fresh timeout for what is left.
   * Both halves are asserted, since a pause that never resumes strands the
   * toast.
   */
  public function testHoveringPausesTheCountdownAndLeavingResumesIt(): void {
    $this->provokeStatusMessage();
    $toast = $this->assertSession()->waitForElement('css', self::TOAST);
    $this->assertNotNull($toast);

    $delay = $this->deliveredDelay();

    // Hover early, then wait past the point an unpaused toast would be gone.
    $this->getSession()->wait((int) ($delay * 0.25));
    $toast->mouseOver();
    $this->getSession()->wait((int) ($delay * 1.5));

    $this->assertSame(
      1,
      $this->toastCount(),
      'While the pointer is over it the toast must still be there. It is '
      . 'past the full delay by now, so a missing toast means the hover never '
      . 'paused anything and a reader loses the message mid-sentence.',
    );

    // Move the pointer away and let the remaining time (about 75% of the
    // delay) run out; a generous window is allowed since the invariant is that
    // it resumes, not that it resumes to the millisecond.
    $this->getSession()->executeScript(
      'document.querySelector("' . self::TOAST . '")'
      . '.dispatchEvent(new MouseEvent("mouseleave", {bubbles: false}));',
    );

    $this->assertJsCondition(
      'document.querySelectorAll("' . self::TOAST . '").length === 0',
      $delay * 4,
      'Once the pointer leaves, the countdown resumes and the toast goes. A '
      . 'toast that never comes back from a pause is stuck forever, which is '
      . 'why this half is asserted at all.',
    );
  }

  /**
   * Detach("unload") takes the toasts, the container and the timers with it.
   *
   * The container is appended to `<body>` and the timers live in a
   * module-scoped `Map`; neither is reachable from the DOM the behavior was
   * attached to, so a `detach()` can forget them invisibly.
   */
  public function testDetachOnUnloadRemovesTheContainerAndItsToasts(): void {
    $this->provokeStatusMessage();
    $this->assertNotNull(
      $this->assertSession()->waitForElement('css', self::TOAST),
      'A toast exists before detaching, or this test proves nothing.',
    );
    $this->assertSession()->elementExists('css', '.apex-toast-container');

    $this->getSession()->executeScript(
      "Drupal.detachBehaviors(document.body, drupalSettings, 'unload');",
    );

    $this->assertJsCondition(
      'document.querySelectorAll(".apex-toast-container").length === 0',
      5000,
      'The container is created by this behavior on `document.body` and is '
      . 'therefore its to remove. One left behind per attach is a leak nothing '
      . 'else in the suite would surface.',
    );
    $this->assertSame(0, $this->toastCount());

    // A timer that outlived detach would fire around now and try to touch a
    // toast that is gone. Nothing should have been recreated.
    $this->getSession()->wait($this->deliveredDelay() + 500);
    $this->assertSame(
      0,
      (int) $this->getSession()->evaluateScript(
        'document.querySelectorAll(".apex-toast-container").length',
      ),
      'No timer survived the detach to rebuild anything.',
    );
  }

  /**
   * How many toasts are on screen right now.
   *
   * A count rather than `elementExists()`, whose failure cannot carry a
   * message.
   *
   * @return int
   *   The number of `.apex-toast` elements inside the container.
   */
  private function toastCount(): int {
    return (int) $this->getSession()->evaluateScript(
      'document.querySelectorAll("' . self::TOAST . '").length',
    );
  }

  /**
   * The auto-dismiss delay as the BROWSER received it, in milliseconds.
   *
   * Read from `drupalSettings`, not the stored config, because
   * `ToastSettingsBuilder` clamps the stored value and the JavaScript acts on
   * the clamped one.
   *
   * @return int
   *   The delay in milliseconds.
   */
  private function deliveredDelay(): int {
    $delay = $this->getSession()->evaluateScript(
      'drupalSettings.apex_toast ? drupalSettings.apex_toast.delay : null',
    );

    $this->assertIsNumeric($delay, sprintf(
      'drupalSettings.apex_toast.delay is %s. Without it the module is not '
      . 'configured on this page at all, and every wait in this class would '
      . 'be timed against a guess.',
      var_export($delay, TRUE),
    ));

    return (int) $delay;
  }

  /**
   * Loads a front-end page carrying a status message.
   *
   * The password-reset form is the same route `ToastAttachmentTest` uses: it
   * produces a real status message on a front-end page, through the ordinary
   * messenger, rather than one this test planted.
   */
  private function provokeStatusMessage(): void {
    $this->drupalGet('user/password');
    $this->submitForm(
      ['name' => $this->messageUser->getAccountName()],
      'Submit',
    );
    $this->assertSession()->elementExists('css', '[data-drupal-messages]');
  }

  /**
   * Loads a front-end page carrying a status and an error message at once.
   *
   * One request, both types, so the messages diverge only inside
   * `scheduleDismiss()`. The route is core's own: `js_message_test`
   * (`core/modules/system/tests/modules/js_message_test/`) calls
   * `addStatus()`, `addWarning()` and `addError()` in a single request on a
   * route with `_access: 'TRUE'` (`js_message_test.routing.yml`).
   */
  private function provokeStatusAndErrorMessages(): void {
    $this->drupalGet('js_message_test_link_with_system_messages');
    $this->assertSession()->elementExists('css', '[data-drupal-messages]');
  }

}
