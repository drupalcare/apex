<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_menu\FunctionalJavascript;

use Drupal\Tests\apex\FunctionalJavascript\ApexThemeWebDriverTestBase;
use Drupal\Tests\apex_menu\Traits\ApexMenuFixtureTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The menu state manager keeps its resize handling through a bfcache restore.
 *
 * `apex-menu-state-manager.js` used to call cleanup() on `beforeunload` and
 * on every `pagehide`, including the one that puts a page into the
 * back/forward cache (`persisted: true`). cleanup() disconnected the
 * ResizeObserver and cleared every registered resize handler, and only
 * attach() adds them back; behaviors do not re-run on a bfcache restore. So a
 * visitor who went Back got menus that no longer reset on a breakpoint
 * change. The teardown is deleted (PLAN-SWEEP-B.md, SB2).
 *
 * Each case runs the same steps twice: a control with no event pair, and the
 * case after a synthetic persisted pagehide + pageshow pair. Only a
 * difference between the two is a defect: the control proves that the
 * resize and the assertion work.
 *
 * The pair is dispatched right after load, BEFORE the menu is opened. That
 * is the visitor's order (go Back, then use the menu), and it keeps the
 * existing persisted-pageshow handler in `apex-menu-mobile.js`, which closes
 * an open menu on restore, from closing the menu this test opened.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_menu')]
#[RunTestsInSeparateProcesses]
final class MenuStateSurvivesBfcacheTest extends ApexThemeWebDriverTestBase {

  use ApexMenuFixtureTrait;

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex_menu', 'menu_link_content'];

  /**
   * The menu block wrapper.
   */
  private const NAV = '#block-apex-menu-test';

  /**
   * The menubar.
   */
  private const MENUBAR = self::NAV . ' .apex-menu__inner .apex-menu__menubar';

  /**
   * A first-level toggler.
   */
  private const TOGGLER = self::MENUBAR . ' > li.apex-menu__item--has-children > button.apex-menu__toggler';

  /**
   * The hamburger button.
   */
  private const HAMBURGER = self::NAV . ' .apex-menu__mobile button';

  /**
   * True once no operation holds any menu.
   */
  private const SETTLED = 'Drupal.apexMenu.menuState.activeOperations.size === 0';

