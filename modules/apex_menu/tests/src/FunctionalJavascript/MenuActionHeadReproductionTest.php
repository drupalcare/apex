<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_menu\FunctionalJavascript;

use Drupal\Tests\apex\FunctionalJavascript\ApexThemeWebDriverTestBase;
use Drupal\Tests\apex_menu\Traits\ApexMenuFixtureTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Reproduction probes for Plan B B5b against apex-menu.js as it is.
 *
 * Each case pairs a control (no fragment detach) with the same steps after an
 * Ajax-shaped detach of a fragment that holds no menu. Only a difference
 * between the two is a defect: the control proves the instrument.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_menu')]
#[RunTestsInSeparateProcesses]
final class MenuActionHeadReproductionTest extends ApexThemeWebDriverTestBase {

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
   * An Ajax-shaped detach of a fragment that holds no menu.
   */
  private const UNRELATED_DETACH = "var f = document.createElement('div');"
    . 'document.body.appendChild(f);'
    . 'Drupal.detachBehaviors(f, drupalSettings);'
    . 'f.remove();';

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->createMenuTree();
    $this->removeThemeMenuBlocks();
  }

  /**
   * Control: a submenu opened on mobile is closed when the layout goes large.
   */
  public function testLayoutChangeClosesSubmenuControl(): void {
    $this->openSubmenuOnMobile();
    $this->goLargeAndExpectSubmenuClosed('control, no detach');
  }

  /**
   * The same, after an unrelated fragment detach.
   */
  public function testLayoutChangeClosesSubmenuAfterFragmentDetach(): void {
    $this->openSubmenuOnMobile();
    $this->getSession()->executeScript(self::UNRELATED_DETACH);
    $this->goLargeAndExpectSubmenuClosed('after an unrelated fragment detach');
  }

  /**
   * Control: one click on a re-wired toggler opens its submenu (user view).
   */
  public function testToggleOpensOnceControl(): void {
    $this->openMobileHoverMenu();
    $this->clickTogglerAndExpectOpen('control, no detach');
  }

  /**
   * The same after a fragment detach and an unrelated fragment attach.
   */
  public function testToggleOpensOnceAfterDetachAndAttach(): void {
    $this->openMobileHoverMenu();
    $this->getSession()->executeScript(
      self::UNRELATED_DETACH
      . "var g = document.createElement('div');"
      . 'document.body.appendChild(g);'
      . 'Drupal.attachBehaviors(g, drupalSettings);'
      . 'g.remove();',
    );
    $this->clickTogglerAndExpectOpen('after detach and attach');
  }

  /**
   * Mechanism: the re-wire adds a second click listener to the toggler.
   */
  public function testRewireAddsNoSecondListener(): void {
    $this->openMobileHoverMenu();
    $net = (int) $this->getSession()->evaluateScript(
      '(function () {'
      . 'var t = document.querySelector(' . json_encode(self::TOGGLER) . ');'
      . 'var n = 0, add = t.addEventListener, rem = t.removeEventListener;'
      . "t.addEventListener = function (type) { if (type === 'click') { n++; } return add.apply(this, arguments); };"
      . "t.removeEventListener = function (type) { if (type === 'click') { n--; } return rem.apply(this, arguments); };"
      . self::UNRELATED_DETACH
      . "var g = document.createElement('div');"
      . 'document.body.appendChild(g);'
      . 'Drupal.attachBehaviors(g, drupalSettings);'
      . 'g.remove();'
      . 'return n;'
      . '})()',
    );
    $this->assertSame(
      0,
      $net,
      'An unrelated fragment detach then attach left the toggler with '
      . $net . ' extra click listener(s).',
    );
  }

  /**
   * Opens the mobile menu, then the first submenu, at 600px.
   */
  private function openSubmenuOnMobile(): void {
    $this->placeMenuBlock(['menu__type' => 'standard']);
    $this->getSession()->resizeWindow(600, 900);
    $this->drupalGet('<front>');
    $this->assertTrue(
      (bool) $this->getSession()->evaluateScript('window.innerWidth <= 992'),
      'The window is wider than the breakpoint.',
    );
    $this->assertNotNull(
      $this->assertSession()->waitForElement(
        'css',
        self::HAMBURGER . '[data-once~="apex-hamburger-init"]',
      ),
    );
    $this->assertJsCondition(self::SETTLED);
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
   * Opens a hover-mode menu on mobile, where the toggler is re-wired.
   */
  private function openMobileHoverMenu(): void {
    $this->placeMenuBlock([
      'menu__type' => 'standard',
      'menu__interaction_mode' => 'hover',
    ]);
    $this->getSession()->resizeWindow(600, 900);
    $this->drupalGet('<front>');
    $this->assertTrue(
      (bool) $this->getSession()->evaluateScript('window.innerWidth <= 992'),
      'The window is wider than the breakpoint.',
    );
    $this->assertNotNull(
      $this->assertSession()->waitForElement(
        'css',
        self::HAMBURGER . '[data-once~="apex-hamburger-init"]',
      ),
    );
    $this->assertJsCondition(
      'Drupal.apexMenu.eventHandlers && '
      . 'Drupal.apexMenu.eventHandlers.clickHandlers.has('
      . 'document.querySelector(' . json_encode(self::TOGGLER) . '))',
      10000,
      'The hover-mode toggler was not wired on mobile.',
    );
    $this->assertJsCondition(self::SETTLED);
  }

  /**
   * Opens the menu and clicks the toggler once; it must end up expanded.
   */
  private function clickTogglerAndExpectOpen(string $case): void {
    $this->getSession()->executeScript(
      'document.querySelector(' . json_encode(self::HAMBURGER) . ').click();',
    );
    $this->assertJsCondition(
      'document.querySelector(' . json_encode(self::MENUBAR)
      . ").classList.contains('is-toggled')",
      5000,
      'The hamburger did not open the menu.',
    );
    $this->assertJsCondition(self::SETTLED);
    // The real 500ms clickedHandler debounce is kept: it is what a user hits.
    $this->assertJsCondition(
      '(function () { var d = Drupal.apexMenu.animations.clickDelay; '
      . 'return typeof d === "number"; })()',
    );
    $this->getSession()->executeScript(
      'window.__apexWait = false; setTimeout(function () { window.__apexWait = true; }, '
      . 'Drupal.apexMenu.animations.clickDelay + 50);',
    );
    $this->assertJsCondition('window.__apexWait === true', 5000);
    $this->getSession()->executeScript(
      'document.querySelector(' . json_encode(self::TOGGLER) . ').click();',
    );
    $this->assertJsCondition(self::SETTLED);
    $this->assertJsCondition(
      'document.querySelector(' . json_encode(self::TOGGLER)
      . ").getAttribute('aria-expanded') === 'true'",
      5000,
      'One click did not leave the submenu open (' . $case . ').',
    );
  }

}
