<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_menu\FunctionalJavascript;

use Drupal\Tests\apex\FunctionalJavascript\ApexThemeWebDriverTestBase;
use Drupal\Tests\apex_menu\Traits\ApexMenuFixtureTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Hover opens a branch, and pointer and focus hold it open together.
 *
 * `MenuKeyboardTraversalTest` covers the keyboard half (tab stop, arrow
 * traversal, `detach()`); this covers hover.
 *
 * The invariant is the `||` in `syncState()` (`apex-menu.js:645`):
 *
 * ```
 * if ((pointerInside || focusInside) && !dismissed) { openItem(); }
 * ```
 *
 * Pointer and keyboard are two independent holds on the same branch; one
 * input must not close a branch the other still holds (tab into a submenu,
 * let the mouse drift off the parent, and the submenu must stay). Collapsing
 * the `||` into a single `isOpen` flag breaks exactly this and is invisible to
 * a test that only hovers.
 *
 * The closed state at rest is the control: without it every assertion would
 * pass on a menu whose submenus are permanently open.
 *
 * Dispatched mouse events are honest here: the handlers are bound directly to
 * each item (`apex-menu.js:644` and `:653`) and branch only on event type. A
 * dispatch cannot prove the browser would deliver the event; that is CSS
 * hit-testing, not this module's logic.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_menu')]
#[RunTestsInSeparateProcesses]
final class MenuHoverIntentTest extends ApexThemeWebDriverTestBase {

  use ApexMenuFixtureTrait;

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex_menu', 'menu_link_content'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->createMenuTree();
    // Hover is off by default (`menu__interaction_mode` is 'click');
    // `addHoverFunctionality()` needs the `.apex-menu--mode-hover` class.
    $this->placeMenuBlock(['menu__interaction_mode' => 'hover']);
  }

  /**
   * The pointer opens a branch and closes it again.
   */
  public function testHoverOpensAndLeavingCloses(): void {
    $this->openMenuPage();

    // Control: closed at rest, or a permanently-open submenu satisfies all.
    $this->assertFalse($this->isOpen(), 'The submenu was already open at rest.');

    $this->dispatchOnParent('mouseenter');
    $this->assertJsCondition($this->openExpression(), 5000, 'Hover did not open the branch.');

    $this->dispatchOnParent('mouseleave');
    $this->assertJsCondition(
      '!(' . $this->openExpression() . ')',
      5000,
      'Leaving with the pointer did not close the branch, so a submenu stays '
      . 'open over the page after the mouse has gone.',
    );
  }

  /**
   * The pointer leaving does NOT close a branch that still holds focus.
   *
   * This is the `||` in `syncState()`; it fails if that becomes a single
   * open/closed flag.
   */
  public function testLeavingWithFocusInsideKeepsItOpen(): void {
    $this->openMenuPage();
    $this->assertFalse($this->isOpen(), 'The submenu was already open at rest.');

    // Both holds on: the pointer is over the item and focus is inside it.
    $this->dispatchOnParent('mouseenter');
    $this->dispatchOnParent('focusin');
    $this->assertJsCondition($this->openExpression(), 5000, 'Neither hold opened it.');

    // Release ONLY the pointer.
    $this->dispatchOnParent('mouseleave');
    $this->getSession()->wait(600);

    $this->assertTrue(
      $this->isOpen(),
      'The branch closed when the pointer left, even though focus was still '
      . 'inside it. A keyboard user who tabs into a submenu and lets the '
      . 'mouse drift off the parent would lose the menu they are typing in. '
      . 'syncState() opens on `pointerInside || focusInside`; this fails if '
      . 'that becomes a single flag.',
    );
  }

  /**
   * Loads the page and waits for the hover wiring to be in place.
   */
  private function openMenuPage(): void {
    $this->drupalGet('<front>');

    $this->assertSession()->elementExists('css', '.apex-menu--mode-hover');

    // The hover path stands down below the block's breakpoint, where the click
    // path owns the accordion; a narrower window would pass vacuously.
    $wide = $this->getSession()->evaluateScript('window.innerWidth >= 1024');
    $this->assertTrue(
      (bool) $wide,
      'The test window is narrower than the menu breakpoint, so hover is '
      . 'switched off by design and nothing below measures anything.',
    );

    // A JS condition rather than waitForElement(): Mink's CSS-to-XPath
    // translator cannot parse `:has()` and throws before the browser sees it.
    $this->assertJsCondition(
      'document.querySelector(' . json_encode($this->parentSelector()) . ') !== null',
      5000,
      'No parent menu item with a submenu was rendered, so there is no '
      . 'branch to hover.',
    );
  }

  /**
   * The first top-level item that actually has a submenu.
   *
   * @return string
   *   A CSS selector.
   */
  private function parentSelector(): string {
    return '.apex-menu--mode-hover li:has(> ul), '
      . '.apex-menu--mode-hover li.apex-menu__item--has-children';
  }

  /**
   * A JS expression that is true while the branch is open.
   *
   * @return string
   *   The expression.
   */
  private function openExpression(): string {
    return '(function () {'
      . 'var item = document.querySelector(' . json_encode($this->parentSelector()) . ');'
      . 'if (!item) { return false; }'
      . 'var sub = item.querySelector("ul");'
      . 'return !!sub && sub.classList.contains("is-toggled");'
      . '})()';
  }

  /**
   * Whether the branch is open right now.
   *
   * @return bool
   *   TRUE when open.
   */
  private function isOpen(): bool {
    return (bool) $this->getSession()->evaluateScript($this->openExpression());
  }

  /**
   * Fires one event on the parent item the handlers are bound to.
   *
   * `mouseenter` and `mouseleave` do not bubble, and the listeners are bound
   * to the item itself, so the event is dispatched there rather than on a
   * descendant.
   *
   * @param string $type
   *   The event type.
   */
  private function dispatchOnParent(string $type): void {
    $this->getSession()->executeScript(
      'document.querySelector(' . json_encode($this->parentSelector()) . ')'
      . '.dispatchEvent(new MouseEvent(' . json_encode($type)
      . ', { bubbles: false, cancelable: true }));',
    );
    $this->getSession()->wait(300);
  }

}
