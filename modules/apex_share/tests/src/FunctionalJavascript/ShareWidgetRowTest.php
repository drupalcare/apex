<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_share\FunctionalJavascript;

use Drupal\Tests\apex\FunctionalJavascript\ApexThemeWebDriverTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Archetype 5 — a row of click-to-act widgets.
 *
 * THE ARCHETYPE, and what actually distinguishes it. `STAGE-2-CHECKLIST.md`
 * § S2-E samples FunctionalJavascript by *mechanism*, and the mechanism here is
 * not "a button does something" — it is **several independent widgets sharing a
 * container, each carrying its own transient state**. One handler is bound per
 * widget, and each keeps a class for two seconds and then drops it.
 *
 * So the invariant worth pinning is **independence**: acting on one widget must
 * not touch its neighbors. A row where state leaks between widgets still
 * *works* — the click still copies — and looks entirely normal, which is why no
 * other tier catches it. apex_share passes the clicked button from the event
 * to the shared routine (`Drupal.apex.clipboard.copy()`, js/apex-clipboard.js),
 * which marks that button alone, so a refactor to a shared or container-level
 * lookup would break exactly this and nothing else.
 *
 * WHAT IS ALREADY COVERED, so this does not duplicate it. `ShareBarRenderTest`
 * (Functional) pins the server half thoroughly — which platforms render, their
 * hrefs, the new-window setting, the escaping. **All of it proves the row is
 * DELIVERED. None of it proves a click does anything, or that the feedback ever
 * goes away.**
 *
 * WHY THE CLIPBOARD ITSELF IS STUBBED. `navigator.clipboard.writeText()`
 * needs a permission a headless browser does not grant, and the shared routine
 * shows the copied state only when the copy succeeded (a failed copy is
 * announced, never dressed as done). So the browser's two write paths, the
 * Clipboard API and the execCommand('copy') fallback, are replaced with ones
 * that succeed before the click: what is asserted is the part the visitor sees
 * and the part this module owns, not the harness's permission model.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_share')]
#[RunTestsInSeparateProcesses]
final class ShareWidgetRowTest extends ApexThemeWebDriverTestBase {

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex_share', 'node', 'block'];

  /**
   * The copy widget — the one in the row that acts rather than navigates.
   */
  private const COPY = '[data-apex-share-copy]';

  /**
   * Every widget in the row, whatever it does.
   */
  private const ROW_ITEMS = '.apex-share__item';

  /**
   * The class the shared copy routine adds and then removes.
   *
   * DONE_CLASS in js/apex-clipboard.js.
   */
  private const FEEDBACK = 'apex-copy--done';

  /**
   * How long that class is meant to last: DONE_MS in js/apex-clipboard.js.
   */
  private const FEEDBACK_MS = 2000;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->drupalCreateContentType(['type' => 'article', 'name' => 'Article']);
    $this->drupalCreateNode([
      'type' => 'article',
      'title' => 'Share widget row',
      'promote' => 1,
    ]);
    $this->drupalPlaceBlock('apex_share_bar', ['region' => 'content_below']);

