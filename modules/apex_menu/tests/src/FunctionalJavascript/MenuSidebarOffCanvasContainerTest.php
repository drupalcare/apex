<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_menu\FunctionalJavascript;

use Drupal\Tests\apex\FunctionalJavascript\ApexThemeWebDriverTestBase;
use Drupal\Tests\apex_menu\Traits\ApexMenuFixtureTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The sidebar menu finds its container relative to the block.
 *
 * It does not use the theme's literal id.
 *
 * `apex-menu-side.js` anchors on `.apex-menu--type-sidebar` (the wrapper
 * apex_menu renders for this type) and walks up to the nearest
 * `.apex-offcanvas` ancestor (see `SidebarOffCanvasContainerDriftTest`).
 * Under `apex_theme` that ancestor is still `#nav-offcanvas`, so this test
 * cannot show id-independence (that needs a second theme fixture outside
 * apex_menu's tree). It proves the relative lookup still finds the real
 * container and the panel still opens and closes on the configuration every
 * APEX site ships.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_menu')]
#[RunTestsInSeparateProcesses]
final class MenuSidebarOffCanvasContainerTest extends ApexThemeWebDriverTestBase {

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
   * The button that opens the panel.
   */
  private const OPEN_BUTTON = '.apex-menu__off-canvas-trigger--open > button';

  /**
   * The button that closes the panel.
   */
  private const CLOSE_BUTTON = '.apex-menu__off-canvas-trigger--close > button';

  /**
   * A sidebar-type block opens and closes via the relative lookup.
   *
   * The theme's own off-canvas block is removed first so the panel holds
   * exactly one `.apex-menu--type-sidebar` wrapper, the lookup's anchor.
   */
  public function testSidebarMenuOpensAndClosesInTheOffCanvasRegion(): void {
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

    $this->drupalGet('<front>');
    $assert = $this->assertSession();

    // once() marks the panel the relative lookup resolved, proving the code
    // path ran and not just that the markup is present.
    $panel = $assert->waitForElement(
      'css',
      self::PANEL . '[data-once~="apex-sidebar-init"]',
    );
    self::assertNotNull(
      $panel,
      'apexPrimarySideMenu did not attach to the off-canvas panel -- the '
      . 'relative container lookup did not find it.',
    );
    self::assertFalse($panel->hasClass('is-toggled'));

    $this->click(self::OPEN_BUTTON);
    $assert->waitForElement('css', self::PANEL . '.is-toggled');
    self::assertSame(
      'true',
      $this->getSession()->getPage()
        ->find('css', self::OPEN_BUTTON)
        ->getAttribute('aria-expanded'),
    );

    $this->click(self::CLOSE_BUTTON);
    $assert->waitForElementRemoved('css', self::PANEL . '.is-toggled');
    self::assertSame(
      'false',
      $this->getSession()->getPage()
        ->find('css', self::OPEN_BUTTON)
        ->getAttribute('aria-expanded'),
    );
  }

}
