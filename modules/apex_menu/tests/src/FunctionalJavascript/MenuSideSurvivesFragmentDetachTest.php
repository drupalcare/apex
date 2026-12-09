<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_menu\FunctionalJavascript;

use Drupal\Tests\apex\FunctionalJavascript\ApexThemeWebDriverTestBase;
use Drupal\Tests\apex_menu\Traits\ApexMenuFixtureTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The sidebar panel keeps Escape through a fragment detach.
 *
 * Core defaults the detach trigger to 'unload' (core/misc/drupal.js), and
 * Ajax, BigPipe and dialog close detach fragments with that default.
 * `apex-menu-side.js` used to remove its document listeners and unregister
 * on any 'unload', so one fragment swap left an open panel without Escape,
 * focus trap or outside click. The page-level teardown now runs only when
 * the detached context holds the panel, and it releases the panel's once()
 * marks so a re-attach wires it again.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_menu')]
#[RunTestsInSeparateProcesses]
final class MenuSideSurvivesFragmentDetachTest extends ApexThemeWebDriverTestBase {

  use ApexMenuFixtureTrait;

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex_menu', 'menu_link_content'];

  /**
   * The panel `_nav-offcanvas.html.twig` renders.
   */
  private const PANEL = '#nav-offcanvas';

  /**
   * The button that opens the panel, in the header outside it.
   */
  private const OPEN_BUTTON = '.apex-menu__off-canvas-trigger--open > button';

  /**
   * The button that closes the panel, inside it.
   */
  private const CLOSE_BUTTON = '.apex-menu__off-canvas-trigger--close > button';

