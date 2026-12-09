<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_back_to_top\FunctionalJavascript;

use Drupal\Tests\apex\FunctionalJavascript\ApexThemeWebDriverTestBase;
use Drupal\Tests\apex_back_to_top\Traits\ApexBackToTopFixtureTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The button still appears on scroll after a detach of an unrelated fragment.
 *
 * Core defaults the detach trigger to 'unload' (core/misc/drupal.js), and
 * Ajax, BigPipe and dialog close detach fragments with that default. detach()
 * used to fall back to `document.body` as its root whenever the context held
 * no sentinel wrapper, so any fragment detach disconnected the observer and
 * the button never showed again. detach() now looks only inside its context,
 * the context itself included.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_back_to_top')]
#[RunTestsInSeparateProcesses]
final class BackToTopSurvivesFragmentDetachTest extends ApexThemeWebDriverTestBase {

  use ApexBackToTopFixtureTrait;

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex_back_to_top'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    // Pinned for the reason BackToTopBehaviorTest gives: a hide-below width
    // above the test window switches the behavior off.
    $this->setBackToTopSettings([
      ['back_to_top__hide_below_width_value', 0],
    ]);
  }

  /**
   * A detach of a fragment without the wrapper keeps the observer.
   */
  public function testUnrelatedFragmentDetachKeepsTheObserver(): void {
    $this->openPage();

    $this->getSession()->executeScript(<<<'JS'
      var fragment = document.createElement('div');
      document.body.appendChild(fragment);
      Drupal.detachBehaviors(fragment, drupalSettings);
      fragment.remove();
      window.scrollTo(0, 2500);
    JS);

    $this->assertJsCondition(
      $this->visible(),
      5000,
      'After an Ajax-shaped detach of a fragment holding no sentinel wrapper '
      . 'the button never appeared on scroll: detach() reached outside its '
      . 'context and disconnected the observer.',
    );
  }

  /**
   * Control: a detach whose context IS the wrapper ends the observer.
   *
   * The context itself is the case querySelector() cannot see, so it is the
   * one pinned here; detaching document.body is pinned by
   * BackToTopBehaviorTest.
   */
  public function testDetachOfTheWrapperItselfEndsTheObserver(): void {
    $this->openPage();

    $this->getSession()->executeScript(
      'Drupal.detachBehaviors('
      . 'document.querySelector(".apex-back-to-top-sentinel-wrapper"),'
      . ' drupalSettings);'
      . 'window.scrollTo(0, 2500);',
    );
    $this->assertJsCondition('window.scrollY > 2000');
    $this->getSession()->wait(500);

    $this->assertFalse(
      (bool) $this->getSession()->evaluateScript($this->visible()),
      'Detaching the sentinel wrapper itself left its observer connected.',
    );
    $this->assertFalse(
      (bool) $this->getSession()->evaluateScript(
        'document.querySelector(".apex-back-to-top-sentinel-wrapper")'
        . '.matches("[data-once~=\'apex-back-to-top\']")',
      ),
      'Detaching the wrapper itself did not remove its once() stamp, so a '
      . 'later attach could never re-initialize it.',
    );
  }

  /**
   * Loads the front page, waits for the behavior, makes the page scroll.
   */
  private function openPage(): void {
    $this->drupalGet('<front>');
    $this->assertNotNull(
      $this->assertSession()->waitForElement(
        'css',
        '.apex-back-to-top-sentinel-wrapper[data-once~="apex-back-to-top"]',
      ),
      'The behavior must claim the wrapper before anything is detached.',
    );

    $this->getSession()->executeScript(<<<'JS'
      var spacer = document.createElement('div');
      spacer.style.height = '4000px';
      document.body.appendChild(spacer);
    JS);
    $this->assertJsCondition(
      'document.documentElement.scrollHeight - window.innerHeight > 1000',
    );
    $this->assertFalse(
      (bool) $this->getSession()->evaluateScript($this->visible()),
      'At the top the button is hidden, so showing later is a change.',
    );
  }

  /**
   * The JS expression asserting the button carries its visible state.
   *
   * @return string
   *   A JavaScript boolean expression.
   */
  private function visible(): string {
    return 'document.querySelector("#apex-back-to-top")'
      . '.classList.contains("is-visible")';
  }

}
