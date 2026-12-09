<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_menu\FunctionalJavascript;

use Drupal\Tests\apex\FunctionalJavascript\ApexThemeWebDriverTestBase;
use Drupal\Tests\apex_menu\Traits\ApexMenuFixtureTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The hamburger keeps its resize handler through a fragment detach.
 *
 * Core defaults the detach trigger to 'unload' (core/misc/drupal.js), and
 * Ajax, BigPipe and dialog close detach fragments with that default.
 * `apex-menu-mobile.js` used to unregister its state-manager resize handler
 * on any 'unload', so one fragment swap left every hamburger on the page
 * without its resize handling. The page-level teardown now runs only when
 * the last hamburger leaves.
 *
 * The state-manager registry is measured rather than a resize: the registry
 * entry is what detach() changes, and a resize depends on the window manager.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_menu')]
#[RunTestsInSeparateProcesses]
final class MenuMobileSurvivesFragmentDetachTest extends ApexThemeWebDriverTestBase {

  use ApexMenuFixtureTrait;

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex_menu', 'menu_link_content'];

  /**
   * The hamburger button the behavior claims.
   */
  private const HAMBURGER = '#block-apex-menu-test .apex-menu__mobile button';

  /**
   * Whether the mobile resize handler is registered.
   */
  private const REGISTERED = "Drupal.apexMenu.menuState.resizeHandlers.has('mobile')";

