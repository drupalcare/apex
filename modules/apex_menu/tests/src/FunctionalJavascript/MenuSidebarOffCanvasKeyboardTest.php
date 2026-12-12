<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_menu\FunctionalJavascript;

use Drupal\FunctionalJavascriptTests\DrupalSelenium2Driver;
use Drupal\Tests\apex\FunctionalJavascript\ApexThemeWebDriverTestBase;
use Drupal\Tests\apex_menu\Traits\ApexMenuFixtureTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The off-canvas sidebar menu can be used with a keyboard alone.
 *
 * Every key here is a real key press (W3C Actions through ChromeDriver), not
 * a dispatched KeyboardEvent: the defect this pins was a focus trap that
 * cancelled Tab and moved focus itself, so only the browser's own Tab shows
 * whether a person can leave the close button. Measured on newfwc.local at
 * 375 px (accessibility audit B1, 2026-10-13): Enter on "Open menu" left
 * focus on the opener, and every Tab after that landed on the close button.
 *
 * The expected stops are "every visible link and button in the panel", read
 * from the page. The visibility check (a rendered box, computed `visibility`)
 * is the same idea the trap uses, so a wrong visibility rule could pass both;
 * what is independent is the list itself, so a stop the trap adds outside it
 * fails as an unnumbered stop.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_menu')]
#[RunTestsInSeparateProcesses]
final class MenuSidebarOffCanvasKeyboardTest extends ApexThemeWebDriverTestBase {

  use ApexMenuFixtureTrait;

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex_menu', 'menu_link_content'];

  /**
   * {@inheritdoc}
   *
   * Transitions stay on. The panel opens with a `visibility` transition
   * (apex-off-canvas.css), and on the frame it starts the first item still
   * computes as hidden and cannot take focus. With core's
   * css_disable_transitions_test the panel is visible at once and the
   * focus-on-open defect cannot show.
   *
   * @var bool
   */
  protected $disableCssAnimations = FALSE;

  /**
   * The panel `_nav-offcanvas.html.twig` renders.
   */
  private const PANEL = '#nav-offcanvas';

  /**
   * The button that opens the panel, in the header outside it.
   */
  private const OPEN_BUTTON = '.apex-menu__off-canvas-trigger--open > button';

  /**
   * True once no operation holds any menu.
   */
  private const SETTLED = 'Drupal.apexMenu.menuState.activeOperations.size === 0';

  /**
   * True once no submenu in the panel is mid-slide.
   *
   * SETTLED is not enough: coordinateMenuOperation() drops its entry 50 ms
   * after the call (apex-menu-state-manager.js), not when the slide ends. A
   * slide's real end is in the inline style apex-menu-utils.js writes: an open
   * submenu loses its inline height (slideDown's timeout), a closed one ends
   * at inline `display: none` (slideUp's timeout) or never had an inline
   * display (a branch not opened since load).
   */
  private const SLIDES_DONE = '[...document.querySelectorAll("#nav-offcanvas .apex-menu__submenu")]'
    . '.every(function (u) { return u.style.height === ""'
    . ' && (u.classList.contains("is-toggled") || u.style.display === "" || u.style.display === "none"); })';

  /**
   * The toggler of the top-level "Level one" branch, the page's active trail.
   *
   * The test page is <front>, which the testing profile sets to /user/login,
   * the link of "Level one" (ApexMenuFixtureTrait::createMenuTree()). Only a
   * top-level item carries apex-menu__item--menubar, and "Level one" is the
   * only top-level item with children, so this matches one button.
   */
  private const TRAIL_TOGGLER = '#nav-offcanvas .apex-menu__item--menubar > button.apex-menu__toggler';

  /**
   * True while focus is inside the panel.
   */
  private const FOCUS_IN_PANEL = 'document.activeElement !== null && '
    . 'document.activeElement.closest("#nav-offcanvas") !== null';

  /**
   * WebDriver key code points.
   */
  private const KEY_TAB = "\u{E004}";
  private const KEY_ENTER = "\u{E007}";
  private const KEY_ESCAPE = "\u{E00C}";
  private const KEY_SHIFT = "\u{E008}";

