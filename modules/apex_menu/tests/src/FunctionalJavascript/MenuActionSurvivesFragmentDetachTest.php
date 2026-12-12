<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_menu\FunctionalJavascript;

use Drupal\Tests\apex\FunctionalJavascript\ApexThemeWebDriverTestBase;
use Drupal\Tests\apex_menu\Traits\ApexMenuFixtureTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The menu keeps its page-level state through a fragment detach.
 *
 * Mobile Escape closes the menu, and is tested here as well.
 *
 * Core defaults the detach trigger to 'unload' (core/misc/drupal.js), and
 * Ajax, BigPipe and dialog close detach fragments with that default.
 * `apex-menu.js` used to treat any 'unload' as the end of the page: it
 * unregistered the 'main' component and its resize handler, replaced the
 * click-handler WeakMap and cloned every toggler in the fragment. Its attach()
 * had no once(), so each fragment attached stacked another document click
 * listener. The page-level state now ends only when the last menubar leaves.
 *
 * The behaviors are driven directly (Drupal.behaviors.apexMenuAction) where
 * the question is this behavior's own listeners, because the keyboard and
 * repositions behaviors bind their own on the same elements. The state
 * manager's registry is measured rather than a resize: the registry entry is
 * what detach() changes, and a resize depends on the window manager.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_menu')]
#[RunTestsInSeparateProcesses]
final class MenuActionSurvivesFragmentDetachTest extends ApexThemeWebDriverTestBase {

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
   * The menubar the behavior claims.
   */
  private const MENUBAR = self::NAV . ' .apex-menu__inner .apex-menu__menubar';

  /**
   * A first-level toggler, which the behavior binds a click listener on.
   */
  private const TOGGLER = self::MENUBAR . ' > li.apex-menu__item--has-children > button.apex-menu__toggler';

