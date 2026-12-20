<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_menu\FunctionalJavascript;

use Drupal\FunctionalJavascriptTests\DrupalSelenium2Driver;
use Drupal\menu_link_content\Entity\MenuLinkContent;
use Drupal\Tests\apex\FunctionalJavascript\ApexThemeWebDriverTestBase;
use Drupal\Tests\apex_menu\Traits\ApexMenuFixtureTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Escape closes the innermost open dropdown of a desktop menu.
 *
 * Measured on newfwc.local at 1440 px (2026-10-13): in the header menu
 * (standard, click mode) Enter opened "Services" and Escape left it open with
 * aria-expanded="true": the hover-mode Escape handler in apex-menu.js is
 * bound only to `.apex-menu--mode-hover` items, so a click-mode menu had no
 * Escape at all. The W3C APG disclosure navigation requires one: Escape
 * closes the open dropdown and returns focus to its button.
 *
 * Every key is a real key press (W3C Actions), so the browser decides where
 * the key lands.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_menu')]
#[RunTestsInSeparateProcesses]
final class MenuDropdownEscapeTest extends ApexThemeWebDriverTestBase {

  use ApexMenuFixtureTrait;

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex_menu', 'menu_link_content'];

  /**
   * The "Level one" toggler of the placed menu.
   */
  private const TOGGLER_ONE = '#block-apex-menu-test .apex-menu__inner > ul > li > button.apex-menu__toggler';

  /**
   * The "Level two" toggler, inside the "Level one" submenu.
   */
  private const TOGGLER_TWO = '#block-apex-menu-test .apex-menu__inner > ul > li > ul > li > button.apex-menu__toggler';

  /**
   * WebDriver key code points.
   */
  private const KEY_TAB = "\u{E004}";
  private const KEY_ENTER = "\u{E007}";
  private const KEY_ESCAPE = "\u{E00C}";
  private const KEY_ARROW_RIGHT = "\u{E014}";

  /**
   * Click mode with Tab and Enter: the newfwc header configuration.
   */
  public function testClickModeEscape(): void {
    $this->createMenuTree();
    $this->placeMenuBlock([
      'menu__type' => 'standard',
      'menu__interaction_mode' => 'click',
    ]);
    $this->openPage('.apex-menu--mode-click');

    // Escape on the toggler of an open submenu.
    $this->tabTo(self::TOGGLER_ONE);
    $this->pressKey(self::KEY_ENTER);
    $this->assertOpen(self::TOGGLER_ONE, TRUE, 'Enter did not open the submenu; the instrument proves nothing.');
    $this->pressKey(self::KEY_ESCAPE);
    $this->assertOpen(self::TOGGLER_ONE, FALSE, 'Escape on the toggler left its submenu open.');
    $this->assertTrue($this->focusIs(self::TOGGLER_ONE), 'Escape did not leave focus on the toggler.');

    // Escape from a link inside a nested submenu closes that level only.
    $this->pressKey(self::KEY_ENTER);
    $this->assertOpen(self::TOGGLER_ONE, TRUE, 'Enter did not reopen the submenu.');
    $this->tabTo(self::TOGGLER_TWO);
    $this->pressKey(self::KEY_ENTER);
    $this->assertOpen(self::TOGGLER_TWO, TRUE, 'Enter did not open the nested submenu.');
    $this->pressKey(self::KEY_TAB);
    $this->assertTrue(
      (bool) $this->getSession()->evaluateScript('document.activeElement.textContent.trim() === "Level three"'),
      'Tab did not move into the nested submenu.',
    );
    $this->pressKey(self::KEY_ESCAPE);
    $this->assertOpen(self::TOGGLER_TWO, FALSE, 'Escape inside the nested submenu left it open.');
    $this->assertOpen(self::TOGGLER_ONE, TRUE, 'One Escape closed two levels.');
    $this->assertTrue($this->focusIs(self::TOGGLER_TWO), 'Escape did not return focus to the nested toggler.');

    // The next Escape closes the outer level.
    $this->pressKey(self::KEY_ESCAPE);
    $this->assertOpen(self::TOGGLER_ONE, FALSE, 'The second Escape left the outer submenu open.');
    $this->assertTrue($this->focusIs(self::TOGGLER_ONE), 'Escape did not return focus to the outer toggler.');
  }

