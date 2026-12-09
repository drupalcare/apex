<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_color_editor\FunctionalJavascript;

use Drupal\Tests\apex\FunctionalJavascript\ApexThemeWebDriverTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The toggle keeps its state and Escape keeps working after a fragment detach.
 *
 * Core defaults the detach trigger to 'unload' (core/misc/drupal.js), and
 * core/misc/ajax.js detaches the replaced wrapper with that default. BigPipe
 * swaps its placeholders through the same Ajax insert command, so every
 * logged-in page detaches fragments after load. The behavior used to treat
 * any 'unload' as the end of the page, dropping its button reference and its
 * Escape listener: the panel still opened, but `aria-expanded` never changed
 * and Escape no longer closed it.
 *
 * The detach is triggered directly rather than through BigPipe: the test site
 * streams no placeholder on this page, so a plain page load passed against
 * the broken behavior and proved nothing.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_color_editor')]
#[RunTestsInSeparateProcesses]
final class LiveEditorSurvivesFragmentDetachTest extends ApexThemeWebDriverTestBase {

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
   * A fragment detach shaped exactly like core's Ajax insert command.
   */
  public function testToggleAndEscapeAfterFragmentDetach(): void {
    $this->openPage();

    $this->getSession()->executeScript(<<<'JS'
      var fragment = document.createElement('div');
      document.body.appendChild(fragment);
      Drupal.detachBehaviors(fragment, drupalSettings);
      fragment.remove();
    JS);

    $this->assertToggleAndEscapeWork();
  }

  /**
   * Control: a detach of the context holding the panel ends the editor.
   *
   * The containment rule, not `context !== document`: the editor's state
   * belongs to its button and panel, so a detach that holds them is the end
   * of the editor even when it is not the whole document. The panel is
   * opened first; once detach() has reset the state and removed the keydown
   * listener, Escape leaves the open class in place.
   */
  public function testDetachHoldingTheContainerEndsTheEditor(): void {
    $this->assertDetachEndsTheEditor(
      "document.getElementById('apex-color-container')",
    );
  }

  /**
   * Control: a detach of document.body ends the editor.
   *
   * The page-wide detach five other APEX browser tests use; a
   * `context !== document` guard skipped it.
   */
  public function testDetachOfTheBodyEndsTheEditor(): void {
    $this->assertDetachEndsTheEditor('document.body');
  }

  /**
   * A whole-document re-attach after a body detach revives the editor.
   *
   * Teardown must hand back the body's once() claim, or attach() finds the
   * body already processed and the editor stays dead for the rest of the
   * page.
   */
  public function testReattachAfterBodyDetachRevivesTheEditor(): void {
    $this->openPage();

    $this->getSession()->executeScript(
      'Drupal.detachBehaviors(document.body, drupalSettings);'
      . 'Drupal.attachBehaviors(document, drupalSettings);',
    );

    $this->assertToggleAndEscapeWork();
  }

  /**
   * Opens the panel, detaches the given context, and asserts Escape is gone.
   *
   * @param string $context
   *   A JavaScript expression for the detach context.
   */
  private function assertDetachEndsTheEditor(string $context): void {
    $this->openPage();

    $this->getSession()->executeScript(
      "document.getElementById('apex-color-button').click();",
    );
    $this->assertTrue(
      $this->state()['open'],
      'The panel must be open before the detach, or Escape proves nothing.',
    );

    // open() fetches the panel's colours. Let it finish: detach() aborts a
    // fetch still in flight, and core's request counter
    // (js_testing_ajax_request_test.js) decrements only when a fetch
    // resolves, so an aborted one fails tearDown() with "Unfinished AJAX
    // requests" although nothing is pending.
    $this->assertJsCondition(
      'window.drupalActiveXhrCount === 0'
      . ' || typeof window.drupalActiveXhrCount === "undefined"',
      10000,
      'The fetch open() starts never finished.',
    );

    $this->getSession()->executeScript(
      'Drupal.detachBehaviors(' . $context . ', drupalSettings);'
      . "document.dispatchEvent(new KeyboardEvent('keydown', "
      . '{ key: "Escape", bubbles: true }));',
    );

    $this->assertTrue(
      $this->state()['open'],
      'Escape still closed the panel after a detach of a context holding the '
      . 'editor, so detach() did not tear the editor down (it resets the open '
      . 'state and removes the keydown listener).',
    );
  }

  /**
   * Loads the front page and waits for the behavior to claim the body.
   */
  private function openPage(): void {
    $this->drupalGet('<front>');
    $this->assertSession()->waitForElement(
      'css',
      'body[data-once~="apex-color-live-editor"]',
    );
    $this->assertSession()->elementExists('css', '#apex-color-button');
    $this->assertSession()->elementExists('css', '#apex-color-container');
  }

  /**
   * Opens with the toggle, then closes with Escape.
   */
  private function assertToggleAndEscapeWork(): void {
    $this->assertSame('false', $this->state()['expanded']);

    $this->getSession()->executeScript(
      "document.getElementById('apex-color-button').click();",
    );
    $open = $this->state();
    $this->assertTrue(
      $open['open'],
      'The toggle click did not open the panel.',
    );
    $this->assertSame(
      'true',
      $open['expanded'],
      'The panel opened but aria-expanded stayed false, so the behavior lost '
      . 'its button reference to a detach that was not the end of the page.',
    );
    $this->assertTrue($open['active'], 'The active class was not added.');

    $this->getSession()->executeScript(
      "document.dispatchEvent(new KeyboardEvent('keydown', "
      . "{ key: 'Escape', bubbles: true }));",
    );
    $closed = $this->state();
    $this->assertFalse(
      $closed['open'],
      'Escape did not close the panel, so the keydown listener was removed by '
      . 'a fragment detach.',
    );
    $this->assertSame('false', $closed['expanded']);
    $this->assertFalse($closed['active']);
  }

  /**
   * The toggle's and the container's state, in one round trip.
   *
   * @return array<string, mixed>
   *   The observed state.
   */
  private function state(): array {
    $state = $this->getSession()->evaluateScript(<<<'JS'
      (function () {
        var button = document.getElementById('apex-color-button');
        var container = document.getElementById('apex-color-container');
        return {
          expanded: button ? button.getAttribute('aria-expanded') : null,
          active: !!button
            && button.classList.contains('apex-color-button--active'),
          open: !!container
            && container.classList.contains('apex-color-container--open')
        };
      })();
    JS);

    return is_array($state) ? $state : [];
  }

}
