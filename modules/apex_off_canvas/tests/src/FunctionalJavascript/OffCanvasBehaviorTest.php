<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_off_canvas\FunctionalJavascript;

use Drupal\Tests\apex\FunctionalJavascript\ApexThemeWebDriverTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Exercises the off-canvas behavior, which nothing else in the repo can.
 *
 * This module deliberately stands down whenever `apex_menu` registers
 * `Drupal.behaviors.apexPrimarySideMenu` (`js/apex-off-canvas.js:45-52`),
 * which it always does on `dd.local`. The live site therefore cannot exercise
 * this code, and FunctionalJavascript, with `apex_menu` not enabled, is the
 * only check there is.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_off_canvas')]
#[RunTestsInSeparateProcesses]
final class OffCanvasBehaviorTest extends ApexThemeWebDriverTestBase {

  /**
   * {@inheritdoc}
   *
   * `apex_menu` is still installed, as a dependency of apex_theme, but only its
   * sidebar menu type loads apex-menu-side.js (apexPrimarySideMenu), and the
   * theme's enabled menu blocks are standard and basic, so this module does
   * not stand down here.
   *
   * @var list<string>
   */
  protected static $modules = ['apex_off_canvas'];

  /**
   * The panel the theme's `_nav-offcanvas.html.twig` renders.
   */
  private const PANEL = '#nav-offcanvas';

  /**
   * The button that opens the panel.
   */
  private const OPEN_BUTTON = '.apex-menu__off-canvas-trigger--open > button';

  /**
   * {@inheritdoc}
   *
   * The theme renders the panel, its open button and this module's library
   * only when `page.nav_offcanvas` has content, and its own off-canvas block
   * ships disabled, so the region needs a block of its own.
   */
  protected function setUp(): void {
    parent::setUp();

    $this->drupalPlaceBlock('system_powered_by_block', [
      'theme' => 'apex_theme',
      'region' => 'nav_offcanvas',
    ]);
  }

  /**
   * Opening and closing moves every piece of state the feature owns.
   *
   * The panel class, the JS-created scrim, the body scroll lock and the
   * trigger's `aria-expanded` are four separate writes in `toggleOffCanvas()`;
   * a half-working toggle looks fine in a screenshot and is broken for a
   * keyboard or touch user.
   *
   * Escape is the closing path asserted because the module implements it on
   * `document`, the listener the leak test below is about.
   */
  public function testTheToggleMovesEveryPieceOfStateItOwns(): void {
    $this->drupalGet('<front>');
    $assert = $this->assertSession();

    $assert->waitForElement('css', self::PANEL . '[data-once~="apex-offcanvas"]');

    // BEFORE: closed, and the body scrolls.
    $this->assertJsCondition('Drupal.apex.offcanvas.isOpen === false');
    $this->assertSame('', $this->bodyOverflow());

    $this->click(self::OPEN_BUTTON);

    // AFTER: all four writes landed.
    $this->assertJsCondition('Drupal.apex.offcanvas.isOpen === true');
    $assert->elementExists('css', self::PANEL . '.is-toggled');
    $assert->elementExists('css', '.apex-offcanvas-overlay.visible');
    $this->assertSame(
      'hidden',
      $this->bodyOverflow(),
      'The body scroll lock is part of the open state; without it the page '
      . 'behind the panel scrolls under the user.',
    );

    // Escape closes it again, and every write is undone.
    $this->pressEscape();

    $this->assertJsCondition('Drupal.apex.offcanvas.isOpen === false');
    $assert->elementNotExists('css', self::PANEL . '.is-toggled');
    $assert->elementNotExists('css', '.apex-offcanvas-overlay.visible');
    $this->assertSame(
      '',
      $this->bodyOverflow(),
      'Closing must release the scroll lock, or the page stays frozen.',
    );
  }

  /**
   * Detach("unload") releases the document-level listeners attach() added.
   *
   * `attach()` binds a `click` and a `keydown` on `document` and a `pageshow`
   * on `window`; they must be stored references so `detach()` can remove them,
   * or every AJAX detach on a long-lived page leaks another set.
   *
   * "After detach, Escape no longer closes the panel" passes either way: the
   * leaked handler first checks `Drupal.apex.offcanvas.isOpen`, which detach
   * leaves false, so the state flag has to be forced back to true to make the
   * handler observable (the setup line below).
   *
   * The first half is the control: before detaching, the same Escape dispatch
   * against the forced flag does flip it back, proving the probe can see the
   * listener (and that the browser handles synthetic keyboard events).
   */
  public function testDetachReleasesTheDocumentListeners(): void {
    $this->drupalGet('<front>');
    $this->assertSession()
      ->waitForElement('css', self::PANEL . '[data-once~="apex-offcanvas"]');

    // CONTROL: with the behavior attached, a synthetic Escape reaches the
    // document listener and it acts on the flag.
    $this->getSession()->executeScript('Drupal.apex.offcanvas.isOpen = true;');
    $this->pressEscape();
    $this->assertJsCondition(
      'Drupal.apex.offcanvas.isOpen === false',
      5000,
      'Control: while attached, the document keydown listener is reachable. '
      . 'If this fails the probe itself is broken and the assertion below '
      . 'would prove nothing.',
    );

    $this->getSession()->executeScript(
      "Drupal.detachBehaviors(document.body, drupalSettings, 'unload');",
    );

    // Now the same stimulus must reach nothing.
    $this->getSession()->executeScript('Drupal.apex.offcanvas.isOpen = true;');
    $this->pressEscape();
    $this->getSession()->wait(500);

    $this->assertTrue(
      (bool) $this->getSession()
        ->evaluateScript('Drupal.apex.offcanvas.isOpen === true'),
      'After detach("unload") the document keydown listener must be gone. '
      . 'A flag that flipped back means the listener outlived the behavior, '
      . 'and since it was bound anonymously it can never be removed.',
    );
  }

  /**
   * Dispatches an Escape keydown on the document.
   *
   * Sent to `document`, where the module binds it, so the test is about the
   * listener rather than focus.
   */
  private function pressEscape(): void {
    $this->getSession()->executeScript(
      "document.dispatchEvent(new KeyboardEvent('keydown', "
      . "{key: 'Escape', bubbles: true}));",
    );
  }

  /**
   * The body's inline overflow value.
   *
   * @return string
   *   The value, empty when the scroll lock is released.
   */
  private function bodyOverflow(): string {
    return (string) $this->getSession()
      ->evaluateScript('document.body.style.overflow');
  }

}