  /**
   * Click mode with the optional arrow keys keeps closing on Escape.
   */
  public function testClickModeOptionalKeysAndEscape(): void {
    $this->createMenuTree();
    $this->placeMenuBlock([
      'menu__type' => 'standard',
      'menu__interaction_mode' => 'click',
    ]);
    $this->openPage('.apex-menu--mode-click');

    // APG optional keys: Tab reaches the "Level one" link and ArrowRight moves
    // to the next top-level control, its toggler; Enter opens the submenu.
    $this->tabTo('#block-apex-menu-test .apex-menu__inner > ul > li > a');
    $this->pressKey(self::KEY_ARROW_RIGHT);
    $this->assertTrue($this->focusIs(self::TOGGLER_ONE), 'ArrowRight did not reach the toggler.');
    $this->pressKey(self::KEY_ENTER);
    $this->assertOpen(self::TOGGLER_ONE, TRUE, 'Enter did not open the submenu.');
    $this->pressKey(self::KEY_ESCAPE);
    $this->assertOpen(self::TOGGLER_ONE, FALSE, 'Escape left the submenu open after the arrow keys.');
    $this->assertTrue($this->focusIs(self::TOGGLER_ONE), 'Escape did not return focus to the toggler.');

    // Escape on the toggler itself, after the submenu was opened from it
    // (focus stays on the button).
    $this->getSession()->getPage()->find('css', self::TOGGLER_ONE)->click();
    $this->assertOpen(self::TOGGLER_ONE, TRUE, 'A click did not open the submenu.');
    $this->assertTrue($this->focusIs(self::TOGGLER_ONE), 'The click did not leave focus on the toggler.');
    $this->pressKey(self::KEY_ESCAPE);
    $this->assertOpen(self::TOGGLER_ONE, FALSE, 'Escape on the toggler left the submenu open.');
    $this->assertTrue($this->focusIs(self::TOGGLER_ONE), 'Escape moved focus off the toggler.');

    // Escape on a nested toggler whose submenu is open closes that level
    // only.
    $this->getSession()->getPage()->find('css', self::TOGGLER_ONE)->click();
    $this->assertOpen(self::TOGGLER_ONE, TRUE, 'A click did not reopen the submenu.');
    $this->getSession()->getPage()->find('css', self::TOGGLER_TWO)->click();
    $this->assertOpen(self::TOGGLER_TWO, TRUE, 'A click did not open the nested submenu.');
    $this->assertTrue($this->focusIs(self::TOGGLER_TWO), 'The click did not leave focus on the nested toggler.');
    $this->pressKey(self::KEY_ESCAPE);
    $this->assertOpen(self::TOGGLER_TWO, FALSE, 'Escape on the nested toggler left its submenu open.');
    $this->assertOpen(self::TOGGLER_ONE, TRUE, 'One Escape on the nested toggler closed two levels.');
    $this->assertTrue($this->focusIs(self::TOGGLER_TWO), 'Escape did not leave focus on the nested toggler.');
  }

