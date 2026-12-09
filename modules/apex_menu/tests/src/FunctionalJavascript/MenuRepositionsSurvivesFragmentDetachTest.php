<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_menu\FunctionalJavascript;

use Drupal\Tests\apex\FunctionalJavascript\ApexThemeWebDriverTestBase;
use Drupal\Tests\apex_menu\Traits\ApexMenuFixtureTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Submenu repositioning keeps its resize listener through a fragment detach.
 *
 * Core defaults the detach trigger to 'unload' (core/misc/drupal.js), and
 * Ajax, BigPipe and dialog close detach fragments with that default.
 * `apex-menu-repositions-submenus.js` used to drop its window resize listener
 * on any 'unload'. That listener is what wires the submenus when a page
 * loaded below the breakpoint is widened past it, so one fragment swap left
 * every submenu un-repositioned. The listener now goes only when the last
 * wired item leaves.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_menu')]
#[RunTestsInSeparateProcesses]
final class MenuRepositionsSurvivesFragmentDetachTest extends ApexThemeWebDriverTestBase {

  use ApexMenuFixtureTrait;

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex_menu', 'menu_link_content'];

  /**
   * The first-level parent item the behavior wires.
   */
  private const PARENT = '#block-apex-menu-test .apex-menu__menubar > li.apex-menu__item--has-children';

  /**
   * The wired item, as the behavior's once() mark shows it.
   */
  private const WIRED = self::PARENT . '[data-once~="apex-menu-fix"]';

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->createMenuTree();
    // One menu on the page, so "the last one out" is this block's.
    $this->removeThemeMenuBlocks();
    $this->placeMenuBlock(['menu__type' => 'standard']);
  }

  /**
   * After an unrelated detach, widening the window still wires the submenus.
   */
  public function testUnrelatedFragmentDetachKeepsTheResizeListener(): void {
    // Below the 992px breakpoint attach() wires nothing; only the resize
    // listener can wire the items later.
    $this->getSession()->resizeWindow(700, 900);
    $this->drupalGet('<front>');
    $this->assertSession()->elementExists('css', self::PARENT);
    $this->assertTrue(
      (bool) $this->getSession()->evaluateScript('window.innerWidth < 992'),
      'The window did not narrow below the breakpoint, so nothing below '
      . 'measures the resize listener.',
    );
    $this->assertSession()->elementNotExists('css', self::WIRED);

    $this->getSession()->executeScript(<<<'JS'
      var fragment = document.createElement('div');
      document.body.appendChild(fragment);
      Drupal.detachBehaviors(fragment, drupalSettings);
      fragment.remove();
    JS);

    $this->getSession()->resizeWindow(1280, 900);
    $this->assertTrue(
      (bool) $this->getSession()->evaluateScript('window.innerWidth >= 992'),
      'The window did not widen past the breakpoint.',
    );
    $this->assertNotNull(
      $this->assertSession()->waitForElement('css', self::WIRED),
      'After an Ajax-shaped detach of a fragment holding no menu, widening '
      . 'the window past the breakpoint no longer wired the submenus: the '
      . 'resize listener was removed by a detach that was not about it.',
    );
  }

  /**
   * Control: a detach holding the last menu ends the resize listener.
   *
   * Only this behavior is detached, under a probe counting window resize
   * listener removals, because apex-menu.js removes a resize listener of
   * its own on a detach. The resize event is then dispatched synchronously:
   * a live listener would wire the released items again at once.
   */
  public function testDetachHoldingTheMenuEndsTheResizeListener(): void {
    $this->getSession()->resizeWindow(1280, 900);
    $this->openWiredPage();

    $removed = (int) $this->getSession()->evaluateScript(
      '(function () {'
      . 'var removed = 0;'
      . 'var original = window.removeEventListener;'
      . "window.removeEventListener = function (type) { if (type === 'resize') { removed++; } return original.apply(this, arguments); };"
      . "var nav = document.querySelector('#block-apex-menu-test');"
      . "Drupal.behaviors.apexMenuFix.detach(nav, drupalSettings, 'unload');"
      . 'window.removeEventListener = original;'
      . "window.dispatchEvent(new Event('resize'));"
      . 'return removed;'
      . '})()',
    );

    $this->assertSame(
      1,
      $removed,
      'Detaching the context holding the only menu did not remove the '
      . 'resize listener exactly once.',
    );
    $this->assertSession()->elementNotExists('css', self::WIRED);
  }

  /**
   * A release then a re-attach leaves each item with one set of listeners.
   *
   * The item's own add/removeEventListener are counted from before the
   * detach: the release must remove the three listeners attach() added
   * (mouseenter, click, keydown) and the re-attach must add exactly three.
   * Only this behavior is detached and re-attached: apex-menu.js and the
   * keyboard behavior bind their own listeners on the same item.
   */
  public function testReattachRewiresWithoutDuplicates(): void {
    $this->getSession()->resizeWindow(1280, 900);
    $this->openWiredPage();

    $counts = $this->getSession()->evaluateScript(
      '(function () {'
      . 'var li = document.querySelector(' . json_encode(self::PARENT) . ');'
      . 'var counts = {added: 0, removed: 0};'
      . 'var add = li.addEventListener, remove = li.removeEventListener;'
      . 'li.addEventListener = function () { counts.added++; return add.apply(this, arguments); };'
      . 'li.removeEventListener = function () { counts.removed++; return remove.apply(this, arguments); };'
      . "var nav = document.querySelector('#block-apex-menu-test');"
      . "Drupal.behaviors.apexMenuFix.detach(nav, drupalSettings, 'unload');"
      . 'Drupal.behaviors.apexMenuFix.attach(nav, drupalSettings);'
      . 'return counts;'
      . '})()',
    );

    $this->assertSame(
      ['added' => 3, 'removed' => 3],
      $counts,
      'A release then a re-attach must remove the three item listeners and '
      . 'add exactly three back, or each event repositions twice.',
    );
    $this->assertSession()->elementExists('css', self::WIRED);
  }

  /**
   * Loads the front page and waits for the parent item to be wired.
   */
  private function openWiredPage(): void {
    $this->drupalGet('<front>');
    $this->assertNotNull(
      $this->assertSession()->waitForElement('css', self::WIRED),
      'The behavior must wire the parent item before anything is detached.',
    );
  }

}