  /**
   * Opens the panel by keyboard, walks it, and closes it with Escape.
   *
   * Every menu ships the same keyboard support (W3C APG disclosure
   * navigation), so there is one sidebar to test, not a switched pair.
   */
  public function testSidebarIsUsableByKeyboard(): void {
    $this->createMenuTree();
    $this->removeThemeMenuBlocks();
    $this->drupalPlaceBlock('apex_menu_block:main', [
      'id' => 'apex_menu_test',
      'theme' => 'apex_theme',
      'region' => 'nav_offcanvas',
      'label' => 'Test sidebar menu',
      'label_display' => FALSE,
      'menu__type' => 'sidebar',
      // The slowest slide (700 ms per item, capped at 400 ms), so a submenu
      // closing on Escape is still on screen when the next Tab lands.
      'menu__animation_speed_large' => 700,
    ]);
    // A link in the panel that is not a menu item, like the "Request a quote"
    // button newfwc places there.
    $this->drupalPlaceBlock('system_powered_by_block', [
      'theme' => 'apex_theme',
      'region' => 'nav_offcanvas',
    ]);

    $this->drupalGet('<front>');
    $assert = $this->assertSession();
    $this->assertNotNull(
      $assert->waitForElement('css', self::PANEL . '[data-once~="apex-sidebar-init"]'),
      'apexPrimarySideMenu did not claim the panel.',
    );
    $assert->elementExists('css', '.apex-menu--type-sidebar');

    // Control for the instrument: real Tab presses must move focus across the
    // page and reach the opener. If they cannot, nothing below means anything.
    $presses = 0;
    while (!$this->focusIs(self::OPEN_BUTTON) && $presses < 40) {
      $this->pressKey(self::KEY_TAB);
      $presses++;
      $this->assertFalse(
        (bool) $this->getSession()->evaluateScript(self::FOCUS_IN_PANEL),
        'Tab reached an element inside the closed panel.',
      );
    }
    $this->assertTrue(
      $this->focusIs(self::OPEN_BUTTON),
      "Real Tab presses never reached the open button ({$presses} presses).",
    );

    // Open with the keyboard. Focus moves into the panel.
    $this->pressKey(self::KEY_ENTER);
    $this->assertNotNull($assert->waitForElement('css', self::PANEL . '.is-toggled'));
    $this->assertJsCondition(self::SETTLED);
    $this->assertJsCondition(
      self::FOCUS_IN_PANEL,
      2000,
      'Opening the panel left focus outside it.',
    );

    // The sidebar opens the active-trail branch on load (owner 2026-10-23,
    // apex-menu.js open-trail block), and the click that opened the panel
    // must not collapse it (apex-menu.js onOutsideClick()). So "Level one"
    // is open and "Level two" is a visible stop from the first walk.
    $this->assertJsCondition(self::SLIDES_DONE, 5000, 'A submenu slide did not end.');
    $this->assertSame(
      'true',
      $this->getSession()->getPage()->find('css', self::TRAIL_TOGGLER)->getAttribute('aria-expanded'),
      'Opening the panel collapsed the active-trail branch.',
    );
    $this->assertTrue($this->linkIsVisible('Level two'), 'The active-trail branch shows no "Level two" link.');

    // Close button, the "Powered by" link, two top-level links, the open
    // branch's toggler and its "Level two" link at least.
    $expanded = $this->numberStops();
    $this->assertGreaterThanOrEqual(6, $expanded, 'The panel shows too few controls to walk.');
    $this->assertTabReachesEveryStop($expanded);

    // Shift+Tab walks backwards, cyclically.
    $before = $this->activeStop();
    $this->pressKey(self::KEY_TAB, TRUE);
    $this->assertSame(
      ($before - 1 + $expanded) % $expanded,
      $this->activeStop(),
      'Shift+Tab did not move focus to the previous control.',
    );

    // Close the "Level one" branch from the keyboard; its links leave the
    // Tab cycle.
    $this->tabToTrailTogglerAndPressEnter($expanded);
    $this->assertJsCondition(
      'document.querySelector(' . json_encode(self::TRAIL_TOGGLER) . ').getAttribute("aria-expanded") === "false"',
      5000,
      'Enter on the open toggler did not close the branch.',
    );
    $this->assertJsCondition(self::SETTLED);
    $this->assertJsCondition(self::SLIDES_DONE, 5000, 'The closing slide did not end.');
    $this->assertFalse($this->linkIsVisible('Level two'), 'The closed branch still shows "Level two".');
    $collapsed = $this->numberStops();
    $this->assertGreaterThanOrEqual(5, $collapsed, 'The panel shows too few controls to walk.');
    $this->assertLessThan($expanded, $collapsed, 'Closing the branch removed no visible controls.');
    $this->assertTabReachesEveryStop($collapsed);

    // Open it again from the keyboard; the same links come back.
    $this->tabToTrailTogglerAndPressEnter($collapsed);
    $this->assertJsCondition(
      'document.querySelector(' . json_encode(self::TRAIL_TOGGLER) . ').getAttribute("aria-expanded") === "true"',
      5000,
      'Enter on the toggler did not open the submenu.',
    );
    $this->assertJsCondition(self::SETTLED);
    $this->assertJsCondition(self::SLIDES_DONE, 5000, 'The opening slide did not end.');
    $this->assertTrue($this->linkIsVisible('Level two'), 'Enter on the toggler did not show "Level two".');
    $this->assertSame($expanded, $this->numberStops(), 'Reopening the branch did not restore every control.');
    $this->assertTabReachesEveryStop($expanded);

    // Escape inside the open submenu closes the submenu and leaves the panel
    // open (WAI-ARIA: the innermost open thing first).
    $presses = 0;
    while (!$this->focusIsText('Level two') && $presses <= $expanded) {
      $this->pressKey(self::KEY_TAB);
      $presses++;
    }
    $this->assertTrue($this->focusIsText('Level two'), 'Tab never reached the "Level two" link.');
    // closeMenuHelper() ignores a close while the submenu's opening slide is
    // still queued, so wait for that animation to end.
    $this->assertJsCondition(
      '(function () { var u = document.querySelector(' . json_encode(self::TRAIL_TOGGLER) . ')'
      . '.closest("li").querySelector(":scope > ul");'
      . ' return !Drupal.apexMenu.animationQueue.has(u.id || u.className); })()',
    );
    $this->pressKey(self::KEY_ESCAPE);
    $this->assertJsCondition(
      'document.querySelector(' . json_encode(self::TRAIL_TOGGLER) . ').getAttribute("aria-expanded") === "false"',
      5000,
      'Escape inside the submenu did not close it.',
    );
    $assert->elementExists('css', self::PANEL . '.is-toggled');
    $this->assertTrue(
      $this->focusIs(self::TRAIL_TOGGLER),
      'Escape inside the submenu did not return focus to its toggler.',
    );

    // The closing submenu is still sliding shut, and it is already inert. A
    // Tab aimed at one of its links goes nowhere: focus stays on the toggler.
    $this->pressKey(self::KEY_TAB);
    $this->assertFalse(
      (bool) $this->getSession()->evaluateScript(
        'document.activeElement.matches(' . json_encode(self::TRAIL_TOGGLER) . ')'
        . ' || document.activeElement.closest(".apex-menu__submenu:not(.is-toggled)") !== null',
      ),
      'Tab after Escape did not move past the closing submenu.',
    );
    $this->assertJsCondition(self::SETTLED);

    // The next Escape closes the panel and returns focus to the opener.
    $this->pressKey(self::KEY_ESCAPE);
    $this->assertTrue($assert->waitForElementRemoved('css', self::PANEL . '.is-toggled'));
    $this->assertJsCondition(self::SETTLED);
    $this->assertTrue(
      $this->focusIs(self::OPEN_BUTTON),
      'Escape did not return focus to the open button.',
    );
    $this->assertSame(
      'false',
      $this->getSession()->getPage()->find('css', self::OPEN_BUTTON)->getAttribute('aria-expanded'),
    );

    // A closed panel's controls are out of the tab order again.
    for ($i = 0; $i < 25; $i++) {
      $this->pressKey(self::KEY_TAB);
      $this->assertFalse(
        (bool) $this->getSession()->evaluateScript(self::FOCUS_IN_PANEL),
        'Tab reached an element inside the panel after it closed.',
      );
    }
  }

