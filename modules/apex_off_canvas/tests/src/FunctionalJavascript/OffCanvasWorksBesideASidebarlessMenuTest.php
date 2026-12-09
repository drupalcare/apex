<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_off_canvas\FunctionalJavascript;

use Drupal\Tests\apex\FunctionalJavascript\ApexThemeWebDriverTestBase;
use Drupal\Tests\apex_menu\Traits\ApexMenuFixtureTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Off-canvas still drives its panel where apex-menu-side.js loads for nothing.
 *
 * The off-canvas script stands down when `Drupal.behaviors.apexPrimarySideMenu`
 * or `Drupal.apexMenu.sideMenubarToggleNav` exists. apex-menu-side.js may
 * define them only when a `.apex-menu--type-sidebar` menu sits inside an
 * `.apex-offcanvas` panel. Here a sidebar-type menu is placed OUTSIDE the
 * panel, so apex-menu-side.js loads but owns no panel: off-canvas must keep
 * the panel working. If apex-menu-side.js ever defined its behavior
 * unconditionally, off-canvas would stand down and this goes red.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_off_canvas')]
#[RunTestsInSeparateProcesses]
final class OffCanvasWorksBesideASidebarlessMenuTest extends ApexThemeWebDriverTestBase {

  use ApexMenuFixtureTrait;

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = [
    'apex_off_canvas',
    'apex_menu',
    'menu_link_content',
  ];

  /**
   * The button that opens the panel.
   */
  private const OPEN_BUTTON = '.apex-menu__off-canvas-trigger--open > button';

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->createMenuTree();
    // The theme's own off-canvas sidebar menu would give side.js a panel.
    $this->removeThemeMenuBlocks();
    // A sidebar-type menu outside the panel loads apex-menu-side.js.
    $this->placeMenuBlock(['menu__type' => 'sidebar']);
    // Something in the off-canvas region, so the theme renders the panel and
    // its open button.
    $this->drupalPlaceBlock('system_powered_by_block', [
      'theme' => 'apex_theme',
      'region' => 'nav_offcanvas',
    ]);
  }

  /**
   * The panel opens, closes on Escape and hands focus back to its opener.
   */
  public function testOffCanvasDrivesThePanel(): void {
    $this->drupalGet('<front>');

    // Controls: side.js really loaded, and really owns nothing.
    $this->assertTrue(
      (bool) $this->getSession()->evaluateScript(
        "document.querySelector('script[src*=\"apex-menu-side.js\"]') !== null",
      ),
      'apex-menu-side.js did not load, so nothing here tests the stand-down.',
    );
    $this->assertNotNull(
      $this->assertSession()->waitForElement(
        'css',
        '#nav-offcanvas[data-once~="apex-offcanvas"]',
      ),
      'Off-canvas stood down: apex-menu-side.js claimed a panel it does not '
      . 'own.',
    );

    $this->click(self::OPEN_BUTTON);
    $this->assertJsCondition('Drupal.apex.offcanvas.isOpen === true');

    $this->getSession()->executeScript(
      "document.dispatchEvent(new KeyboardEvent('keydown', "
      . "{key: 'Escape', bubbles: true}));",
    );
    $this->assertJsCondition('Drupal.apex.offcanvas.isOpen === false');
    $this->assertTrue(
      (bool) $this->getSession()->evaluateScript(
        'document.activeElement === document.querySelector('
        . json_encode(self::OPEN_BUTTON) . ')',
      ),
      'Escape did not return focus to the open button.',
    );
  }

}