  /**
   * The hamburger button of the mobile layout.
   */
  private const HAMBURGER = self::NAV . ' .apex-menu__mobile button';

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
    // One menu on the page, so "the last one out" is this block's.
    $this->removeThemeMenuBlocks();
  }

  /**
   * A detach of an unrelated fragment keeps the menu's page-level state.
   */
  public function testUnrelatedFragmentDetachKeepsPageLevelState(): void {
    $this->placeMenuBlock(['menu__type' => 'standard']);
    $this->openDesktopPage();

    $this->getSession()->executeScript(<<<'JS'
      var fragment = document.createElement('div');
      document.body.appendChild(fragment);
      Drupal.detachBehaviors(fragment, drupalSettings);
      fragment.remove();
    JS);

    $this->assertTrue(
      (bool) $this->getSession()->evaluateScript(
        "Drupal.apexMenu.menuState.resizeHandlers.has('main') "
        . "&& Drupal.apexMenu.menuState.activeComponents.has('main')",
      ),
      'An Ajax-shaped detach of a fragment holding no menu unregistered the '
      . "'main' component and its resize handler.",
    );
    $this->assertTrue(
      (bool) $this->getSession()->evaluateScript(
        'Drupal.apexMenu.eventHandlers.clickHandlers.has(document.querySelector('
        . json_encode(self::TOGGLER) . '))',
      ),
      'An Ajax-shaped detach of a fragment holding no menu lost the record of '
      . "the toggler's click listener, so a layout change would bind it twice.",
    );

    // The toggler still opens its submenu.
    $this->getSession()->executeScript(
      'document.querySelector(' . json_encode(self::TOGGLER) . ').click();',
    );
    $this->assertJsCondition(
      'document.querySelector(' . json_encode(self::TOGGLER)
      . ").getAttribute('aria-expanded') === 'true'",
      5000,
      'The toggler no longer opens its submenu after the fragment detach.',
    );
  }

  /**
   * Attaching a fragment that holds no menubar binds nothing for the page.
   *
   * Before, every attach() of a new context added another document click
   * listener and re-ran the whole initialization.
   */
  public function testFragmentAttachBindsNothingPageLevel(): void {
    $this->placeMenuBlock(['menu__type' => 'standard']);
    $this->openDesktopPage();

    $added = (int) $this->getSession()->evaluateScript(
      '(function () {'
      . 'var added = 0;'
      . 'var original = document.addEventListener;'
      . "document.addEventListener = function (type) { if (type === 'click') { added++; } return original.apply(this, arguments); };"
      . "var fragment = document.createElement('div');"
      . 'document.body.appendChild(fragment);'
      . 'Drupal.behaviors.apexMenuAction.attach(fragment, drupalSettings);'
      . 'Drupal.behaviors.apexMenuAction.attach(fragment, drupalSettings);'
      . 'document.addEventListener = original;'
      . 'fragment.remove();'
      . 'return added;'
      . '})()',
    );

    $this->assertSame(
      0,
      $added,
      'Attaching a fragment that holds no menubar added a document click '
      . 'listener; each fragment would stack another.',
    );
  }

  /**
   * Control: a detach holding the only menubar ends the page-level state.
   */
  public function testDetachHoldingTheMenubarEndsPageLevelState(): void {
    $this->placeMenuBlock(['menu__type' => 'standard']);
    $this->openDesktopPage();

    $removed = (int) $this->getSession()->evaluateScript(
      '(function () {'
      . 'var removed = 0;'
      . 'var original = document.removeEventListener;'
      . "document.removeEventListener = function (type) { if (type === 'click') { removed++; } return original.apply(this, arguments); };"
      . 'Drupal.behaviors.apexMenuAction.detach(document.querySelector('
      . json_encode(self::NAV) . "), drupalSettings, 'unload');"
      . 'document.removeEventListener = original;'
      . 'return removed;'
      . '})()',
    );

    $this->assertSame(
      1,
      $removed,
      'Detaching the context holding the only menubar did not remove the '
      . 'document click listener exactly once.',
    );
    $this->assertFalse(
      (bool) $this->getSession()->evaluateScript(
        "Drupal.apexMenu.menuState.resizeHandlers.has('main') "
        . "|| Drupal.apexMenu.menuState.activeComponents.has('main')",
      ),
      "Detaching the only menubar left the 'main' component registered.",
    );
    $this->assertFalse(
      (bool) $this->getSession()->evaluateScript(
        'document.querySelector(' . json_encode(self::MENUBAR)
        . ").matches('[data-once~=\"apex-menu-action\"]')",
      ),
      'The released menubar kept its once() mark, so a re-attach skips it.',
    );
  }

  /**
   * A release then a re-attach leaves one click listener per element.
   *
   * The toggler's and the menubar's own add/removeEventListener are counted
   * from before the detach: the release must remove the listener attach()
   * added and the re-attach must add exactly one back, or every click runs
   * twice. The toggler must also stay the same element: a release used to
   * replace it with a clone, dropping every other behavior's listener.
   */
  public function testReattachRestoresOneListenerEach(): void {
    $this->placeMenuBlock(['menu__type' => 'standard']);
    $this->openDesktopPage();

    $result = $this->getSession()->evaluateScript(
      '(function () {'
      . 'var toggler = document.querySelector(' . json_encode(self::TOGGLER) . ');'
      . 'var bar = document.querySelector(' . json_encode(self::MENUBAR) . ');'
      . 'var counts = {toggler: {added: 0, removed: 0}, bar: {added: 0, removed: 0}};'
      . 'function count(el, key) {'
      . 'var add = el.addEventListener, remove = el.removeEventListener;'
      . "el.addEventListener = function (type) { if (type === 'click') { counts[key].added++; } return add.apply(this, arguments); };"
      . "el.removeEventListener = function (type) { if (type === 'click') { counts[key].removed++; } return remove.apply(this, arguments); };"
      . '}'
      . "count(toggler, 'toggler'); count(bar, 'bar');"
      . 'var nav = document.querySelector(' . json_encode(self::NAV) . ');'
      . "Drupal.behaviors.apexMenuAction.detach(nav, drupalSettings, 'unload');"
      . 'Drupal.behaviors.apexMenuAction.attach(nav, drupalSettings);'
      . 'counts.sameToggler = toggler === document.querySelector(' . json_encode(self::TOGGLER) . ');'
      . 'return counts;'
      . '})()',
    );

    // WebDriver does not keep a JS object's key order (ChromeDriver returned
    // the keys sorted), so sort both sides; the values stay strictly compared.
    $expected = [
      'toggler' => ['added' => 1, 'removed' => 1],
      'bar' => ['added' => 1, 'removed' => 1],
      'sameToggler' => TRUE,
    ];
    ksort($expected);
    $this->assertIsArray($result);
    ksort($result);
    $this->assertSame(
      $expected,
      $result,
      'A release then a re-attach must remove the old click listeners, add '
      . 'exactly one new one each, and leave the toggler element in place.',
    );
    $this->assertTrue(
      (bool) $this->getSession()->evaluateScript(
        "Drupal.apexMenu.menuState.resizeHandlers.has('main') "
        . "&& Drupal.apexMenu.menuState.activeComponents.has('main')",
      ),
      'The re-attached menubar did not register its component again.',
    );
  }

  /**
   * A release then a re-attach binds a hover item once.
   *
   * Hover items carry anonymous listeners, so the release ends them through
   * one abort signal and removes the tracking mark; before, the mark went and
   * the listeners stayed, and the re-attach bound a second set. The listeners
   * are counted by what they do: one mouseenter must open the item once.
   */
  public function testHoverReattachBindsEachItemOnce(): void {
    $this->placeMenuBlock([
      'menu__type' => 'standard',
      'menu__interaction_mode' => 'hover',
    ]);
    $this->getSession()->resizeWindow(1280, 900);
    $this->drupalGet('<front>');
    $item = self::MENUBAR . ' > li.apex-menu__item--has-children';
    $this->assertNotNull(
      $this->assertSession()->waitForElement(
        'css',
        $item . '[data-hover-added]',
      ),
      'The behavior must wire the hover item before anything is detached.',
    );

    $opened = (int) $this->getSession()->evaluateScript(
      '(function () {'
      . 'var item = document.querySelector(' . json_encode($item) . ');'
      . 'var opened = 0;'
      . 'var ms = Drupal.apexMenu.menuState, original = ms.setExpanded;'
      . "ms.setExpanded = function (el, expanded, component) { if (component === 'main' && expanded === true) { opened++; } return original.apply(this, arguments); };"
      . 'var nav = document.querySelector(' . json_encode(self::NAV) . ');'
      . "Drupal.behaviors.apexMenuAction.detach(nav, drupalSettings, 'unload');"
      . 'Drupal.behaviors.apexMenuAction.attach(nav, drupalSettings);'
      . "item.dispatchEvent(new MouseEvent('mouseenter'));"
      . 'ms.setExpanded = original;'
      . 'return opened;'
      . '})()',
    );

    $this->assertSame(
      1,
      $opened,
      'After a release and a re-attach one mouseenter opened the hover item '
      . 'more than once: the first set of listeners was never ended.',
    );
  }

  /**
   * Escape closes the open mobile menu and returns focus to the hamburger.
   */
  public function testEscapeClosesTheMobileMenu(): void {
    $this->placeMenuBlock(['menu__type' => 'standard']);
    $this->openMobilePageWithMenuOpen();

    // Focus inside the menu, where the keyboard user is after opening it.
    $this->assertJsCondition(
      '(function () { var l = document.querySelector('
      . json_encode(self::MENUBAR . ' > li > a')
      . '); l.focus(); return document.activeElement === l; })()',
      5000,
      'A link inside the opened menu could not take focus.',
    );
    $this->pressEscape();

    $this->assertJsCondition(
      '!document.querySelector(' . json_encode(self::MENUBAR)
      . ").classList.contains('is-toggled')",
      5000,
      'Escape did not close the open mobile menu.',
    );
    $this->assertJsCondition(self::SETTLED);
    $this->assertSame(
      'false',
      $this->getSession()->evaluateScript(
        'document.querySelector(' . json_encode(self::HAMBURGER)
        . ").getAttribute('aria-expanded')",
      ),
      'The hamburger still reports the menu as expanded after Escape.',
    );
    $this->assertTrue(
      (bool) $this->getSession()->evaluateScript(
        'document.activeElement === document.querySelector('
        . json_encode(self::HAMBURGER) . ')',
      ),
      'Escape did not return focus to the hamburger.',
    );
  }

  /**
   * Escape inside an open submenu closes the submenu and leaves the menu.
   */
  public function testEscapeInASubmenuClosesOnlyTheSubmenu(): void {
    $this->placeMenuBlock(['menu__type' => 'standard']);
    $this->openMobilePageWithMenuOpen();

    $submenu = self::MENUBAR . ' > li.apex-menu__item--has-children > ul.apex-menu__submenu';
    $this->getSession()->executeScript(
      '(function () {'
      . 'var toggler = document.querySelector(' . json_encode(self::TOGGLER) . ');'
      . 'Drupal.apexMenu.menuOperations.openSubMenu(toggler, '
      . 'document.querySelector(' . json_encode($submenu) . '));'
      . '})()',
    );
    $this->assertJsCondition(
      'document.querySelector(' . json_encode($submenu)
      . ").classList.contains('is-toggled')",
      5000,
      'The submenu did not open.',
    );
    $this->assertJsCondition(
      '(function () { var l = document.querySelector('
      . json_encode($submenu . ' a')
      . '); l.focus(); return document.activeElement === l; })()',
      5000,
      'A link inside the opened submenu could not take focus.',
    );
    $this->pressEscape();

    $this->assertJsCondition(
      '!document.querySelector(' . json_encode($submenu)
      . ").classList.contains('is-toggled')",
      5000,
      'Escape did not close the open submenu.',
    );
    $this->assertTrue(
      (bool) $this->getSession()->evaluateScript(
        'document.querySelector(' . json_encode(self::MENUBAR)
        . ").classList.contains('is-toggled')"
        . ' && document.activeElement === document.querySelector('
        . json_encode(self::TOGGLER) . ')',
      ),
      'Escape inside a submenu closed the whole menu, or did not return '
      . 'focus to the submenu toggler.',
    );
  }

  /**
   * A release then a re-attach of the hamburger keeps Escape working.
   *
   * The Escape listener lives on the document, bound while a hamburger is
   * wired and removed with the last one. A re-attach must bind it again.
   */
  public function testEscapeSurvivesReleaseAndReattach(): void {
    $this->placeMenuBlock(['menu__type' => 'standard']);
    $this->openMobilePageWithMenuOpen();

    $this->getSession()->executeScript(
      "var wrapper = document.querySelector('" . self::NAV . " .apex-menu__mobile');"
      . 'Drupal.detachBehaviors(wrapper, drupalSettings);'
      . 'Drupal.attachBehaviors(wrapper, drupalSettings);',
    );
    $this->assertNotNull(
      $this->assertSession()->waitForElement(
        'css',
        self::HAMBURGER . '[data-once~="apex-hamburger-init"]',
      ),
      'The hamburger was not claimed again.',
    );
    $this->pressEscape();

    $this->assertJsCondition(
      '!document.querySelector(' . json_encode(self::MENUBAR)
      . ").classList.contains('is-toggled')",
      5000,
      'Escape no longer closes the menu after the hamburger was re-attached.',
    );
  }

  /**
   * Loads the front page at desktop width and waits for the toggler binding.
   */
  private function openDesktopPage(): void {
    $this->getSession()->resizeWindow(1280, 900);
    $this->drupalGet('<front>');
    $this->assertTrue(
      (bool) $this->getSession()->evaluateScript('window.innerWidth >= 1200'),
      'The window is narrower than the desktop layout this test needs.',
    );
    $this->assertJsCondition(
      'document.querySelector(' . json_encode(self::TOGGLER) . ') !== null '
      . '&& Drupal.apexMenu.eventHandlers '
      . '&& Drupal.apexMenu.eventHandlers.clickHandlers.has('
      . 'document.querySelector(' . json_encode(self::TOGGLER) . '))',
      10000,
      'The behavior must bind the toggler before anything is detached.',
    );
  }

  /**
   * Loads the page at mobile width and opens the menu with the hamburger.
   */
  private function openMobilePageWithMenuOpen(): void {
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
      'The behavior must claim the hamburger before it is clicked.',
    );
    $this->assertJsCondition(self::SETTLED);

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
  }

  /**
   * Sends an Escape keydown to whatever has focus.
   *
   * `bubbles: true` so it reaches the document as a real key press does.
   */
  private function pressEscape(): void {
    $this->getSession()->executeScript(
      'document.activeElement.dispatchEvent(new KeyboardEvent("keydown", '
      . '{key: "Escape", bubbles: true, cancelable: true}));',
    );
  }

}