  /**
   * A click-mode mega menu shares the dropdown structure and the Escape.
   */
  public function testClickModeMegaMenu(): void {
    $this->createMenuTree();
    $this->placeMenuBlock([
      'menu__type' => 'mega',
      'menu__interaction_mode' => 'click',
    ]);
    $this->openPage('.apex-menu--type-mega.apex-menu--mode-click');

    $this->tabTo(self::TOGGLER_ONE);
    $this->pressKey(self::KEY_ENTER);
    $this->assertOpen(self::TOGGLER_ONE, TRUE, 'Enter did not open the mega panel; the instrument proves nothing.');
    $this->pressKey(self::KEY_ESCAPE);
    $this->assertOpen(self::TOGGLER_ONE, FALSE, 'Escape on the toggler left the mega panel open.');
    $this->assertTrue($this->focusIs(self::TOGGLER_ONE), 'Escape did not leave focus on the toggler.');

    // From a link inside the panel.
    $this->pressKey(self::KEY_ENTER);
    $this->assertOpen(self::TOGGLER_ONE, TRUE, 'Enter did not reopen the mega panel.');
    $this->pressKey(self::KEY_TAB);
    $this->assertTrue(
      (bool) $this->getSession()->evaluateScript('document.activeElement.closest(".apex-menu__submenu") !== null'),
      'Tab did not move into the mega panel.',
    );
    $this->pressKey(self::KEY_ESCAPE);
    $this->assertOpen(self::TOGGLER_ONE, FALSE, 'Escape inside the mega panel left it open.');
    $this->assertTrue($this->focusIs(self::TOGGLER_ONE), 'Escape did not return focus to the toggler.');

    // A mega panel shows its nested lists as columns with no toggler of their
    // own. Their links are visible, so Tab must reach them: the close paths
    // once left them inert and aria-hidden while the layout painted them.
    $this->pressKey(self::KEY_ENTER);
    $this->assertOpen(self::TOGGLER_ONE, TRUE, 'Enter did not reopen the mega panel.');
    $reached = FALSE;
    for ($i = 0; $i < 6 && !$reached; $i++) {
      $this->pressKey(self::KEY_TAB);
      $reached = (bool) $this->getSession()->evaluateScript('document.activeElement.textContent.trim() === "Level three"');
    }
    $this->assertTrue($reached, 'Tab never reached the "Level three" column link of the open mega panel.');
  }

  /**
   * Hover mode: only the button opens a submenu for the keyboard.
   *
   * W3C APG disclosure navigation: focus alone does not open a dropdown, the
   * button does, so aria-expanded is the only thing that shows a keyboard user
   * a submenu. Escape from inside closes it and returns focus to the button.
   * This inverts the old pin, under which focus opened the submenu.
   */
  public function testHoverModeOpensByButtonAndClosesOnEscape(): void {
    $this->createMenuTree();
    $this->placeMenuBlock([
      'menu__type' => 'standard',
      'menu__interaction_mode' => 'hover',
    ]);
    $this->openPage('.apex-menu--mode-hover');

    $this->tabTo(self::TOGGLER_ONE);
    $this->assertOpen(self::TOGGLER_ONE, FALSE, 'Focus alone opened the hover submenu.');
    $this->pressKey(self::KEY_ENTER);
    $this->assertOpen(self::TOGGLER_ONE, TRUE, 'Enter did not open the hover submenu.');
    $this->pressKey(self::KEY_TAB);
    $this->assertTrue(
      (bool) $this->getSession()->evaluateScript('document.activeElement.closest(".apex-menu__submenu") !== null'),
      'Tab did not move into the open submenu.',
    );
    $this->pressKey(self::KEY_ESCAPE);
    $this->assertOpen(self::TOGGLER_ONE, FALSE, 'Escape did not close the hover submenu.');
    $this->assertTrue($this->focusIs(self::TOGGLER_ONE), 'Escape did not return focus to the toggler.');
  }