    // A row, not a single widget: the copy button plus neighbors. Pinned
    // rather than inherited, because the independence assertion below is
    // vacuous if the row ever renders with one item in it.
    $settings = $this->config('apex_theme.settings');
    $settings->set('share__copy_link_on', TRUE);
    $settings->set('share__platforms_list', [
      'facebook' => 'facebook',
      'twitter' => 'twitter',
      'email' => 'email',
    ]);
    $settings->save();
    $this->resetAll();
  }

  /**
   * Clicking one widget feeds back on THAT widget and leaves the rest alone.
   *
   * Three claims in one test because they are one mechanism seen from three
   * sides, and each fails differently:
   *
   *  - the feedback appears at all — without it the click did nothing;
   *  - it appears on **only** the clicked widget — the independence invariant,
   *    and the one that a shared-state refactor breaks silently;
   *  - it goes away again — a feedback class that sticks leaves every widget
   *    the visitor has ever used looking permanently "just activated".
   */
  public function testClickingOneWidgetFeedsBackOnItAloneAndThenReverts(): void {
    $this->drupalGet('<front>');
    $copy = $this->assertSession()->waitForElement(
      'css',
      self::COPY . '[data-once~="apex-share-copy"]',
    );
    $this->assertNotNull(
      $copy,
      'The copy widget must exist and be claimed by the behavior. Nothing '
      . 'below can tell "no feedback" from "no handler" without this.',
    );
    $this->stubClipboardWrite();

    // The row must actually be a row.
    $this->assertGreaterThan(
      1,
      $this->rowSize(),
      'The fixture renders several widgets. With one, "the neighbors were '
      . 'untouched" is true of an empty set and proves nothing.',
    );

    $this->assertSame(
      0,
      $this->feedbackCount(),
      'Nothing carries the feedback class before the click — the baseline '
      . 'that makes the count below a change rather than a coincidence.',
    );

    $copy->click();

    $this->assertJsCondition(
      'document.querySelectorAll("' . self::COPY . '.' . self::FEEDBACK
      . '").length === 1',
      5000,
      'The clicked widget shows its feedback. Absent, the click reached no '
      . 'handler.',
    );

    // THE INDEPENDENCE INVARIANT.
    $this->assertSame(
      1,
      $this->feedbackCount(),
      'Exactly ONE widget in the row carries the feedback class. More than '
      . 'one means the state is shared rather than per-widget — a row that '
      . 'still copies correctly, still looks normal, and lights up every '
      . 'sibling when any one of them is used.',
    );

    // …and it is the one that was clicked, not merely some single widget.
    $this->assertTrue(
      (bool) $this->getSession()->evaluateScript(
        'document.querySelector("' . self::COPY . '")'
        . '.classList.contains("' . self::FEEDBACK . '")',
      ),
      'The feedback is on the widget that was clicked.',
    );

    // Transient by design: the class is dropped after the timer.
    $this->assertJsCondition(
      'document.querySelectorAll(".' . self::FEEDBACK . '").length === 0',
      self::FEEDBACK_MS * 3,
      'The feedback class is removed once the timer elapses. One that sticks '
      . 'leaves the widget permanently dressed as "just used", and no other '
      . 'tier can see the difference.',
    );
  }

  /**
   * After detach("unload") the widget stops responding.
   *
   * The click is proved to work first, for the same reason as everywhere else
   * in this suite: "nothing happened" is equally consistent with a click that
   * never landed, and that is the shape of a test which passes for the wrong
   * reason.
   */
  public function testDetachOnUnloadUnbindsTheRow(): void {
    $this->drupalGet('<front>');
    $copy = $this->assertSession()->waitForElement(
      'css',
      self::COPY . '[data-once~="apex-share-copy"]',
    );
    $this->assertNotNull($copy);
    $this->stubClipboardWrite();

    $copy->click();
    $this->assertJsCondition(
      'document.querySelectorAll(".' . self::FEEDBACK . '").length === 1',
      5000,
      'The control: the widget responds before anything is detached.',
    );

    // Let the feedback clear so the post-detach count starts from zero.
    $this->assertJsCondition(
      'document.querySelectorAll(".' . self::FEEDBACK . '").length === 0',
      self::FEEDBACK_MS * 3,
    );

    $this->getSession()->executeScript(
      "Drupal.detachBehaviors(document.body, drupalSettings, 'unload');",
    );

    $this->getSession()->executeScript(
      'document.querySelector("' . self::COPY . '").click();',
    );
    $this->getSession()->wait(600);

    $this->assertSame(
      0,
      $this->feedbackCount(),
      'A detached row must not respond. Feedback here means the click '
      . 'listeners outlived the behavior — one more set per attach for the '
      . 'lifetime of the document.',
    );
  }

  /**
   * Makes the browser's clipboard writes succeed.
   *
   * Headless Chrome refuses navigator.clipboard.writeText() without a
   * permission, and the shared routine (js/apex-clipboard.js write()) shows
   * the copied state only on success. Both of its write paths are browser
   * APIs, not this module, so both are replaced; the routine itself runs
   * unchanged.
   */
  private function stubClipboardWrite(): void {
    $this->getSession()->executeScript(
      "Object.defineProperty(navigator, 'clipboard', {configurable: true, value: {writeText: () => Promise.resolve()}});"
      . " document.execCommand = () => true;",
    );
  }

  /**
   * How many widgets the row currently holds.
   *
   * @return int
   *   The count.
   */
  private function rowSize(): int {
    return (int) $this->getSession()->evaluateScript(
      'document.querySelectorAll("' . self::ROW_ITEMS . '").length',
    );
  }

  /**
   * How many elements carry the transient feedback class, anywhere.
   *
   * Deliberately NOT scoped to the copy widget: the point of the independence
   * assertion is to notice the class turning up somewhere it should not.
   *
   * @return int
   *   The count.
   */
  private function feedbackCount(): int {
    return (int) $this->getSession()->evaluateScript(
      'document.querySelectorAll(".' . self::FEEDBACK . '").length',
    );
  }

}