  /**
   * Tabs to the "Level one" toggler and presses Enter on it.
   *
   * Enter reaches the toggler as a click, and apex-menu.js clickedHandler()
   * drops every menu click for clickDelay after the last one, the opener's
   * included. Driven by WebDriver the walk can finish inside that window
   * (measured: the click arrived, no menu operation ran; a click 1 s later
   * opened the submenu), so wait it out rather than test the debounce.
   *
   * @param int $stops
   *   How many stops the panel shows now; the walk is bounded by it.
   */
  private function tabToTrailTogglerAndPressEnter(int $stops): void {
    $presses = 0;
    while (!$this->focusIs(self::TRAIL_TOGGLER) && $presses <= $stops) {
      $this->pressKey(self::KEY_TAB);
      $presses++;
    }
    $this->assertTrue($this->focusIs(self::TRAIL_TOGGLER), 'Tab never reached the "Level one" toggler.');
    $delay = (int) $this->getSession()->evaluateScript('Drupal.apexMenu.animations.clickDelay');
    $this->assertGreaterThan(0, $delay, 'Drupal.apexMenu.animations.clickDelay is not set.');
    usleep(($delay + 100) * 1000);
    $this->pressKey(self::KEY_ENTER);
  }

  /**
   * Whether a panel link with exactly this text is visible.
   *
   * @param string $text
   *   The link text.
   *
   * @return bool
   *   TRUE when the link has a box and computes as visible.
   */
  private function linkIsVisible(string $text): bool {
    return (bool) $this->getSession()->evaluateScript(
      '[...document.querySelectorAll("#nav-offcanvas a")].some(function (a) {'
      . ' return a.textContent.trim() === ' . json_encode($text)
      . ' && a.getClientRects().length > 0 && getComputedStyle(a).visibility === "visible"; })',
    );
  }

