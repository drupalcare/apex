<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_toast\FunctionalJavascript;

use Drupal\Tests\apex\FunctionalJavascript\ApexThemeWebDriverTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * A toast MOVES the message's nodes; it does not re-parse them from a string.
 *
 * `createToast()` used to read the message as `innerHTML`, then write it back
 * into the toast with `innerHTML`. That turns already-rendered DOM back into
 * markup and parses it a second time. Moving the nodes gives the same result
 * on screen without the round trip, and keeps the nodes themselves: their
 * listeners, and any reference another script holds to them.
 *
 * What moved can be observed, but not on screen: the toast looks the same
 * either way. So this test holds a reference to a message element BEFORE the
 * behavior runs and asks where that element is afterwards. A copy leaves the
 * reference in the hidden server-rendered list; a move puts it in the toast.
 * The markup is also compared as a string, to prove the toast renders exactly
 * what it rendered before.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_toast')]
#[RunTestsInSeparateProcesses]
final class ToastMovesMessageNodesTest extends ApexThemeWebDriverTestBase {

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex_toast', 'js_message_test'];

  /**
   * The message markup planted for the probe, exactly as written.
   */
  private const PROBE_MARKUP = 'Probe <em id="apex-toast-probe">moved</em> text';

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $settings = $this->config('apex_theme.settings');
    $settings->set('toast__enabled_on', TRUE);
    $settings->save();
    $this->resetAll();
  }

  /**
   * The message nodes end up in the toast, and the toast renders the same.
   */
  public function testMessageNodesAreMovedIntoTheToast(): void {
    // Core's own route: a status, a warning and an error in one request
    // (`js_message_test`, `_access: 'TRUE'`).
    $this->drupalGet('js_message_test_link_with_system_messages');
    $this->assertNotNull(
      $this->assertSession()->waitForElement('css', '.apex-toast-container .apex-toast'),
      'A server-rendered message must become a toast, or nothing below can '
      . 'tell a move from a missing toast.',
    );

    // Half 1 - a held reference. Plant a message, keep a handle on one of its
    // elements, then run the behavior on it. The error type is sticky, so the
    // toast cannot dismiss itself before the assertions read it.
    $this->getSession()->executeScript(<<<'JS'
      const host = document.createElement('div');
      host.innerHTML = '<div data-drupal-messages>'
        + '<div class="messages messages--error">'
        + '<div class="messages__content">Probe <em id="apex-toast-probe">moved</em> text</div>'
        + '</div></div>';
      document.body.appendChild(host);
      window.apexToastProbe = host.querySelector('#apex-toast-probe');
      Drupal.attachBehaviors(host, drupalSettings);
      JS);

    // Control: the probe was turned into a toast, and the toast renders the
    // same markup a string copy would have. This half passes for a copy too;
    // it is what proves the move changed nothing on screen.
    $this->assertSame(
      [self::PROBE_MARKUP],
      $this->getSession()->evaluateScript(<<<'JS'
        Array.from(
          document.querySelectorAll('.apex-toast-container .apex-toast .messages__content'),
        )
          .map((el) => el.innerHTML)
          .filter((html) => html.includes('apex-toast-probe'))
        JS),
      'The planted message must appear in exactly one toast, with exactly the '
      . 'markup it was planted with.',
    );

    $this->assertTrue(
      $this->getSession()->evaluateScript(<<<'JS'
        window.apexToastProbe.isConnected
          && window.apexToastProbe.closest(
            '.apex-toast-container .apex-toast .messages__content',
          ) !== null
        JS),
      'The element held before the behavior ran is not inside the toast. The '
      . 'toast holds a re-parsed copy, and the original stayed in the hidden '
      . 'list.',
    );

    // Half 2 - the server-rendered messages. Once moved, the hidden list
    // keeps its wrappers (and their visually-hidden headings) but no message
    // text. A copy would leave every message in place.
    $this->assertSame(
      [],
      $this->getSession()->evaluateScript(<<<'JS'
        Array.from(
          document.querySelectorAll('[data-drupal-messages] .messages__content'),
        )
          .map((el) => el.textContent.trim())
          .filter((text) => text !== '')
        JS),
      'Message text is still in the server-rendered list, so the toast was '
      . 'built from a copy rather than by moving the nodes.',
    );
  }

}
