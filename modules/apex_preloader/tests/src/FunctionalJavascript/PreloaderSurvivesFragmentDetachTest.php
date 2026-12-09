<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_preloader\FunctionalJavascript;

use Drupal\Tests\apex\FunctionalJavascript\ApexThemeWebDriverTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The navigation listeners survive a detach of an unrelated fragment.
 *
 * Core defaults the detach trigger to 'unload' (core/misc/drupal.js), and
 * Ajax, BigPipe and dialog close detach fragments with that default. The
 * behavior used to abort its document listeners and clear the
 * `data-apex-preloader-nav` stamp on any 'unload', so one fragment swap left
 * the preloader dead for the rest of the page: attach() on the new fragment
 * finds no `#apex-preloader` to re-arm. The teardown now runs only when the
 * detached context holds the preloader.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_preloader')]
#[RunTestsInSeparateProcesses]
final class PreloaderSurvivesFragmentDetachTest extends ApexThemeWebDriverTestBase {

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex_preloader', 'node'];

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

    // The same activation PreloaderNavigationInterceptTest documents: the
    // feature is off by default and stands down for authenticated users.
    $this->config('apex_theme.settings')
      ->set('preloader__on', TRUE)
      ->set('preloader__max_display_time_value', 1500)
      ->set('preloader__disable_authenticated_on', FALSE)
      ->save();
    $this->resetAll();
  }

  /**
   * A detach of a fragment without the preloader keeps navigation armed.
   */
  public function testUnrelatedFragmentDetachKeepsTheListenersArmed(): void {
    $this->openPage();

    $this->getSession()->executeScript(<<<'JS'
      var fragment = document.createElement('div');
      document.body.appendChild(fragment);
      Drupal.detachBehaviors(fragment, drupalSettings);
      fragment.remove();
    JS);

    $this->assertTrue(
      $this->navListenersArmed(),
      'An Ajax-shaped detach of a fragment holding no #apex-preloader '
      . 'disarmed the navigation listeners, so the preloader is dead for the '
      . 'rest of the page.',
    );

    // The stamp shares the listeners' lifetime; a real click proves the
    // listener itself is still there, not just the attribute.
    $this->getSession()->executeScript(
      'document.addEventListener("click", (e) => {'
      . 'if (e.target.closest("a")) { e.preventDefault(); } }, false);'
      . 'const a = document.createElement("a"); a.href = "/node/1";'
      . 'a.textContent = "go"; document.body.appendChild(a); a.click();',
    );
    $this->assertJsCondition(
      'document.querySelector("#apex-preloader")'
      . '.getAttribute("aria-hidden") === "false"',
      5000,
      'After the fragment detach a same-origin click no longer painted the '
      . 'overlay, so the capture-phase listener was aborted.',
    );
  }

  /**
   * Control: a detach of the context holding the preloader disarms it.
   */
  public function testDetachHoldingThePreloaderDisarmsIt(): void {
    $this->openPage();

    $this->getSession()->executeScript(
      'Drupal.detachBehaviors(document.body, drupalSettings);',
    );

    $this->assertFalse(
      $this->navListenersArmed(),
      'Detaching the context that holds #apex-preloader left the navigation '
      . 'listeners armed.',
    );
  }

  /**
   * Loads the front page and waits for the listeners to be armed.
   */
  private function openPage(): void {
    $this->drupalGet('<front>');
    $this->assertNotNull(
      $this->assertSession()->waitForElement('css', '#apex-preloader'),
      'The overlay must be on the page before anything can be detached.',
    );
    $this->assertTrue(
      $this->navListenersArmed(),
      'attach() must arm the navigation listeners before the detach, or the '
      . 'assertions below measure nothing.',
    );
  }

  /**
   * Whether the document-level navigation listeners are armed.
   *
   * @return bool
   *   TRUE when the body carries the stamp set beside the listeners.
   */
  private function navListenersArmed(): bool {
    return (bool) $this->getSession()->evaluateScript(
      'document.body.hasAttribute("data-apex-preloader-nav")',
    );
  }

}
