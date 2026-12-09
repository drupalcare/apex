<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_layout\FunctionalJavascript;

use Drupal\Tests\apex\FunctionalJavascript\ApexThemeWebDriverTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The sidebar collapse behavior and its teardown.
 *
 * Every listener the behavior adds is released on detach: the icon
 * `animationend` uses `{ once: true }`, the three button clicks are collected
 * into `state.handlers` and removed by one loop, and the motion and breakpoint
 * media queries are removed explicitly.
 *
 * A listener's absence is not observable from markup and `getEventListeners()`
 * is a DevTools API, so the leak is tested behaviorally: after `detach()`,
 * clicking a toggle must change nothing.
 *
 * The fixture is real rendered markup: the behavior bails unless it finds two
 * sidebars, a grid class with at least two fractions and the theme's
 * `.apex-sidebar__toggle-bar`, which placing a block in each sidebar region
 * makes the theme emit.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_layout')]
#[RunTestsInSeparateProcesses]
final class SidebarCollapseTeardownTest extends ApexThemeWebDriverTestBase {

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex_layout', 'node', 'block'];

  /**
   * The grid container the behavior claims.
   */
  private const INNER = '.apex-main__inner';

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->config('apex_theme.settings')
      ->set('layout__sidebar_collapse_on', TRUE)
      ->save();

    // Both sidebars must be populated, or the behavior does nothing and every
    // assertion below would pass vacuously.
    $this->drupalPlaceBlock('system_powered_by_block', [
      'region' => 'sidebar_first',
      'id' => 'apex_test_left',
    ]);
    $this->drupalPlaceBlock('system_powered_by_block', [
      'region' => 'sidebar_second',
      'id' => 'apex_test_right',
    ]);

    $this->drupalCreateContentType(['type' => 'page', 'name' => 'Page']);
    $this->drupalCreateNode(['type' => 'page', 'title' => 'Sidebar host']);

    $this->rebuildAll();
  }

  /**
   * Attach wires the controls up, and a click really moves the grid.
   */
  public function testAttachWiresTheControls(): void {
    $this->openHost();

    $this->assertTrue(
      $this->state()['collapsible'],
      'The grid container never got the collapsible class, so the behavior '
      . 'bailed. Check both sidebar regions actually rendered a block.',
    );
    $this->assertSame(
      3,
      $this->buttonCount(),
      'Expected the three toggle buttons the theme renders.',
    );

    $before = $this->state()['grid'];
    $this->clickFirstToggle();

    $this->assertNotSame(
      $before,
      $this->state()['grid'],
      'Clicking a toggle did not change the grid class, so the control is '
      . 'rendered but dead -- the defect class this project keeps hitting.',
    );
  }

  /**
   * Detach undoes everything and leaves no live listener behind.
   */
  public function testDetachRestoresTheGridAndLeavesNoListener(): void {
    $this->openHost();

    $original = $this->state()['grid'];
    $this->clickFirstToggle();
    $collapsed = $this->state()['grid'];

    // Control: the teardown below must undo real work.
    $this->assertNotSame($original, $collapsed, 'Nothing to tear down.');

    $this->getSession()->executeScript(
      "Drupal.detachBehaviors(document.body, drupalSettings, 'unload');",
    );
    $after = $this->state();

    $this->assertSame(
      $original,
      $after['grid'],
      'detach() did not restore the original grid class, so the page keeps a '
      . 'layout chosen by a behavior that no longer exists.',
    );
    $this->assertFalse($after['collapsible'], 'The collapsible class survived.');
    $this->assertFalse($after['hasControls'], 'The controls class survived.');
    $this->assertTrue(
      $after['barHidden'],
      'The toggle bar is still visible after unload, so the page shows '
      . 'controls that no longer do anything.',
    );
    $this->assertFalse($after['hasState'], 'The state expando survived.');

    // Leak check: with the handlers removed, a click must be inert.
    $gridBefore = $this->state()['grid'];
    $this->clickFirstToggle();
    $this->assertSame(
      $gridBefore,
      $this->state()['grid'],
      'A toggle click still changed the grid AFTER detach("unload"), so a '
      . 'click handler outlived the behavior. Every listener this behavior '
      . 'binds is either collected into state.handlers or declared '
      . '{ once: true } -- one of those two contracts has been broken.',
    );
  }

  /**
   * Opens the host page and waits for the behavior to claim the grid.
   */
  private function openHost(): void {
    $this->drupalGet('/node/1');
    // The collapse choice persists in localStorage; clear it so the starting
    // grid is deterministic.
    $this->getSession()->executeScript('try { localStorage.clear(); } catch (e) {}');
    $this->getSession()->reload();

    $this->assertSession()->waitForElement(
      'css',
      self::INNER . '[data-once~="apex-sidebar-collapse"]',
    );
  }

  /**
   * Clicks the first toggle button and lets the handler settle.
   */
  private function clickFirstToggle(): void {
    $this->getSession()->executeScript(
      "document.querySelector('.apex-sidebar__toggle-bar button').click();",
    );
    $this->getSession()->wait(500);
  }

  /**
   * How many toggle buttons the bar currently holds.
   *
   * @return int
   *   The count.
   */
  private function buttonCount(): int {
    return (int) $this->getSession()->evaluateScript(
      "document.querySelectorAll('.apex-sidebar__toggle-bar button').length",
    );
  }

  /**
   * Everything the behavior owns on the page, in one round trip.
   *
   * @return array<string, mixed>
   *   The observed state.
   */
  private function state(): array {
    $state = $this->getSession()->evaluateScript(<<<'JS'
      (function () {
        var inner = document.querySelector('.apex-main__inner');
        var bar = document.querySelector('.apex-sidebar__toggle-bar');
        if (!inner) {
          return { grid: '(no container)', collapsible: false,
            hasControls: false, barHidden: true, hasState: false };
        }
        var grid = Array.prototype.slice.call(inner.classList)
          .filter(function (c) { return c.indexOf('apex-grid-') === 0; })[0];
        return {
          grid: grid || '(none)',
          collapsible: inner.classList.contains('apex-sidebar--collapsible'),
          hasControls: inner.classList.contains('apex-sidebar--has-controls'),
          barHidden: bar ? !!bar.hidden : true,
          hasState: !!inner._apexSidebarCollapse
        };
      })();
    JS);

    return is_array($state) ? $state : [];
  }

}
