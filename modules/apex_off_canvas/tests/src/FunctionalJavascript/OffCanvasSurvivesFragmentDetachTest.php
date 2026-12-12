<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_off_canvas\FunctionalJavascript;

use Drupal\Tests\apex\FunctionalJavascript\ApexThemeWebDriverTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Escape still closes the panel after a detach of an unrelated fragment.
 *
 * Core defaults the detach trigger to 'unload' (core/misc/drupal.js), and
 * Ajax, BigPipe and dialog close detach fragments with that default. The
 * behavior used to abort its document and window listeners on any 'unload',
 * so one fragment swap left the panel without Escape, outside-click or
 * bfcache handling. The teardown now runs only when the detached context
 * holds `#nav-offcanvas`.
 *
 * `apex_menu` is absent for the reason OffCanvasBehaviorTest gives: it would
 * make this module stand down.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_off_canvas')]
#[RunTestsInSeparateProcesses]
final class OffCanvasSurvivesFragmentDetachTest extends ApexThemeWebDriverTestBase {

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex_off_canvas'];

  /**
   * {@inheritdoc}
   *
   * The theme renders the panel and this module's library only when
   * `page.nav_offcanvas` has content, and its own off-canvas block ships
   * disabled, so the region needs a block of its own.
   */
  protected function setUp(): void {
    parent::setUp();

    $this->drupalPlaceBlock('system_powered_by_block', [
      'theme' => 'apex_theme',
      'region' => 'nav_offcanvas',
    ]);
  }

  /**
   * A detach of a fragment without the panel keeps the Escape listener.
   */
  public function testUnrelatedFragmentDetachKeepsEscape(): void {
    $this->openPage();

    $this->getSession()->executeScript(<<<'JS'
      var fragment = document.createElement('div');
      document.body.appendChild(fragment);
      Drupal.detachBehaviors(fragment, drupalSettings);
      fragment.remove();
    JS);

    $this->click('.apex-menu__off-canvas-trigger--open > button');
    $this->assertJsCondition('Drupal.apex.offcanvas.isOpen === true');

    $this->pressEscape();
    $this->assertJsCondition(
      'Drupal.apex.offcanvas.isOpen === false',
      5000,
      'After an Ajax-shaped detach of a fragment holding no #nav-offcanvas, '
      . 'Escape no longer closed the panel: the document listeners were '
      . 'aborted by a detach that was not about them.',
    );
  }

  /**
   * Control: a detach of the context holding the panel ends the listeners.
   *
   * The flag is forced because closing through the button would also flip
   * it; only the Escape listener can flip it back here.
   */
  public function testDetachHoldingThePanelEndsTheListeners(): void {
    $this->openPage();

    $this->getSession()->executeScript(
      'Drupal.detachBehaviors(document.body, drupalSettings);'
      . 'Drupal.apex.offcanvas.isOpen = true;',
    );
    $this->pressEscape();
    $this->getSession()->wait(500);

    $this->assertTrue(
      (bool) $this->getSession()
        ->evaluateScript('Drupal.apex.offcanvas.isOpen === true'),
      'Detaching the context that holds #nav-offcanvas left the document '
      . 'keydown listener behind.',
    );
  }

  /**
   * A trigger button swapped in by a fragment still opens the panel.
   *
   * The open button lives in the header, outside the panel. When a fragment
   * holding it is replaced, the new button must be bound by the fragment's
   * own attach, and ARIA state must be written to the button now on the
   * page, not to the one the panel cached when it initialized.
   */
  public function testSwappedTriggerButtonOpensThePanel(): void {
    $this->openPage();

    $this->getSession()->executeScript(<<<'JS'
      var old = document.querySelector('.apex-menu__off-canvas-trigger--open > button');
      var wrapper = old.parentElement;
      Drupal.detachBehaviors(wrapper, drupalSettings);
      var fresh = old.cloneNode(true);
      fresh.setAttribute('data-test-swapped', '1');
      wrapper.replaceChild(fresh, old);
      Drupal.attachBehaviors(wrapper, drupalSettings);
    JS);

    $this->click('.apex-menu__off-canvas-trigger--open > button[data-test-swapped]');
    $this->assertJsCondition(
      'Drupal.apex.offcanvas.isOpen === true',
      5000,
      'A trigger button swapped in by a fragment was never bound, so it no '
      . 'longer opens the panel.',
    );
    $this->assertSame(
      'true',
      $this->getSession()->getPage()
        ->find('css', '.apex-menu__off-canvas-trigger--open > button[data-test-swapped]')
        ->getAttribute('aria-expanded'),
      'aria-expanded was written to the cached, detached button instead of '
      . 'the one on the page.',
    );
  }

  /**
   * A detach of the OPEN panel closes it before releasing it.
   *
   * Otherwise the page keeps its scroll locked and the open button, outside
   * the detached context, keeps announcing aria-expanded="true".
   */
  public function testDetachOfTheOpenPanelRestoresThePage(): void {
    $this->openPage();
    $this->click('.apex-menu__off-canvas-trigger--open > button');
    $this->assertJsCondition('Drupal.apex.offcanvas.isOpen === true');

    $this->getSession()->executeScript(
      "Drupal.detachBehaviors(document.querySelector('#nav-offcanvas'), drupalSettings);",
    );

    $this->assertSame(
      '',
      $this->getSession()->evaluateScript('document.body.style.overflow'),
      'Detaching the open panel left the page scroll locked.',
    );
    $this->assertSame(
      'false',
      $this->getSession()->getPage()
        ->find('css', '.apex-menu__off-canvas-trigger--open > button')
        ->getAttribute('aria-expanded'),
      'Detaching the open panel left the open button announcing '
      . 'aria-expanded="true".',
    );
    $this->assertFalse(
      (bool) $this->getSession()->evaluateScript('Drupal.apex.offcanvas.isOpen'),
    );
  }

  /**
   * Loads the front page and waits for the behavior to claim the panel.
   */
  private function openPage(): void {
    $this->drupalGet('<front>');
    $this->assertNotNull(
      $this->assertSession()
        ->waitForElement('css', '#nav-offcanvas[data-once~="apex-offcanvas"]'),
      'The behavior must claim the panel before anything can be detached.',
    );
  }

  /**
   * Dispatches an Escape keydown on the document, where the module binds it.
   */
  private function pressEscape(): void {
    $this->getSession()->executeScript(
      "document.dispatchEvent(new KeyboardEvent('keydown', "
      . "{key: 'Escape', bubbles: true}));",
    );
  }

}
