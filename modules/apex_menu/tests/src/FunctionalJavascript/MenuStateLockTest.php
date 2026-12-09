<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_menu\FunctionalJavascript;

use Drupal\Tests\apex\FunctionalJavascript\ApexThemeWebDriverTestBase;
use Drupal\Tests\apex_menu\Traits\ApexMenuFixtureTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * A component's own fast toggles are not dropped, and a skip leaves no drift.
 *
 * `coordinateMenuOperation()` in apex-menu-state-manager.js holds a menu for
 * 50ms after each operation. It used to block the SAME component too, so an
 * Escape right after opening the sidebar skipped the close while the toggle
 * still removed the panel's document listeners: the panel stayed open with
 * Escape dead. The mirror case trapped focus in a closed panel. A component
 * now never blocks itself, the call reports whether it ran, and the callers
 * skip their side effects when it did not.
 *
 * Each fast sequence runs inside one script, so both inputs land inside the
 * 50ms hold. Every wait is on state: the state manager's activeOperations
 * map, a class or an attribute.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_menu')]
#[RunTestsInSeparateProcesses]
final class MenuStateLockTest extends ApexThemeWebDriverTestBase {

  use ApexMenuFixtureTrait;

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex_menu', 'menu_link_content'];

  /**
   * The sidebar panel `_nav-offcanvas.html.twig` renders.
   */
  private const PANEL = '#nav-offcanvas';

  /**
   * The button that opens the panel.
   */
  private const OPEN_BUTTON = '.apex-menu__off-canvas-trigger--open > button';

  /**
   * The button that closes the panel.
   */
  private const CLOSE_BUTTON = '.apex-menu__off-canvas-trigger--close > button';

  /**
   * The standard menu's hamburger.
   */
  private const HAMBURGER = '#block-apex-menu-test .apex-menu__mobile button';