  /**
   * Numbers every visible link and button in the panel, in document order.
   *
   * @return int
   *   How many there are.
   */
  private function numberStops(): int {
    return (int) $this->getSession()->evaluateScript(<<<'JS'
      (function () {
        var panel = document.querySelector('#nav-offcanvas');
        panel.querySelectorAll('[data-kbd-stop]').forEach(function (el) {
          delete el.dataset.kbdStop;
        });
        var stops = [...panel.querySelectorAll('a[href], button:not([disabled])')]
          .filter(function (el) {
            return el.getClientRects().length > 0
              && getComputedStyle(el).visibility === 'visible';
          });
        stops.forEach(function (el, i) { el.dataset.kbdStop = String(i); });
        return stops.length;
      })()
    JS);
  }

  /**
   * Tabs one full cycle plus one inside the open panel.
   *
   * Every numbered stop is reached, focus never leaves the panel, and the
   * last Tab wraps.
   *
   * @param int $expected
   *   How many stops ::numberStops() found.
   */
  private function assertTabReachesEveryStop(int $expected): void {
    $visited = [$this->activeStop()];
    for ($i = 0; $i < $expected; $i++) {
      $this->pressKey(self::KEY_TAB);
      $this->assertTrue(
        (bool) $this->getSession()->evaluateScript(self::FOCUS_IN_PANEL),
        'Tab left the open panel; the focus trap did not hold.',
      );
      $visited[] = $this->activeStop();
    }
    $this->assertNotContains(
      -1,
      array_slice($visited, 1),
      'Tab landed on a control that is not a visible link or button. Visited stops: ' . implode(',', $visited),
    );
    $reached = array_values(array_unique(array_filter($visited, static fn (int $stop): bool => $stop >= 0)));
    sort($reached);
    $this->assertSame(
      range(0, $expected - 1),
      $reached,
      'Tab did not reach every visible link and button in the panel. Visited stops: ' . implode(',', $visited),
    );
  }

  /**
   * Whether the focused element's text is exactly the given text.
   *
   * @param string $text
   *   The expected text.
   *
   * @return bool
   *   TRUE when document.activeElement's trimmed text matches.
   */
  private function focusIsText(string $text): bool {
    return (bool) $this->getSession()->evaluateScript(
      'document.activeElement !== null && document.activeElement.textContent.trim() === ' . json_encode($text),
    );
  }

  /**
   * Whether the focused element matches a selector.
   *
   * @param string $selector
   *   A CSS selector.
   *
   * @return bool
   *   TRUE when document.activeElement matches it.
   */
  private function focusIs(string $selector): bool {
    return (bool) $this->getSession()->evaluateScript(
      'document.activeElement !== null && document.activeElement.matches('
      . json_encode($selector) . ')',
    );
  }

  /**
   * The numbered stop that has focus, or -1 when focus is on none of them.
   *
   * @return int
   *   The stop index.
   */
  private function activeStop(): int {
    return (int) $this->getSession()->evaluateScript(
      'document.activeElement && document.activeElement.dataset.kbdStop !== undefined'
      . ' ? Number(document.activeElement.dataset.kbdStop) : -1',
    );
  }

  /**
   * Sends one real key press to whatever has focus.
   *
   * @param string $key
   *   A WebDriver key code point.
   * @param bool $shift
   *   Whether Shift is held for the press.
   */
  private function pressKey(string $key, bool $shift = FALSE): void {
    $actions = [];
    if ($shift) {
      $actions[] = ['type' => 'keyDown', 'value' => self::KEY_SHIFT];
    }
    $actions[] = ['type' => 'keyDown', 'value' => $key];
    $actions[] = ['type' => 'keyUp', 'value' => $key];
    if ($shift) {
      $actions[] = ['type' => 'keyUp', 'value' => self::KEY_SHIFT];
    }
    $driver = $this->getSession()->getDriver();
    $this->assertInstanceOf(DrupalSelenium2Driver::class, $driver);
    $driver->getWebDriverSession()->postActions([
      'actions' => [
        ['type' => 'key', 'id' => 'apex-keyboard', 'actions' => $actions],
      ],
    ]);
  }

}
