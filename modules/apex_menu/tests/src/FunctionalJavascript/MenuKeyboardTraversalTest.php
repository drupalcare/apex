<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_menu\FunctionalJavascript;

use Drupal\Tests\apex\FunctionalJavascript\ApexThemeWebDriverTestBase;
use Drupal\Tests\apex_menu\Traits\ApexMenuFixtureTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Keyboard navigation of a menu: the W3C APG disclosure navigation.
 *
 * Every visible top-level link and button is a Tab stop, and the optional
 * keys of the APG example "Disclosure Navigation Menu with Top-Level Links"
 * supplement Tab: Down/Right next, Up/Left previous, Home/End first/last,
 * no wrapping, and Down on an expanded button enters its dropdown. They live
 * in `js/keyboard/apex-menu-keyboard.js`, which every menu attaches.
 *
 * `tabindex` is a browser concept read after layout and the keys need a key
 * event, so no other tier sees any of this. A dispatched KeyboardEvent is
 * honest here: the handler is a delegated keydown listener on the <nav> that
 * branches only on `event.key`. The first test asserts the tab order with no
 * synthetic events at all.
 *
 * @see https://www.w3.org/WAI/ARIA/apg/patterns/disclosure/examples/disclosure-navigation-hybrid/
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_menu')]
#[RunTestsInSeparateProcesses]
final class MenuKeyboardTraversalTest extends ApexThemeWebDriverTestBase {

  use ApexMenuFixtureTrait;

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex_menu', 'menu_link_content'];

  /**
   * The top-level links and buttons of the placed menu.
   */
  private const TOP_ITEMS = '#block-apex-menu-test .apex-menu__inner > ul > li > a, '
    . '#block-apex-menu-test .apex-menu__inner > ul > li > button';