  /**
   * The standard menu's menubar, which the hamburger opens.
   */
  private const MENUBAR = '#block-apex-menu-test .apex-menu__menubar';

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
    $this->removeThemeMenuBlocks();
    $this->placeMenuBlock(['menu__type' => 'standard']);
    $this->drupalPlaceBlock('apex_menu_block:main', [
      'id' => 'apex_menu_sidebar_test',
      'theme' => 'apex_theme',
      'region' => 'nav_offcanvas',
      'label' => 'Test sidebar menu',
      'label_display' => FALSE,
      'menu__type' => 'sidebar',
    ]);
  }

  /**
   * Case (a): Escape straight after opening closes the panel, and Escape survives.
   */
  public function testEscapeRightAfterOpenCloses(): void {
    $this->openSidebarPage();

    $this->getSession()->executeScript(
      'document.querySelector(' . json_encode(self::OPEN_BUTTON) . ').click();'
      . "document.dispatchEvent(new KeyboardEvent('keydown', {key: 'Escape', bubbles: true}));",
    );
    $this->assertJsCondition(self::SETTLED);
    $this->assertSession()->elementNotExists('css', self::PANEL . '.is-toggled');

    // The listeners are still wired: a later open answers Escape.
    $this->click(self::OPEN_BUTTON);
    $this->assertNotNull(
      $this->assertSession()->waitForElement('css', self::PANEL . '.is-toggled'),
    );
    $this->assertJsCondition(self::SETTLED);
    $this->pressEscape();
    $this->assertTrue(
      $this->assertSession()->waitForElementRemoved('css', self::PANEL . '.is-toggled'),
      'After a fast open and Escape, a later Escape no longer closes the panel.',
    );
  }

  /**
   * Case (b): close then open at once never leaves a focus trap on a closed panel.
   *
   * TrapFocus() cancels Tab on the document, so a cancelled Tab is the trap.
   * The trap must be on exactly when the panel is open.
   */
  public function testCloseThenOpenLeavesNoTrapOnAClosedPanel(): void {
    $this->openSidebarPage();
    $this->click(self::OPEN_BUTTON);
    $this->assertNotNull(
      $this->assertSession()->waitForElement('css', self::PANEL . '.is-toggled'),
    );
    $this->assertJsCondition(self::SETTLED);

    $this->getSession()->executeScript(
      'document.querySelector(' . json_encode(self::CLOSE_BUTTON) . ').click();'
      . 'document.querySelector(' . json_encode(self::OPEN_BUTTON) . ').click();',
    );
    $this->assertJsCondition(self::SETTLED);

    $state = $this->getSession()->evaluateScript(
      "(function () {"
      . "var e = new KeyboardEvent('keydown', {key: 'Tab', bubbles: true, cancelable: true});"
      . 'document.dispatchEvent(e);'
      . 'return {trapped: e.defaultPrevented, open: document.querySelector('
      . json_encode(self::PANEL) . ").classList.contains('is-toggled')};"
      . '})()',
    );
    $this->assertSame(
      $state['open'],
      $state['trapped'],
      'The focus trap is ' . ($state['trapped'] ? 'on' : 'off') . ' while the '
      . 'panel is ' . ($state['open'] ? 'open' : 'closed') . '.',
    );
  }

  /**
   * Case (c): two fast hamburger taps leave the menu closed.
   *
   * Apex-menu.js's clickedHandler() debounces taps for 500ms
   * (`animations.clickDelay`), which is longer than the 50ms hold, so two
   * real taps never reach the hold through it. It is passed through here so
   * the hamburger's own close reaches coordinateMenuOperation() inside the
   * hold, as a close from any other path (resize, bfcache) can.
   *
   * A regression guard, not a red-first case: measured 2026-10-11, this
   * passes on the code before the fix too, because slideUp() removes
   * `is-toggled` itself (apex-menu-utils.js:394, :418), so a skipped close
   * still ends closed. The control that the first tap opens keeps it from
   * passing on two taps that both did nothing.
   */
  public function testTwoFastHamburgerTapsLeaveItClosed(): void {
    $this->getSession()->resizeWindow(600, 900);
    $this->drupalGet('<front>');
    $this->assertTrue(
      (bool) $this->getSession()->evaluateScript('window.innerWidth <= 992'),
      'The window is wider than the breakpoint, so the hamburger is inert '
      . 'and nothing below measures anything.',
    );
    $this->assertNotNull(
      $this->assertSession()->waitForElement(
        'css',
        self::HAMBURGER . '[data-once~="apex-hamburger-init"]',
      ),
    );
    $this->assertJsCondition(self::SETTLED);

    $this->getSession()->executeScript(
      'Drupal.apexMenu.clickedHandler = function (callback) { callback(); };'
      . 'var btn = document.querySelector(' . json_encode(self::HAMBURGER) . ');'
      . 'btn.click();'
      . 'window.__openedByFirstTap = document.querySelector('
      . json_encode(self::MENUBAR) . ").classList.contains('is-toggled');"
      . 'btn.click();',
    );
    $this->assertTrue(
      (bool) $this->getSession()->evaluateScript('window.__openedByFirstTap'),
      'The first tap did not open the menu, so the second tap measures nothing.',
    );
    $this->assertJsCondition(self::SETTLED);

    $this->assertSession()->elementNotExists('css', self::MENUBAR . '.is-toggled');
    $this->assertSame(
      'false',
      $this->getSession()->getPage()->find('css', self::HAMBURGER)
        ->getAttribute('aria-expanded'),
    );
  }

  /**
   * Case (e): a tap skipped by another component's hold leaves no ARIA drift.
   *
   * No real path reaches this today: taps arrive 500ms apart through
   * clickedHandler(), and the hamburger's only rival on the menubar is the
   * keyboard component. The hold is therefore planted directly, as the
   * keyboard component would leave it, and the debounce is passed through.
   * The hamburger must not announce aria-expanded="true" for a menu the
   * state manager kept shut.
   */
  public function testTapSkippedByAnotherHoldLeavesButtonClosed(): void {
    $this->getSession()->resizeWindow(600, 900);
    $this->drupalGet('<front>');
    $this->assertTrue(
      (bool) $this->getSession()->evaluateScript('window.innerWidth <= 992'),
      'The window is wider than the breakpoint, so the hamburger is inert.',
    );
    $this->assertNotNull(
      $this->assertSession()->waitForElement(
        'css',
        self::HAMBURGER . '[data-once~="apex-hamburger-init"]',
      ),
    );
    $this->assertJsCondition(self::SETTLED);

    $this->getSession()->executeScript(
      'Drupal.apexMenu.clickedHandler = function (callback) { callback(); };'
      . 'var menubar = document.querySelector(' . json_encode(self::MENUBAR) . ');'
      . 'Drupal.apexMenu.menuState.activeOperations.set('
      . 'menubar.id || menubar.className, '
      . "{component: 'keyboard', operation: 'close', timestamp: Date.now()});"
      . 'document.querySelector(' . json_encode(self::HAMBURGER) . ').click();',
    );

    $this->assertSession()->elementNotExists('css', self::MENUBAR . '.is-toggled');
    $this->assertSame(
      'false',
      $this->getSession()->getPage()->find('css', self::HAMBURGER)
        ->getAttribute('aria-expanded'),
      'The hamburger announced an open menu the state manager kept shut.',
    );
    $this->assertSession()->elementNotExists(
      'css',
      '#block-apex-menu-test .apex-menu__mobile .is-toggled',
    );
  }

  /**
   * Case (d), control: Escape after the hold has cleared closes the panel.
   */
  public function testEscapeAfterTheHoldCloses(): void {
    $this->openSidebarPage();
    $this->click(self::OPEN_BUTTON);
    $this->assertNotNull(
      $this->assertSession()->waitForElement('css', self::PANEL . '.is-toggled'),
    );
    $this->assertJsCondition(self::SETTLED);

    $this->pressEscape();
    $this->assertTrue(
      $this->assertSession()->waitForElementRemoved('css', self::PANEL . '.is-toggled'),
    );
  }

  /**
   * Loads the front page wide and waits for the sidebar panel to be claimed.
   */
  private function openSidebarPage(): void {
    $this->getSession()->resizeWindow(1280, 900);
    $this->drupalGet('<front>');
    $this->assertNotNull(
      $this->assertSession()->waitForElement(
        'css',
        self::PANEL . '[data-once~="apex-sidebar-init"]',
      ),
    );
    $this->assertJsCondition(self::SETTLED);
  }

  /**
   * Dispatches an Escape keydown on the document, where the panel binds it.
   */
  private function pressEscape(): void {
    $this->getSession()->executeScript(
      "document.dispatchEvent(new KeyboardEvent('keydown', "
      . "{key: 'Escape', bubbles: true}));",
    );
  }

}