  /**
   * Hover mega: moving focus between columns never hides the one left behind.
   *
   * A mega panel shows every nested list as a column. The hover state machine
   * used to treat each column as a disclosure, so focus leaving column 1 for
   * column 2 made column 1 inert and aria-hidden while it stayed painted:
   * Shift+Tab skipped its links and screen readers lost a visible list.
   */
  public function testHoverMegaColumnsStayReachable(): void {
    $this->createMenuTree();
    $levelOne = current(\Drupal::entityTypeManager()->getStorage('menu_link_content')->loadByProperties(['title' => 'Level one']));
    $second = MenuLinkContent::create([
      'title' => 'Level two b',
      'menu_name' => 'main',
      'link' => ['uri' => 'internal:/user/login'],
      'parent' => $levelOne->getPluginId(),
      'weight' => 5,
      'expanded' => TRUE,
    ]);
    $second->save();
    MenuLinkContent::create([
      'title' => 'Level three b',
      'menu_name' => 'main',
      'link' => ['uri' => 'internal:/user/password'],
      'parent' => $second->getPluginId(),
    ])->save();
    $this->placeMenuBlock([
      'menu__type' => 'mega',
      'menu__interaction_mode' => 'hover',
    ]);
    $this->openPage('.apex-menu--type-mega.apex-menu--mode-hover');

    $this->tabTo(self::TOGGLER_ONE);
    $this->pressKey(self::KEY_ENTER);
    $this->assertOpen(self::TOGGLER_ONE, TRUE, 'Enter did not open the mega panel; the instrument proves nothing.');

    $reached = FALSE;
    for ($i = 0; $i < 8 && !$reached; $i++) {
      $this->pressKey(self::KEY_TAB);
      $reached = (bool) $this->getSession()->evaluateScript('document.activeElement.textContent.trim() === "Level three b"');
    }
    $this->assertTrue($reached, 'Tab never reached the second column.');

    $firstColumn = '(function () {'
      . 'var link = [...document.querySelectorAll("#block-apex-menu-test a")].find(function (a) { return a.textContent.trim() === "Level three"; });'
      . 'var ul = link.closest("ul");'
      . 'return !ul.inert && ul.getAttribute("aria-hidden") !== "true" && link.getAttribute("tabindex") !== "-1"; })()';
    $this->assertTrue(
      (bool) $this->getSession()->evaluateScript($firstColumn),
      'Moving focus into column 2 made the visible column 1 inert, aria-hidden or untabbable.',
    );
  }

  /**
   * Small screen: Escape right after Enter still closes the section.
   *
   * Escape used to close through toggler.click(), which apex-menu.js
   * clickedHandler() drops for clickDelay after the last click, so a quick
   * Enter then Escape left the section open while focus still moved.
   */
  public function testSmallScreenEscapeRightAfterEnter(): void {
    $this->getSession()->resizeWindow(700, 900);
    $this->createMenuTree();
    $this->placeMenuBlock([
      'menu__type' => 'standard',
      'menu__interaction_mode' => 'click',
    ]);
    $this->drupalGet('<front>');
    $hamburger = '#block-apex-menu-test .mobile-menubar-toggler-button';
    $this->assertNotNull($this->assertSession()->waitForElementVisible('css', $hamburger));
    $this->getSession()->getPage()->find('css', $hamburger)->click();
    $this->assertJsCondition('document.querySelector(' . json_encode($hamburger) . ').getAttribute("aria-expanded") === "true"', 5000);
    $this->waitOutClickDelay();

    $this->getSession()->executeScript(
      'window.__apexTrace = [];'
      . 'var t = document.querySelector(' . json_encode(self::TOGGLER_ONE) . ');'
      . 'new MutationObserver(function () { window.__apexTrace.push(t.getAttribute("aria-expanded")); })'
      . '.observe(t, {attributes: true, attributeFilter: ["aria-expanded"]});'
      . 't.focus();',
    );
    $this->pressKey(self::KEY_ENTER);
    $this->pressKey(self::KEY_ESCAPE);
    $this->assertJsCondition(
      'JSON.stringify(window.__apexTrace) === JSON.stringify(["true", "false"])',
      5000,
      'Enter then Escape must open and then close the section.',
    );
    $this->assertTrue($this->focusIs(self::TOGGLER_ONE), 'Escape did not leave focus on the toggler.');
  }