  /**
   * The "Level one" toggler.
   */
  private const TOGGLER_ONE = '#block-apex-menu-test .apex-menu__inner > ul > li > button.apex-menu__toggler';

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->createMenuTree();
    $this->placeMenuBlock();
  }

  /**
   * Every top-level item is a Tab stop; nothing is taken out of the order.
   *
   * No synthetic events: this is the state the browser uses when the visitor
   * presses Tab. A disclosure navigation has no roving tabindex, so a
   * tabindex="-1" on a visible item would make it unreachable by Tab.
   */
  public function testEveryTopLevelItemIsInTheTabOrder(): void {
    $this->openMenu();

    $this->assertGreaterThan(
      1,
      (int) $this->getSession()->evaluateScript(
        'document.querySelectorAll(' . json_encode(self::TOP_ITEMS) . ').length',
      ),
      'The fixture must render more than one top-level item.',
    );
    $this->assertSame(
      0,
      (int) $this->getSession()->evaluateScript(
        '[...document.querySelectorAll(' . json_encode(self::TOP_ITEMS) . ')]'
        . '.filter(el => el.getAttribute("tabindex") === "-1").length',
      ),
      'A top-level item carries tabindex="-1": Tab cannot reach it.',
    );
  }

  /**
   * Right/Left move along the top level, Home/End jump, and nothing wraps.
   */
  public function testArrowKeysMoveAlongTheTopLevelWithoutWrapping(): void {
    $this->openMenu();
    $last = $this->topItemCount() - 1;

    $this->assertSame(0, $this->focusItemIndex(0), 'Starting state: the first item is focused.');

    $this->pressKey('ArrowRight');
    $this->assertSame(1, $this->activeItemIndex(), 'ArrowRight moves to the next item.');
    $this->pressKey('ArrowLeft');
    $this->assertSame(0, $this->activeItemIndex(), 'ArrowLeft moves back.');
    $this->pressKey('ArrowLeft');
    $this->assertSame(0, $this->activeItemIndex(), 'ArrowLeft on the first item does not wrap.');

    $this->pressKey('End');
    $this->assertSame($last, $this->activeItemIndex(), 'End moves to the last item.');
    $this->pressKey('ArrowRight');
    $this->assertSame($last, $this->activeItemIndex(), 'ArrowRight on the last item does not wrap.');
    $this->pressKey('Home');
    $this->assertSame(0, $this->activeItemIndex(), 'Home moves to the first item.');
  }

  /**
   * ArrowDown on an expanded button moves into its dropdown, and stays there.
   */
  public function testArrowDownEntersAnOpenDropdown(): void {
    $this->openMenu();

    $this->getSession()->getPage()->find('css', self::TOGGLER_ONE)->click();
    $this->assertJsCondition(
      'document.querySelector(' . json_encode(self::TOGGLER_ONE) . ').getAttribute("aria-expanded") === "true"',
      5000,
      'A click did not open the dropdown; the assertions below prove nothing.',
    );
    $this->getSession()->executeScript('document.querySelector(' . json_encode(self::TOGGLER_ONE) . ').focus();');

    $this->pressKey('ArrowDown');
    $this->assertSame(
      'Level two',
      $this->activeText(),
      'ArrowDown on the expanded button moves to the first link of its dropdown.',
    );
    $this->pressKey('ArrowUp');
    $this->assertSame(
      'Level two',
      $this->activeText(),
      'ArrowUp on the first link of the dropdown does not wrap.',
    );
  }

  /**
   * Under RTL, ArrowRight and ArrowLeft are mirrored to match reading order.
   *
   * `apex-menu-keyboard.js` reads the computed `direction` of the <nav>, so
   * setting `<html dir="rtl">` exercises the runtime check.
   */
  public function testArrowKeysAreMirroredInRtl(): void {
    $this->openMenu();
    $this->getSession()->executeScript(
      "document.documentElement.setAttribute('dir', 'rtl');",
    );

    $this->assertSame(0, $this->focusItemIndex(0), 'Starting state: the first item is focused.');
    $this->pressKey('ArrowLeft');
    $this->assertSame(1, $this->activeItemIndex(), 'RTL ArrowLeft moves forward.');
    $this->pressKey('ArrowRight');
    $this->assertSame(0, $this->activeItemIndex(), 'RTL ArrowRight moves back.');
  }

  /**
   * Detach("unload") releases the menu, and the key handler stops responding.
   *
   * A listener left bound is invisible until it fires on a replaced menu.
   */
  public function testDetachOnUnloadStopsTheKeyHandlers(): void {
    $this->openMenu();

    // Prove the key works first, or the post-detach assertion is consistent
    // with it never having worked.
    $this->focusItemIndex(0);
    $this->pressKey('ArrowRight');
    $this->assertSame(1, $this->activeItemIndex(), 'The arrow key works before detach.');

    $this->getSession()->executeScript(
      "Drupal.detachBehaviors(document.body, drupalSettings, 'unload');",
    );

    $this->focusItemIndex(0);
    $this->pressKey('ArrowRight');
    $this->getSession()->wait(500);

    $this->assertSame(
      0,
      $this->activeItemIndex(),
      'After detach("unload") the arrow key must do nothing.',
    );
  }

  /**
   * Loads the front page and waits for the keyboard behavior to attach.
   */
  private function openMenu(): void {
    $this->drupalGet('<front>');
    $this->assertSession()->waitForElement(
      'css',
      '#block-apex-menu-test[data-once~="apex-menu-keyboard"]',
    );
  }

  /**
   * The number of top-level items.
   *
   * @return int
   *   The count.
   */
  private function topItemCount(): int {
    return (int) $this->getSession()->evaluateScript(
      'document.querySelectorAll(' . json_encode(self::TOP_ITEMS) . ').length',
    );
  }

  /**
   * Focuses one top-level item and returns the index that ended up focused.
   *
   * @param int $index
   *   Zero-based index among the top-level items.
   *
   * @return int
   *   The index of the focused item, or -1 if focus is elsewhere.
   */
  private function focusItemIndex(int $index): int {
    $this->getSession()->executeScript(
      'document.querySelectorAll(' . json_encode(self::TOP_ITEMS) . ')['
      . $index . '].focus();',
    );

    return $this->activeItemIndex();
  }

  /**
   * The index of the currently focused top-level item, or -1.
   *
   * @return int
   *   Zero-based index, or -1 when focus is not on a top-level item.
   */
  private function activeItemIndex(): int {
    return (int) $this->getSession()->evaluateScript(
      '[...document.querySelectorAll(' . json_encode(self::TOP_ITEMS) . ')]'
      . '.indexOf(document.activeElement)',
    );
  }

  /**
   * The trimmed text of the focused element.
   *
   * @return string
   *   The text.
   */
  private function activeText(): string {
    return (string) $this->getSession()->evaluateScript(
      'document.activeElement.textContent.trim()',
    );
  }

  /**
   * Sends a keydown for one named key to whatever currently has focus.
   *
   * `bubbles: true` so the delegated listener on the <nav> receives it;
   * `cancelable: true` because the handler calls `preventDefault()`.
   *
   * @param string $key
   *   A `KeyboardEvent.key` value, e.g. `ArrowRight`.
   */
  private function pressKey(string $key): void {
    $this->getSession()->executeScript(
      'document.activeElement.dispatchEvent(new KeyboardEvent("keydown", {'
      . 'key: ' . json_encode($key) . ', bubbles: true, cancelable: true}));',
    );
  }

}