  /**
   * True once no operation holds any menu.
   */
  private const SETTLED = 'Drupal.apexMenu.menuState.activeOperations.size === 0';

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->createMenuTree();
    // One hamburger on the page, so "the last one out" is this block's.
    $this->removeThemeMenuBlocks();
    $this->placeMenuBlock(['menu__type' => 'standard']);
  }

  /**
   * A detach of an unrelated fragment keeps the resize handler.
   */
  public function testUnrelatedFragmentDetachKeepsTheResizeHandler(): void {
    $this->openPage();

    $this->getSession()->executeScript(<<<'JS'
      var fragment = document.createElement('div');
      document.body.appendChild(fragment);
      Drupal.detachBehaviors(fragment, drupalSettings);
      fragment.remove();
    JS);

    $this->assertTrue(
      (bool) $this->getSession()->evaluateScript(self::REGISTERED),
      'An Ajax-shaped detach of a fragment holding no hamburger unregistered '
      . 'the mobile resize handler, so the hamburger stopped resetting on a '
      . 'breakpoint change.',
    );
  }

  /**
   * Control: a detach holding the last hamburger ends the handler.
   */
  public function testDetachHoldingTheHamburgerEndsTheHandler(): void {
    $this->openPage();

    $this->getSession()->executeScript(
      'Drupal.detachBehaviors(document.querySelector('
      . json_encode(self::HAMBURGER) . ").closest('.apex-menu__mobile'), "
      . 'drupalSettings);',
    );

    $this->assertFalse(
      (bool) $this->getSession()->evaluateScript(self::REGISTERED),
      'Detaching the context that holds the only hamburger left the mobile '
      . 'resize handler registered.',
    );
    $this->assertFalse(
      (bool) $this->getSession()->evaluateScript(
        'document.querySelector(' . json_encode(self::HAMBURGER)
        . ").matches('[data-once~=\"apex-hamburger-init\"]')",
      ),
      'The released hamburger kept its once() mark, so a re-attach skips it.',
    );
  }

  /**
   * A release then a re-attach restores the handler with one click listener.
   *
   * The button's own add/removeEventListener are counted from before the
   * detach: the release must remove the listener attach() added, and the
   * re-attach must add exactly one back, or every click runs twice.
   */
  public function testReattachRestoresOneListenerAndTheHandler(): void {
    $this->openPage();

    $counts = $this->getSession()->evaluateScript(
      '(function () {'
      . 'var btn = document.querySelector(' . json_encode(self::HAMBURGER) . ');'
      . 'var counts = {added: 0, removed: 0};'
      . 'var add = btn.addEventListener, remove = btn.removeEventListener;'
      . "btn.addEventListener = function (type) { if (type === 'click') { counts.added++; } return add.apply(this, arguments); };"
      . "btn.removeEventListener = function (type) { if (type === 'click') { counts.removed++; } return remove.apply(this, arguments); };"
      . "var wrapper = btn.closest('.apex-menu__mobile');"
      . 'Drupal.detachBehaviors(wrapper, drupalSettings);'
      . 'Drupal.attachBehaviors(wrapper, drupalSettings);'
      . 'return counts;'
      . '})()',
    );

    $this->assertSame(
      ['added' => 1, 'removed' => 1],
      $counts,
      'A release then a re-attach must remove the old click listener and add '
      . 'exactly one new one.',
    );
    $this->assertTrue(
      (bool) $this->getSession()->evaluateScript(self::REGISTERED),
      'The re-attached hamburger did not register its resize handler again.',
    );
    $this->assertTrue(
      (bool) $this->getSession()->evaluateScript(
        "Drupal.apexMenu.menuState.activeComponents.has('mobile')",
      ),
      'The re-attached hamburger did not register its component again.',
    );
  }

  /**
   * Closing a menu returns focus to that menu's own hamburger.
   *
   * With two menus on the page, focus used to go to the FIRST hamburger in
   * the document, whichever one opened the menu. apex-menu.js's
   * clickedHandler() 500ms debounce is passed through so the close can be
   * driven without a fixed sleep; it does not decide where focus goes.
   */
  public function testCloseReturnsFocusToItsOwnHamburger(): void {
    $this->placeSecondMenuBlock(['menu__type' => 'standard']);
    $this->getSession()->resizeWindow(600, 900);
    $this->drupalGet('<front>');
    $this->assertTrue(
      (bool) $this->getSession()->evaluateScript('window.innerWidth <= 992'),
      'The window is wider than the breakpoint, so the hamburgers are inert.',
    );
    $this->assertJsCondition(
      "document.querySelectorAll('.apex-menu__mobile button[data-once~=\"apex-hamburger-init\"]').length === 2",
      10000,
      'Two claimed hamburgers are needed to tell the opener from the first.',
    );
    $this->assertJsCondition(self::SETTLED);

    // Open the SECOND menu, the one whose hamburger is not first in the page.
    $this->getSession()->executeScript(
      'Drupal.apexMenu.clickedHandler = function (callback) { callback(); };'
      . "document.querySelectorAll('.apex-menu__mobile button')[1].click();",
    );
    $this->assertJsCondition(self::SETTLED);
    $link = "document.querySelectorAll('.apex-menu__mobile button')[1]"
      . ".closest('nav').querySelector('.apex-menu__menubar a')";
    $this->assertJsCondition(
      '(function () { var l = ' . $link . '; l.focus(); '
      . 'return document.activeElement === l; })()',
      5000,
      'A link inside the opened menu could not take focus.',
    );

    $this->getSession()->executeScript(
      "document.querySelectorAll('.apex-menu__mobile button')[1].click();",
    );
    $this->assertJsCondition(self::SETTLED);

    $this->assertTrue(
      (bool) $this->getSession()->evaluateScript(
        "document.activeElement === document.querySelectorAll('.apex-menu__mobile button')[1]",
      ),
      'Closing the second menu sent focus to the first hamburger on the page '
      . 'instead of the one that opened it.',
    );
  }

  /**
   * Loads the front page and waits for the behavior to claim the hamburger.
   */
  private function openPage(): void {
    $this->drupalGet('<front>');
    $this->assertNotNull(
      $this->assertSession()->waitForElement(
        'css',
        self::HAMBURGER . '[data-once~="apex-hamburger-init"]',
      ),
      'The behavior must claim the hamburger before anything can be detached.',
    );
    $this->assertTrue(
      (bool) $this->getSession()->evaluateScript(self::REGISTERED),
      'The mobile resize handler was not registered on load, so nothing '
      . 'below measures a teardown.',
    );
  }

}
