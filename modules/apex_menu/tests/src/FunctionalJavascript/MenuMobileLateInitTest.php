<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_menu\FunctionalJavascript;

use Drupal\Tests\apex\FunctionalJavascript\ApexThemeWebDriverTestBase;
use Drupal\Tests\apex_menu\Traits\ApexMenuFixtureTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The late-init fallback never wires a hamburger attach() already wired.
 *
 * `apex-menu-mobile.js` retries on window `load` when an attach finds no
 * hamburger, for a menu injected late. That fallback claims buttons under a
 * different once() id from attach(), so before load it used to wire an
 * already-wired hamburger a second time: two click handlers, and the
 * WeakMap kept only the second, so detach() could remove only one
 * (PLAN-SWEEP-B C12).
 *
 * WebDriver returns only after `load`, so "before load" is set up by
 * shadowing `document.readyState` with 'interactive' for the fragment attach
 * and then dispatching `load` on window. The shadow is removed before the
 * dispatch.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_menu')]
#[RunTestsInSeparateProcesses]
final class MenuMobileLateInitTest extends ApexThemeWebDriverTestBase {

  use ApexMenuFixtureTrait;

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex_menu', 'menu_link_content'];

  /**
   * The hamburger button the behavior claims on page load.
   */
  private const HAMBURGER = '#block-apex-menu-test .apex-menu__mobile button';

  /**
   * Counts click listeners added to the buttons, then runs the load path.
   *
   * Argument: a CSS selector for the buttons to count on. Before `load` is
   * dispatched, two empty fragments are attached while readyState reads
   * 'interactive', so the fallback is armed the way a real early attach
   * arms it.
   */
  private const PROBE = <<<'JS'
    (function (selector) {
      var counts = [];
      Array.prototype.forEach.call(document.querySelectorAll(selector), function (btn, index) {
        counts[index] = 0;
        var add = btn.addEventListener;
        btn.addEventListener = function (type) {
          if (type === 'click') {
            counts[index]++;
          }
          return add.apply(this, arguments);
        };
      });
      Object.defineProperty(document, 'readyState', {
        configurable: true,
        get: function () { return 'interactive'; }
      });
      try {
        [1, 2].forEach(function () {
          var fragment = document.createElement('div');
          document.body.appendChild(fragment);
          Drupal.attachBehaviors(fragment, drupalSettings);
        });
      }
      finally {
        delete document.readyState;
      }
      window.dispatchEvent(new Event('load'));
      return counts;
    })
  JS;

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
   * The load fallback adds no second click handler to a wired hamburger.
   */
  public function testLoadFallbackSkipsAWiredHamburger(): void {
    $this->openPage();

    $counts = $this->getSession()->evaluateScript(
      self::PROBE . '(' . json_encode(self::HAMBURGER) . ')',
    );

    $this->assertSame(
      [0],
      $counts,
      'The load fallback wired a hamburger attach() had already wired, so '
      . 'every click runs twice and detach() can remove only one handler.',
    );
  }

  /**
   * Control: a hamburger injected without attach() is still wired on load.
   *
   * A copy of the menu block, with its once() marks stripped, is appended
   * without attaching behaviors: only the load fallback can wire it.
   */
  public function testLoadFallbackWiresALateHamburger(): void {
    $this->openPage();

    $this->getSession()->executeScript(<<<'JS'
      var copy = document.querySelector('#block-apex-menu-test').cloneNode(true);
      copy.id = 'block-apex-menu-late';
      copy.querySelectorAll('[data-once]').forEach(function (el) {
        el.removeAttribute('data-once');
      });
      document.body.appendChild(copy);
    JS);

    $counts = $this->getSession()->evaluateScript(
      self::PROBE . "('#block-apex-menu-late .apex-menu__mobile button')",
    );

    $this->assertSame(
      [1],
      $counts,
      'The load fallback no longer wires a hamburger injected after attach(), '
      . 'so a late menu (e.g. Admin Toolbar) has a dead hamburger.',
    );
  }

  /**
   * Loads the front page and waits for the behavior to claim the hamburger.
   */
  private function openPage(): void {
    $this->drupalGet('<front>');
    $this->assertNotNull(
      $this->assertSession()->waitForElement(
        'css',
        self::HAMBURGER . '[data-once~="apex-hamburger-init"]',
      ),
      'The behavior must claim the hamburger before the fallback is probed.',
    );
    $this->assertJsCondition("document.readyState === 'complete'");
  }

}
