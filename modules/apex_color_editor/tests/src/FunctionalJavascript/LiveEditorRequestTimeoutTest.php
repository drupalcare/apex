<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_color_editor\FunctionalJavascript;

use Drupal\Tests\apex\FunctionalJavascript\ApexThemeWebDriverTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * A request the server never answers gives the Save and Wipe buttons back.
 *
 * Each request chain's signal used to be the detach controller's alone, so a
 * hung CSRF token or POST never settled: `.finally()` never ran and the
 * button stayed disabled with a spinner until the page was reloaded. The
 * chain now also aborts after FETCH_TIMEOUT_MS (live-editor.js), and the
 * toast says the outcome is unknown, because the POST may have been stored.
 *
 * After the page has loaded, window.fetch is replaced with a stub that never
 * resolves but rejects when its signal aborts (as the real fetch does), and
 * AbortSignal.timeout() is shortened to 200 ms so the test does not wait
 * 15 s. assertWaitOnAjaxRequest() is never called after the stub: core's
 * request counter (js_testing_ajax_request_test.js) wraps the original
 * fetch, which the stub bypasses, and it would wait on a request that is
 * never counted.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_color_editor')]
#[RunTestsInSeparateProcesses]
final class LiveEditorRequestTimeoutTest extends ApexThemeWebDriverTestBase {

  /**
   * The start of the timeout toast, shared by Save and Wipe.
   */
  private const TIMEOUT_TEXT = 'The server did not answer in time.';

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex_color_editor'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->config('apex_theme.settings')
      ->set('color_editor__on', TRUE)
      ->save();
    $this->rebuildAll();

    $this->drupalLogin($this->drupalCreateUser(['administer themes']));
  }

  /**
   * A hung save re-enables the Save button and shows the timeout toast.
   */
  public function testHungSaveGivesTheButtonBack(): void {
    $this->openPanelWithHungFetch();

    $this->getSession()->executeScript(<<<'JS'
      var hex = document.querySelector('.apex-color-field__hex');
      hex.value = '#123456';
      hex.dispatchEvent(new Event('input', { bubbles: true }));
      document.querySelector('.apex-color-panel__btn--save').click();
    JS);

    $this->assertButtonComesBack('.apex-color-panel__btn--save', 'saved');
  }

  /**
   * A hung wipe re-enables the Wipe button and shows the timeout toast.
   */
  public function testHungWipeGivesTheButtonBack(): void {
    $this->openPanelWithHungFetch();

    $this->getSession()->executeScript(<<<'JS'
      window.confirm = function () { return true; };
      document.querySelector('.apex-color-panel__btn--wipe').click();
    JS);

    $this->assertButtonComesBack('.apex-color-panel__btn--wipe', 'wiped');
  }

  /**
   * Opens the panel, lets its state load finish, then hangs every fetch.
   */
  private function openPanelWithHungFetch(): void {
    $this->drupalGet('<front>');
    $this->assertSession()->waitForElement(
      'css',
      'body[data-once~="apex-color-live-editor"]',
    );
    $this->getSession()->executeScript(
      "document.getElementById('apex-color-button').click();",
    );
    $this->assertSession()->waitForElement('css', '.apex-color-field__hex');

    // The panel's own state load goes through the real fetch and core's
    // counter; it must finish before the stub replaces fetch.
    $this->assertJsCondition(
      'window.drupalActiveXhrCount === 0'
      . ' || typeof window.drupalActiveXhrCount === "undefined"',
      10000,
      'The fetch open() starts never finished.',
    );

    $this->getSession()->executeScript(<<<'JS'
      window.__apexToasts = [];
      new MutationObserver(function (records) {
        records.forEach(function (record) {
          record.addedNodes.forEach(function (node) {
            if (node.classList && node.classList.contains('apex-color-toast')) {
              window.__apexToasts.push(node.textContent);
            }
          });
        });
      }).observe(document.body, { childList: true });

      var timeout = AbortSignal.timeout.bind(AbortSignal);
      AbortSignal.timeout = function () { return timeout(200); };

      window.fetch = function (url, options) {
        return new Promise(function (resolve, reject) {
          var signal = options && options.signal;
          if (signal) {
            signal.addEventListener('abort', function () {
              reject(signal.reason);
            });
          }
        });
      };
    JS);
  }

  /**
   * Asserts the button went busy, then came back with the timeout toast.
   *
   * @param string $selector
   *   The button's CSS selector.
   * @param string $outcome
   *   The participle the toast ends with: 'saved' or 'wiped'.
   */
  private function assertButtonComesBack(string $selector, string $outcome): void {
    $selectorJs = json_encode($selector);
    $this->assertTrue(
      (bool) $this->getSession()->evaluateScript(
        'document.querySelector(' . $selectorJs . ').disabled',
      ),
      'The button was not disabled after the click, so no request started '
      . 'and the rest of this test proves nothing.',
    );

    $this->assertJsCondition(
      'document.querySelector(' . $selectorJs . ').disabled === false'
      . ' && window.__apexToasts.some(function (text) {'
      . ' return text.indexOf(' . json_encode(self::TIMEOUT_TEXT) . ') === 0; })',
      5000,
      'The button stayed disabled (or no timeout toast appeared) while the '
      . 'request hung, so the request chain has no timeout.',
    );

    $toasts = $this->getSession()->evaluateScript('window.__apexToasts');
    $this->assertContains(
      'The server did not answer in time. Reload the page to check whether '
      . 'the colors were ' . $outcome . '.',
      is_array($toasts) ? $toasts : [],
    );
  }

}