  /**
   * True once no operation holds any menu.
   */
  private const SETTLED = 'Drupal.apexMenu.menuState.activeOperations.size === 0';

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->createMenuTree();
    $this->removeThemeMenuBlocks();
    $this->drupalPlaceBlock('apex_menu_block:main', [
      'id' => 'apex_menu_test',
      'theme' => 'apex_theme',
      'region' => 'nav_offcanvas',
      'label' => 'Test sidebar menu',
      'label_display' => FALSE,
      'menu__type' => 'sidebar',
    ]);
  }

  /**
   * A detach of an unrelated fragment keeps Escape on the open panel.
   */
  public function testUnrelatedFragmentDetachKeepsEscape(): void {
    $this->openPage();
    $this->click(self::OPEN_BUTTON);
    $this->assertSession()->waitForElement('css', self::PANEL . '.is-toggled');

    $this->getSession()->executeScript(<<<'JS'
      var fragment = document.createElement('div');
      document.body.appendChild(fragment);
      Drupal.detachBehaviors(fragment, drupalSettings);
      fragment.remove();
    JS);

    $this->pressEscape();
    $this->assertTrue(
      $this->assertSession()->waitForElementRemoved('css', self::PANEL . '.is-toggled'),
      'After an Ajax-shaped detach of a fragment holding no panel, Escape no '
      . 'longer closed it: the document listeners were removed by a detach '
      . 'that was not about them.',
    );
  }

  /**
   * Control: a detach of the open panel closes it and ends its listeners.
   *
   * The panel is closed before it is released, so no trigger outside the
   * detached context is left announcing aria-expanded="true". trapFocus()
   * cancels Tab on the document, so an uncancelled Tab shows the trap ended.
   */
  public function testDetachHoldingThePanelEndsTheListeners(): void {
    $this->openPage();
    $this->click(self::OPEN_BUTTON);
    $this->assertNotNull(
      $this->assertSession()->waitForElement('css', self::PANEL . '.is-toggled'),
    );
    $this->assertJsCondition(self::SETTLED);

    $trapped = $this->getSession()->evaluateScript(
      '(function () {'
      . 'Drupal.detachBehaviors(document.querySelector('
      . json_encode(self::PANEL) . '), drupalSettings);'
      . "var e = new KeyboardEvent('keydown', {key: 'Tab', bubbles: true, cancelable: true});"
      . 'document.dispatchEvent(e);'
      . 'return e.defaultPrevented;'
      . '})()',
    );

    $this->assertFalse(
      (bool) $trapped,
      'The focus trap outlived a detach of the panel that owns it.',
    );
    $this->assertSession()->elementNotExists('css', self::PANEL . '.is-toggled');
    $this->assertSame(
      'false',
      $this->getSession()->getPage()->find('css', self::OPEN_BUTTON)
        ->getAttribute('aria-expanded'),
      'Detaching the open panel left the open button outside it announcing '
      . 'aria-expanded="true" for a panel that is gone.',
    );
    $this->assertSession()->elementNotExists(
      'css',
      self::PANEL . '[data-once~="apex-sidebar-init"]',
    );
  }

  /**
   * An unrelated attach does not re-initialize a released panel.
   *
   * The once() helper ignores its context for an Element, so the old
   * `once(id, panel, context)` claimed the panel on ANY attach after its
   * release.
   */
  public function testUnrelatedAttachDoesNotReinitializeAReleasedPanel(): void {
    $this->openPage();

    $this->getSession()->executeScript(<<<'JS'
      var panel = document.querySelector('#nav-offcanvas');
      Drupal.detachBehaviors(panel, drupalSettings);
      var fragment = document.createElement('div');
      document.body.appendChild(fragment);
      Drupal.attachBehaviors(fragment, drupalSettings);
      fragment.remove();
    JS);

    $this->assertSession()->elementNotExists(
      'css',
      self::PANEL . '[data-once~="apex-sidebar-init"]',
    );
    $this->assertFalse(
      (bool) $this->getSession()->evaluateScript(
        "Drupal.apexMenu.menuState.activeComponents.has('sidebar')",
      ),
      'An attach of a fragment holding no panel registered the sidebar again.',
    );
  }

  /**
   * A fragment that replaces the panel gets a wired panel.
   *
   * The panel used to be found once at load, so a replacement was never
   * driven: the open button kept toggling the detached node.
   */
  public function testReplacedPanelIsWired(): void {
    $this->openPage();

    $this->getSession()->executeScript(<<<'JS'
      var old = document.querySelector('#nav-offcanvas');
      Drupal.detachBehaviors(old, drupalSettings);
      var fresh = old.cloneNode(true);
      fresh.setAttribute('data-test-replaced', '1');
      old.parentNode.replaceChild(fresh, old);
      Drupal.attachBehaviors(fresh, drupalSettings);
    JS);
    $replaced = self::PANEL . '[data-test-replaced]';
    $this->assertNotNull(
      $this->assertSession()->waitForElement(
        'css',
        $replaced . '[data-once~="apex-sidebar-init"]',
      ),
      'The replacement panel was never initialized.',
    );

    $this->click(self::OPEN_BUTTON);
    $this->assertNotNull(
      $this->assertSession()->waitForElement('css', $replaced . '.is-toggled'),
      'The open button does not open the replacement panel.',
    );
    $this->assertJsCondition(
      'document.querySelector(' . json_encode($replaced)
      . ').contains(document.activeElement)',
      5000,
      'Opening the replacement panel did not move focus into it.',
    );
    $this->assertJsCondition(self::SETTLED);
    $this->pressEscape();
    $this->assertTrue(
      $this->assertSession()->waitForElementRemoved('css', $replaced . '.is-toggled'),
      'Escape does not close the replacement panel.',
    );
  }

  /**
   * A release then a re-attach wires the panel again.
   *
   * The close button sits inside the panel, so the release removes its
   * listener; without its once() mark released too, the re-attach would
   * skip it and the panel could be opened but never closed by its button.
   */
  public function testReattachWiresThePanelAgain(): void {
    $this->openPage();

    $this->getSession()->executeScript(
      'var panel = document.querySelector(' . json_encode(self::PANEL) . ');'
      . 'Drupal.detachBehaviors(panel, drupalSettings);'
      . 'Drupal.attachBehaviors(panel, drupalSettings);',
    );
    $this->assertNotNull(
      $this->assertSession()->waitForElement(
        'css',
        self::PANEL . '[data-once~="apex-sidebar-init"]',
      ),
      'The re-attach did not claim the panel again.',
    );

    $this->click(self::OPEN_BUTTON);
    $this->assertNotNull(
      $this->assertSession()->waitForElement('css', self::PANEL . '.is-toggled'),
      'The open button no longer opens the panel after a re-attach.',
    );
    $this->click(self::CLOSE_BUTTON);
    $this->assertTrue(
      $this->assertSession()->waitForElementRemoved('css', self::PANEL . '.is-toggled'),
      'The close button inside the re-attached panel no longer closes it.',
    );

    $this->click(self::OPEN_BUTTON);
    $this->assertNotNull(
      $this->assertSession()->waitForElement('css', self::PANEL . '.is-toggled'),
      'The re-attached panel did not open a second time.',
    );
    $this->pressEscape();
    $this->assertTrue(
      $this->assertSession()->waitForElementRemoved('css', self::PANEL . '.is-toggled'),
      'Escape no longer closes the re-attached panel.',
    );
  }

  /**
   * An open button swapped in by a fragment still opens the panel.
   *
   * The open button lives in the header, outside the panel. When a fragment
   * holding it is replaced, the new button must be bound by the fragment's
   * own attach, and ARIA state must be written to the button now on the
   * page, not to one listed when the script loaded.
   */
  public function testSwappedOpenButtonOpensThePanel(): void {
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

    $swapped = self::OPEN_BUTTON . '[data-test-swapped]';
    $this->click($swapped);
    $this->assertNotNull(
      $this->assertSession()->waitForElement('css', self::PANEL . '.is-toggled'),
      'An open button swapped in by a fragment was never bound, so it no '
      . 'longer opens the panel.',
    );
    $this->assertSame(
      'true',
      $this->getSession()->getPage()->find('css', $swapped)
        ->getAttribute('aria-expanded'),
      'aria-expanded was written to the load-time, detached button instead '
      . 'of the one on the page.',
    );
  }

  /**
   * Loads the front page and waits for the behavior to claim the panel.
   */
  private function openPage(): void {
    $this->drupalGet('<front>');
    $this->assertNotNull(
      $this->assertSession()->waitForElement(
        'css',
        self::PANEL . '[data-once~="apex-sidebar-init"]',
      ),
      'The behavior must claim the panel before anything can be detached.',
    );
  }

  /**
   * Dispatches an Escape keydown on the document, where the behavior binds it.
   */
  private function pressEscape(): void {
    $this->getSession()->executeScript(
      "document.dispatchEvent(new KeyboardEvent('keydown', "
      . "{key: 'Escape', bubbles: true}));",
    );
  }

}
