<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_toast\FunctionalJavascript;

use Drupal\Tests\apex\FunctionalJavascript\ApexThemeWebDriverTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The screen-reader announcement never turns an escaped message into markup.
 *
 * `addToast()` reads the message with `textContent`, which DECODES what the
 * server escaped, and hands it to `Drupal.announce()`, which writes it with
 * `innerHTML` (core/misc/announce.js). Without escaping in between, a message
 * carrying user input - here a node title in "Basic page %title has been
 * created." - becomes a live element in `#drupal-live-announce`, and its
 * `onerror` runs.
 *
 * The control is the announcement text itself: it must contain the payload
 * as literal text, which proves the announcement happened and carried the
 * message, so "no img" cannot pass because nothing was announced.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_toast')]
#[RunTestsInSeparateProcesses]
final class ToastAnnounceEscapesTest extends ApexThemeWebDriverTestBase {

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex_toast', 'node'];

  /**
   * The hostile node title. Its onerror sets a window flag.
   */
  private const PAYLOAD = '<img src=x onerror=window.apexToastXss=1>';

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $settings = $this->config('apex_theme.settings');
    $settings->set('toast__enabled_on', TRUE);
    $settings->save();
    $this->resetAll();

    $this->drupalCreateContentType(['type' => 'page', 'name' => 'Basic page']);
    $this->drupalLogin($this->drupalCreateUser(['create page content']));
  }

  /**
   * An escaped message is announced as text, never as an element.
   */
  public function testAnnouncementDoesNotReviveEscapedMarkup(): void {
    // Core's own status message, with the title escaped by the server:
    // "Basic page %title has been created." (NodeForm::save()).
    $this->drupalGet('node/add/page');
    $this->submitForm(['title[0][value]' => self::PAYLOAD], 'Save');

    $this->assertNotNull(
      $this->assertSession()->waitForElement('css', '.apex-toast-container .apex-toast'),
      'The status message must become a toast, or nothing was announced.',
    );

    // Drupal.announce() debounces its write; wait for the region to fill.
    $this->assertJsCondition(
      'document.querySelector("#drupal-live-announce") !== null'
      . ' && document.querySelector("#drupal-live-announce").innerHTML !== ""',
      10000,
      'The toast must announce its message.',
    );
    // Give a revived <img src=x> time to fail to load and fire onerror.
    $this->getSession()->wait(1500);

    $this->assertSame(
      0,
      (int) $this->getSession()->evaluateScript(
        'document.querySelectorAll("#drupal-live-announce img").length',
      ),
      'The announcement contains an <img> element: text the server escaped '
      . 'was written back as markup.',
    );
    $this->assertNull(
      $this->getSession()->evaluateScript('window.apexToastXss ?? null'),
      'The payload onerror ran.',
    );

    // Control: the payload is in the announcement, as text.
    $this->assertStringContainsString(
      self::PAYLOAD,
      (string) $this->getSession()->evaluateScript(
        'document.querySelector("#drupal-live-announce").textContent',
      ),
      'The announcement must carry the message, payload included, as text.',
    );
  }

}