  /**
   * Small screen: one Escape on a panel link closes the whole panel.
   *
   * Mona r8 on hx-cover (2026-12-01): the first Escape on a link moved focus
   * to "Toggle main menu" but left the panel open (aria-expanded="true"); a
   * second Escape closed it. The panel closed through hamburger.click(),
   * which clickedHandler() drops for clickDelay after the opening click.
   *
   * The old bug shows only when Escape lands inside that window, so the wait
   * for the panel, the focus and the Escape run in ONE browser script, with
   * no WebDriver round trip between the opening click and the key. As in
   * testSmallScreenEscapeRightAfterEnter(), focus is set by script; unlike
   * the other tests the Escape is a dispatched keydown, because a real key
   * press is a second round trip that a slow runner could push past
   * clickDelay. The script returns the time since the click, and the test
   * refuses to trust a run where it reached clickDelay.
   */
  public function testSmallScreenEscapeOnLinkClosesPanel(): void {
    $this->getSession()->resizeWindow(700, 900);
    $this->createMenuTree();
    $this->placeMenuBlock([
      'menu__type' => 'standard',
      'menu__interaction_mode' => 'click',
    ]);
    $this->drupalGet('<front>');
    $hamburger = '#block-apex-menu-test .mobile-menubar-toggler-button';
    $menubar = '#block-apex-menu-test .apex-menu__inner .apex-menu__menubar';
    $this->assertNotNull($this->assertSession()->waitForElementVisible('css', $hamburger));
    $this->assertNotNull($this->assertSession()->waitForElement('css', $menubar));

    // Stamp the opening click as the page sees it, the moment clickDelay
    // starts counting.
    $this->getSession()->executeScript(
      'document.querySelector(' . json_encode($hamburger) . ').addEventListener("click", function () {'
      . 'window.__apexClickAt = performance.now(); }, {capture: true, once: true});',
    );
    $this->getSession()->getPage()->find('css', $hamburger)->click();

    $driver = $this->getSession()->getDriver();
    $this->assertInstanceOf(DrupalSelenium2Driver::class, $driver);
    // openMobileMenu() lifts inert from the menubar in a requestAnimationFrame
    // (apex-menu-mobile.js), so the link cannot take focus before that frame.
    $result = $driver->getWebDriverSession()->execute_async([
      'script' => 'var done = arguments[arguments.length - 1];'
        . 'var h = document.querySelector(' . json_encode($hamburger) . ');'
        . 'var m = document.querySelector(' . json_encode($menubar) . ');'
        . 'var frames = 0;'
        . 'function step() {'
        . '  if (h.getAttribute("aria-expanded") !== "true" || m.inert) {'
        . '    if (++frames > 60) { done({error: "panel did not open within 60 frames"}); return; }'
        . '    requestAnimationFrame(step); return;'
        . '  }'
        . '  var a = Array.from(m.querySelectorAll(":scope > li > a"))'
        . '    .find(function (el) { return el.textContent.trim() === "Sibling one"; });'
        . '  if (!a) { done({error: "no Sibling one link"}); return; }'
        . '  a.focus();'
        . '  var focused = document.activeElement === a;'
        . '  var elapsed = performance.now() - window.__apexClickAt;'
        . '  a.dispatchEvent(new KeyboardEvent("keydown", {key: "Escape", code: "Escape", bubbles: true, cancelable: true}));'
        . '  done({focused: focused, elapsed: elapsed, delay: Drupal.apexMenu.animations.clickDelay});'
        . '}'
        . 'step();',
      'args' => [],
    ]);

    $this->assertIsArray($result, 'The Escape script returned nothing.');
    $this->assertArrayNotHasKey('error', $result, (string) ($result['error'] ?? ''));
    $this->assertTrue((bool) $result['focused'], 'The "Sibling one" panel link could not take focus.');
    $this->assertGreaterThan(0, (int) $result['delay'], 'Drupal.apexMenu.animations.clickDelay is not set.');
    $this->assertLessThan(
      (float) $result['delay'],
      (float) $result['elapsed'],
      'Escape landed after clickDelay, so this run cannot tell the old bug from the fix.',
    );

    $this->assertJsCondition(
      'document.querySelector(' . json_encode($hamburger) . ').getAttribute("aria-expanded") === "false"',
      5000,
      'One Escape on a panel link must close the panel.',
    );
    // The panel itself, not only the button: closeMobileMenu() runs
    // slideUp(), which drops is-toggled and sets aria-hidden, then makes the
    // menubar inert.
    $this->assertTrue(
      (bool) $this->getSession()->evaluateScript(
        '(function () { var m = document.querySelector(' . json_encode($menubar) . ');'
        . 'return !m.classList.contains("is-toggled") && m.getAttribute("aria-hidden") === "true" && m.inert; })()',
      ),
      'The hamburger reads closed but the menubar is still toggled, not aria-hidden or not inert.',
    );
    $this->assertTrue($this->focusIs($hamburger), 'Escape did not return focus to the hamburger.');
  }