  /**
   * What the browser fires when a page goes into, then out of, the bfcache.
   */
  private const BFCACHE_ROUND_TRIP = "window.dispatchEvent(new PageTransitionEvent('pagehide', {persisted: true}));"
    . "window.dispatchEvent(new PageTransitionEvent('pageshow', {persisted: true}));";

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->createMenuTree();
    $this->removeThemeMenuBlocks();
    $this->placeMenuBlock(['menu__type' => 'standard']);
  }

  /**
   * The registry and the observer survive a persisted pagehide + pageshow.
   */
  public function testRegistrySurvivesBfcacheRoundTrip(): void {
    $this->openPageAt(1280);
    $before = $this->registry();
    $this->assertGreaterThan(
      0,
      $before['handlers'],
      'No resize handler was registered on load, so nothing below measures '
      . 'a teardown.',
    );
    $this->assertTrue($before['observer'], 'No ResizeObserver on load.');

    $this->getSession()->executeScript(self::BFCACHE_ROUND_TRIP);

    $this->assertSame(
      $before,
      $this->registry(),
      'A bfcache round trip cleared the resize registry or disconnected the '
      . 'ResizeObserver, and nothing rebuilds them on restore.',
    );
  }

  /**
   * Control: a submenu opened on mobile closes when the layout goes large.
   */
  public function testSubmenuResetsOnLayoutChangeControl(): void {
    $this->openPageAt(600);
    $this->openSubmenu();
    $this->goLargeAndExpectSubmenuClosed('control, no round trip');
  }

  /**
   * The same after a bfcache round trip.
   */
  public function testSubmenuResetsOnLayoutChangeAfterBfcacheRestore(): void {
    $this->openPageAt(600);
    $this->getSession()->executeScript(self::BFCACHE_ROUND_TRIP);
    $this->openSubmenu();
    $this->goLargeAndExpectSubmenuClosed('after a bfcache round trip');
  }

  /**
   * Control: the hamburger joins the tab order when the layout goes small.
   */
  public function testHamburgerTabindexFollowsLayoutControl(): void {
    $this->openPageAt(1280);
    $this->goSmallAndExpectHamburgerFocusable('control, no round trip');
  }

  /**
   * The same after a bfcache round trip.
   *
   * Only the mobile resize handler sets the hamburger's tabindex for the
   * width (apex-menu-mobile.js updateHamburgerTabindex()). Without it a
   * keyboard user on a narrow screen cannot reach the menu after going Back.
   */
  public function testHamburgerTabindexFollowsLayoutAfterBfcacheRestore(): void {
    $this->openPageAt(1280);
    $this->getSession()->executeScript(self::BFCACHE_ROUND_TRIP);
    $this->goSmallAndExpectHamburgerFocusable('after a bfcache round trip');
  }

  /**
   * Loads the front page at a width and waits for the menu behaviors.
   */
  private function openPageAt(int $width): void {
    $this->getSession()->resizeWindow($width, 900);
    $this->drupalGet('<front>');
    $this->assertSame(
      $width <= 992,
      (bool) $this->getSession()->evaluateScript('window.innerWidth <= 992'),
      'The window is on the wrong side of the breakpoint.',
    );
    $this->assertNotNull(
      $this->assertSession()->waitForElement(
        'css',
        self::HAMBURGER . '[data-once~="apex-hamburger-init"]',
      ),
      'The behavior did not claim the hamburger.',
    );
    $this->assertJsCondition(self::SETTLED);
  }

  /**
   * Opens the mobile menu, then the first submenu.
   */
  private function openSubmenu(): void {
    $this->getSession()->executeScript(
      'Drupal.apexMenu.clickedHandler = function (cb) { cb(); };'
      . 'document.querySelector(' . json_encode(self::HAMBURGER) . ').click();',
    );
    $this->assertJsCondition(
      'document.querySelector(' . json_encode(self::MENUBAR)
      . ").classList.contains('is-toggled')",
      5000,
      'The hamburger did not open the menu.',
    );
    $this->assertJsCondition(self::SETTLED);
    $this->getSession()->executeScript(
      'document.querySelector(' . json_encode(self::TOGGLER) . ').click();',
    );
    $this->assertJsCondition(
      'document.querySelector(' . json_encode(self::TOGGLER)
      . ").getAttribute('aria-expanded') === 'true'",
      5000,
      'The toggler did not open its submenu on mobile.',
    );
    $this->assertJsCondition(self::SETTLED);
  }

  /**
   * Resizes to 1280px and expects the open submenu to be reset.
   */
  private function goLargeAndExpectSubmenuClosed(string $case): void {
    $this->getSession()->resizeWindow(1280, 900);
    $this->assertJsCondition(
      'window.innerWidth > 992',
      5000,
      'The window did not grow past the breakpoint.',
    );
    $this->assertJsCondition(
      'document.querySelector(' . json_encode(self::TOGGLER)
      . ").getAttribute('aria-expanded') === 'false'",
      5000,
      'Going from mobile to desktop left the submenu opened on mobile '
      . 'expanded (' . $case . ').',
    );
  }

  /**
   * Resizes to 600px and expects the hamburger in the tab order.
   */
  private function goSmallAndExpectHamburgerFocusable(string $case): void {
    $tabindex = 'document.querySelector(' . json_encode(self::HAMBURGER)
      . ").getAttribute('tabindex')";
    $this->assertSame(
      '-1',
      $this->getSession()->evaluateScript($tabindex),
      'On desktop the hidden hamburger must be out of the tab order.',
    );
    $this->getSession()->resizeWindow(600, 900);
    $this->assertJsCondition(
      'window.innerWidth <= 992',
      5000,
      'The window did not shrink past the breakpoint.',
    );
    $this->assertJsCondition(
      $tabindex . " === '0'",
      5000,
      'Going from desktop to mobile left the hamburger out of the tab order ('
      . $case . ').',
    );
  }

  /**
   * Reads the state manager's resize registry.
   *
   * @return array{handlers: int, observer: bool}
   *   The registered handler count and whether the observer exists.
   */
  private function registry(): array {
    return [
      'handlers' => (int) $this->getSession()->evaluateScript(
        'Drupal.apexMenu.menuState.resizeHandlers.size',
      ),
      'observer' => (bool) $this->getSession()->evaluateScript(
        'Drupal.apexMenu.menuState.resizeObserver !== null',
      ),
    ];
  }

}
