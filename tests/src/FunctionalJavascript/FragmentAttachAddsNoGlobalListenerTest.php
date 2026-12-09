<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\FunctionalJavascript;

use Drupal\Tests\apex_menu\Traits\ApexMenuFixtureTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Attaching behaviors to a fragment adds no window or document listener.
 *
 * Core runs every behavior's attach() again for each Ajax, BigPipe and dialog
 * fragment. A listener on `window` or `document` added there is added once per
 * fragment and never removed, because it already serves the whole page. This
 * is bug class C12 of PLAN-SWEEP-B: `apex-menu.js` added a document `click`
 * per attach and `apex-menu-mobile.js` a window `load` per attach that found
 * no hamburger.
 *
 * This is the drift test for C12. A static scan cannot see the apex-menu.js
 * shape (the listener is added in a helper that attach() calls), so the guard
 * runs in the browser: `addEventListener` on window and document is wrapped,
 * behaviors are attached to two fresh empty fragments, and every listener
 * added during that attach is reported by type and target.
 *
 * Every apex module with front-end JS that installs on core alone is enabled,
 * so a new offender anywhere in that set turns this red. A module that shows
 * up here is not fixed or allowlisted silently: it goes back to
 * drupal-architect as a new row of the plan.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex')]
#[Group('apex_menu')]
#[RunTestsInSeparateProcesses]
final class FragmentAttachAddsNoGlobalListenerTest extends ApexThemeWebDriverTestBase {

  use ApexMenuFixtureTrait;

  /**
   * {@inheritdoc}
   *
   * The apex_theme dependencies (menu, off-canvas, overlays, a11y, display,
   * style, schemes and the rest) come from ApexThemeInstallTrait; these are
   * the JS-shipping modules apex_theme does not require.
   *
   * @var list<string>
   */
  protected static $modules = [
    'apex_menu',
    'menu_link_content',
    'apex_copyright',
    'apex_injector',
    'apex_preloader',
    'apex_social',
    'apex_toast',
  ];

  /**
   * Wraps window/document addEventListener and attaches two fragments.
   *
   * With `plant` true, one document listener is added inside the wrap as the
   * control: the instrument must report it.
   */
  private const PROBE = <<<'JS'
    (function (plant) {
      var added = [];
      var targets = [[window, 'window'], [document, 'document']];
      var originals = targets.map(function (pair) {
        var target = pair[0];
        var original = target.addEventListener;
        target.addEventListener = function (type) {
          added.push(pair[1] + ':' + type);
          return original.apply(this, arguments);
        };
        return original;
      });
      try {
        [1, 2].forEach(function () {
          var fragment = document.createElement('div');
          document.body.appendChild(fragment);
          Drupal.attachBehaviors(fragment, drupalSettings);
        });
        if (plant) {
          document.addEventListener('click', function () {});
        }
      }
      finally {
        targets.forEach(function (pair, index) {
          pair[0].addEventListener = originals[index];
        });
      }
      return added;
    })
  JS;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->createMenuTree();
    $this->placeMenuBlock(['menu__type' => 'standard']);
  }

  /**
   * Two fragment attaches add no global listener.
   */
  public function testFragmentAttachAddsNoGlobalListener(): void {
    $this->openPage();

    $added = $this->getSession()->evaluateScript(self::PROBE . '(false)');

    $this->assertSame(
      [],
      $added,
      'Attaching behaviors to two empty fragments added listeners to window '
      . 'or document. Each one stacks once per Ajax/BigPipe fragment and is '
      . 'never removed. Bind it once per page instead.',
    );
  }

  /**
   * Control: the wrap reports a listener added while it is in place.
   */
  public function testProbeSeesAPlantedListener(): void {
    $this->openPage();

    $added = $this->getSession()->evaluateScript(self::PROBE . '(true)');

    $this->assertContains(
      'document:click',
      $added,
      'The probe did not report a document listener planted inside it, so an '
      . 'empty result from it proves nothing.',
    );
  }

  /**
   * Loads the front page and waits until behaviors and load are done.
   */
  private function openPage(): void {
    $this->drupalGet('<front>');
    $this->assertNotNull(
      $this->assertSession()->waitForElement(
        'css',
        '#block-apex-menu-test .apex-menu__mobile button[data-once~="apex-hamburger-init"]',
      ),
      'apex_menu did not attach, so the probe would measure nothing.',
    );
    $this->assertJsCondition("document.readyState === 'complete'");
  }

}
