<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_toast\FunctionalJavascript;

use Drupal\Tests\apex\FunctionalJavascript\ApexThemeWebDriverTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Translated text and the message type never become markup in the toast shell.
 *
 * `createToast()` used to put `Drupal.t('Close message')` into an
 * `aria-label="..."` attribute and into element content inside an `innerHTML`
 * string. A translation is data entered by anyone holding the restricted
 * `translate interface` permission (or imported from a .po file), and
 * `locale_string_is_safe()` only runs `Xss::filter()`, which does not stop a
 * quote closing an attribute. A translation such as
 * `Close" onfocus="..." autofocus="` then added an event handler to the close
 * button.
 *
 * The type is the second half: `TYPE_ICONS[type]` read inherited keys, so a
 * type of `constructor` put `function Object() { [native code] }` in the icon.
 *
 * Both probes run synchronously inside one script so a timer cannot dismiss
 * the toast before it is read. The controls are the label and the icon
 * themselves: the label must equal the hostile string in full, and a normal
 * type must still carry an `svg`.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_toast')]
#[RunTestsInSeparateProcesses]
final class ToastCloseLabelEscapesTest extends ApexThemeWebDriverTestBase {

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex_toast', 'js_message_test'];

  /**
   * A translation that breaks out of an attribute and adds a handler.
   */
  private const LABEL = 'Close" onfocus="window.apexToastXss=1" autofocus="';

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $settings = $this->config('apex_theme.settings');
    $settings->set('toast__enabled_on', TRUE);
    $settings->save();
    $this->resetAll();

    $this->drupalGet('js_message_test_link_with_system_messages');
    $this->assertNotNull(
      $this->assertSession()->waitForElement('css', '.apex-toast-container .apex-toast'),
      'The page must produce a toast, or the probes below read nothing.',
    );
  }

  /**
   * Plants a message of the given type and returns what its toast looks like.
   *
   * @param string $type
   *   The data-drupal-message-type value.
   * @param string|null $label
   *   The translation for 'Close message', or NULL to leave it untranslated.
   *
   * @return array<string, mixed>
   *   Keys: attrs (list of close-button attribute names), label, hidden
   *   (the visually-hidden span text), svg (bool), icon (icon text), xss.
   */
  private function probe(string $type, ?string $label): array {
    return $this->getSession()->evaluateScript(<<<JS
      (function () {
        const label = {$this->jsonValue($label)};
        if (label !== null) {
          // drupal.js closes over drupalTranslations at load, so it cannot be
          // replaced afterwards; answer for the one string instead, which is
          // what a translated catalogue entry does.
          const original = Drupal.t;
          Drupal.t = (str, args, options) =>
            str === 'Close message' ? label : original(str, args, options);
        }
        const host = document.createElement('div');
        host.innerHTML = '<div data-drupal-messages>'
          + '<div class="messages" data-drupal-message data-drupal-message-type="{$type}">'
          + '<div class="messages__content">Probe message</div>'
          + '</div></div>';
        document.body.appendChild(host);
        Drupal.attachBehaviors(host, drupalSettings);
        const toasts = Array.from(document.querySelectorAll('.apex-toast'))
          .filter((t) => t.textContent.includes('Probe message'));
        const toast = toasts[toasts.length - 1];
        const close = toast.querySelector('.messages__close');
        const icon = toast.querySelector('.messages__icon');
        return {
          attrs: Array.from(close.attributes).map((a) => a.name).sort(),
          label: close.getAttribute('aria-label'),
          hidden: close.querySelector('.visually-hidden').textContent,
          svg: icon.querySelector('svg') !== null,
          icon: icon.textContent,
          xss: window.apexToastXss ?? null,
        };
      })()
      JS);
  }

  /**
   * Encodes a PHP value as a JavaScript literal.
   */
  // phpcs:ignore DrupalPractice.Objects.UnusedPrivateMethod.UnusedMethod -- Called from the heredoc script above.
  private function jsonValue(?string $value): string {
    return json_encode($value, JSON_THROW_ON_ERROR | JSON_HEX_TAG | JSON_HEX_AMP);
  }

  /**
   * A translation with a quote cannot add an attribute to the close button.
   */
  public function testCloseLabelStaysInsideItsAttribute(): void {
    $result = $this->probe('error', self::LABEL);

    $this->assertSame(
      ['aria-controls', 'aria-label', 'class', 'type'],
      $result['attrs'],
      'The close button gained an attribute from the translation.',
    );
    $this->assertSame(self::LABEL, $result['label'], 'The aria-label must be the whole translation, as text.');
    $this->assertSame(self::LABEL, $result['hidden'], 'The visually-hidden label must be the translation, as text.');
    $this->assertNull($result['xss'], 'The injected handler ran.');
  }

  /**
   * Control: an ordinary message still gets an icon and the stock label.
   */
  public function testNormalMessageKeepsIconAndLabel(): void {
    $result = $this->probe('status', NULL);

    $this->assertTrue($result['svg'], 'A normal type must render its SVG icon.');
    $this->assertSame('Close message', $result['label']);
    $this->assertSame(['aria-controls', 'aria-label', 'class', 'type'], $result['attrs']);
  }

  /**
   * A prototype key as the message type falls back to the status icon.
   */
  public function testPrototypeKeyTypeFallsBackToStatusIcon(): void {
    $result = $this->probe('constructor', NULL);

    $this->assertTrue($result['svg'], 'The icon must be an SVG, not an inherited member.');
    $this->assertStringNotContainsString('function', $result['icon']);
  }

}