  /**
   * Loads the front page and checks the menu rendered in the wanted mode.
   *
   * @param string $selector
   *   A selector the menu wrapper must match.
   */
  private function openPage(string $selector): void {
    $this->drupalGet('<front>');
    $this->assertSession()->elementExists('css', '#block-apex-menu-test' . $selector);
    $this->assertNotNull($this->assertSession()->waitForElement('css', self::TOGGLER_ONE));
  }

  /**
   * Presses Tab until the selector has focus; fails after 40 presses.
   *
   * @param string $selector
   *   A CSS selector.
   */
  private function tabTo(string $selector): void {
    for ($i = 0; $i < 40 && !$this->focusIs($selector); $i++) {
      $this->pressKey(self::KEY_TAB);
    }
    $this->assertTrue($this->focusIs($selector), "Tab never reached {$selector}.");
  }

  /**
   * Waits for a toggler's submenu to reach a state, in ARIA and on screen.
   *
   * @param string $toggler
   *   The toggler selector.
   * @param bool $open
   *   The expected state.
   * @param string $message
   *   The failure message.
   */
  private function assertOpen(string $toggler, bool $open, string $message): void {
    $condition = '(function () {'
      . 'var b = document.querySelector(' . json_encode($toggler) . ');'
      . 'var ul = b.closest("li").querySelector(":scope > ul");'
      . 'var shown = ul.getClientRects().length > 0 && getComputedStyle(ul).visibility === "visible";'
      . 'return b.getAttribute("aria-expanded") === ' . json_encode($open ? 'true' : 'false')
      . ' && shown === ' . ($open ? 'true' : 'false') . ';'
      . '})()';
    $this->assertJsCondition($condition, 5000, $message);
    $this->waitOutClickDelay();
  }

  /**
   * Waits out apex-menu.js clickedHandler(), which drops menu clicks.
   *
   * It ignores every menu click for `Drupal.apexMenu.animations.clickDelay`
   * after the last one, so a key or click sent sooner would be lost. The
   * delay is read from the page, not copied here.
   */
  private function waitOutClickDelay(): void {
    $delay = (int) $this->getSession()->evaluateScript('Drupal.apexMenu.animations.clickDelay');
    $this->assertGreaterThan(0, $delay, 'Drupal.apexMenu.animations.clickDelay is not set.');
    usleep(($delay + 100) * 1000);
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
   * Sends one real key press to whatever has focus.
   *
   * @param string $key
   *   A WebDriver key code point.
   */
  private function pressKey(string $key): void {
    $driver = $this->getSession()->getDriver();
    $this->assertInstanceOf(DrupalSelenium2Driver::class, $driver);
    $driver->getWebDriverSession()->postActions([
      'actions' => [
        [
          'type' => 'key',
          'id' => 'apex-keyboard',
          'actions' => [
            ['type' => 'keyDown', 'value' => $key],
            ['type' => 'keyUp', 'value' => $key],
          ],
        ],
      ],
    ]);
  }

}
