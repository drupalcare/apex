<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_a11y\FunctionalJavascript;

use Drupal\Tests\apex\FunctionalJavascript\ApexThemeWebDriverTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * A placeholder that only exists after an image has failed to load.
 *
 * The placeholder is created by JavaScript in response to an `error` event on
 * an `<img>`, so there is no markup for a Functional test to assert on.
 *
 * The `detach()` asymmetry is not a defect:
 * - `attach()` adds the `error` listener with `{ once: true }`, so nothing
 *   leaks.
 * - `detach()` clears only the `once` marker and leaves the placeholder, the
 *   `display: none` and the `apex-a11y-img--replaced` class, which is right
 *   because the image is still broken. `replaceBrokenImage()` returns early
 *   when the class is present (`broken-images.js:35`), so a re-attach adds
 *   nothing.
 *
 * That guard is load-bearing and invisible: without it every AJAX cycle
 * stacks another placeholder under the same image. The control is a working
 * image, so a behavior that replaced every image would fail.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_a11y')]
#[RunTestsInSeparateProcesses]
final class BrokenImagePlaceholderTest extends ApexThemeWebDriverTestBase {

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex_a11y'];

  /**
   * The placeholder the behavior inserts.
   */
  private const PLACEHOLDER = '.apex-a11y-img-placeholder';

  /**
   * The message the placeholder is configured to show.
   */
  private const MESSAGE = 'This picture could not be loaded';

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->config('apex_theme.settings')
      ->set('a11y__broken_image_placeholder_on', TRUE)
      ->set('a11y__broken_image_placeholder_message', self::MESSAGE)
      ->save();
    $this->rebuildAll();
  }

  /**
   * A failed image is replaced; a working one is left alone.
   */
  public function testOnlyTheBrokenImageIsReplaced(): void {
    $this->openWithImages();

    $this->assertJsCondition(
      'document.querySelectorAll("' . self::PLACEHOLDER . '").length === 1',
      10000,
      'The broken image was not replaced by exactly one placeholder.',
    );

    $state = $this->state();

    $this->assertSame(
      self::MESSAGE,
      $state['text'],
      'The placeholder does not carry the configured message, so the setting '
      . 'is rendered but not used.',
    );
    $this->assertSame('img', $state['role'], 'The placeholder is not exposed as an image.');
    $this->assertSame(
      self::MESSAGE,
      $state['label'],
      'The placeholder has no accessible name, which is the entire point of '
      . 'replacing a broken image rather than leaving it.',
    );
    $this->assertSame('none', $state['brokenDisplay'], 'The broken image is still displayed.');
    $this->assertTrue($state['brokenHasClass'], 'The broken image was not marked as replaced.');

    // Control: a working image must be untouched.
    $this->assertFalse(
      $state['workingHasClass'],
      'A working image was marked as replaced, so the behavior is not '
      . 'discriminating on load failure at all.',
    );
    $this->assertNotSame('none', $state['workingDisplay'], 'A working image was hidden.');
  }

  /**
   * A detach/attach cycle does not stack a second placeholder.
   *
   * Passes because of the early return in `replaceBrokenImage()`, not because
   * `detach()` tidies up; that guard is what is pinned.
   */
  public function testReattachDoesNotStackPlaceholders(): void {
    $this->openWithImages();
    $this->assertJsCondition(
      'document.querySelectorAll("' . self::PLACEHOLDER . '").length === 1',
      10000,
      'Nothing to re-attach over.',
    );

    $this->getSession()->executeScript(
      "Drupal.detachBehaviors(document.body, drupalSettings, 'unload');"
      . 'Drupal.attachBehaviors(document.body, drupalSettings);',
    );
    $this->getSession()->wait(500);

    $this->assertSame(
      1,
      $this->placeholderCount(),
      'A detach/attach cycle stacked another placeholder under the same '
      . 'image. detach() deliberately leaves the placeholder and the '
      . 'apex-a11y-img--replaced class in place -- the image is still broken '
      . '-- so the ONLY thing stopping a duplicate is the early return in '
      . 'replaceBrokenImage() at broken-images.js:35.',
    );

    // A second cycle: one cycle cannot distinguish "guarded" from "lucky".
    $this->getSession()->executeScript(
      "Drupal.detachBehaviors(document.body, drupalSettings, 'unload');"
      . 'Drupal.attachBehaviors(document.body, drupalSettings);',
    );
    $this->getSession()->wait(500);

    $this->assertSame(1, $this->placeholderCount(), 'Two cycles, two extras.');
  }

  /**
   * Loads a page carrying one broken image and one that resolves.
   */
  private function openWithImages(): void {
    $this->drupalGet('<front>');

    // The working image is a data URI so it cannot fail for network reasons
    // and turn the control into a second broken image.
    $this->getSession()->executeScript(<<<'JS'
      var box = document.createElement('div');
      box.id = 'apex-a11y-fixture';
      box.innerHTML =
        '<img id="broken-img" alt="Broken" src="/apex-does-not-exist.png">' +
        '<img id="working-img" alt="Working" src="data:image/gif;base64,' +
        // cspell:disable-next-line -- a 1x1 transparent GIF, not prose.
        'R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7">';
      document.body.appendChild(box);
      Drupal.attachBehaviors(box, drupalSettings);
    JS);
  }

  /**
   * How many placeholders are in the document right now.
   *
   * @return int
   *   The count.
   */
  private function placeholderCount(): int {
    return (int) $this->getSession()->evaluateScript(
      'document.querySelectorAll("' . self::PLACEHOLDER . '").length',
    );
  }

  /**
   * Everything the behavior touches, in one round trip.
   *
   * @return array<string, mixed>
   *   The observed state.
   */
  private function state(): array {
    $state = $this->getSession()->evaluateScript(<<<'JS'
      (function () {
        var ph = document.querySelector('.apex-a11y-img-placeholder');
        var broken = document.getElementById('broken-img');
        var working = document.getElementById('working-img');
        return {
          text: ph ? ph.textContent : '(no placeholder)',
          role: ph ? ph.getAttribute('role') : '(none)',
          label: ph ? ph.getAttribute('aria-label') : '(none)',
          brokenDisplay: broken ? broken.style.display : '(no image)',
          brokenHasClass: !!broken &&
            broken.classList.contains('apex-a11y-img--replaced'),
          workingDisplay: working ? working.style.display : '(no image)',
          workingHasClass: !!working &&
            working.classList.contains('apex-a11y-img--replaced')
        };
      })();
    JS);

    return is_array($state) ? $state : [];
  }

}
