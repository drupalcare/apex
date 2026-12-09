<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_menu_icon\Functional;

use Drupal\Tests\BrowserTestBase;
use Drupal\Tests\apex_menu_icon\Traits\ApexMenuIconFixtureTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Icons and their display settings reach a page under a non-APEX theme.
 *
 * `ApexMenuIconHooks::pageAttachments()` is listed in
 * `CoreTemplateHooksAreThemeGuardedTest::DELIBERATELY_THEME_AGNOSTIC`: the
 * CSS it injects styles `.apex-menu__icon`, which an `apex_menu_block`
 * renders under any theme (apex_menu has no theme gate). This test is the
 * evidence for that entry: under stark the icon span renders AND the changed
 * display settings are injected. If either half ever needs an APEX theme,
 * this goes red and the entry must move to a guard.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_menu_icon')]
#[RunTestsInSeparateProcesses]
final class MenuIconUnderStarkTest extends BrowserTestBase {

  use ApexMenuIconFixtureTrait;

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex_menu_icon', 'menu_link_content', 'block'];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * Under stark, an opted-in icon renders and its display CSS is injected.
   */
  public function testIconAndDisplayCssReachAStarkPage(): void {
    $this->config('apex_menu_icon.settings')
      ->set('icon_gap', 20)
      ->set('enable_transitions', FALSE)
      ->save();
    $this->enableIconsOn('main');
    $this->createIconLink('Iconned', $this->iconPayload());
    $this->drupalPlaceBlock('apex_menu_block:main', [
      'id' => 'apex_menu_icon_stark',
      'theme' => 'stark',
      'region' => 'content',
      'label_display' => FALSE,
    ]);

    $this->drupalGet('user/register');
    $this->assertSession()->statusCodeEquals(200);

    $page = $this->getSession()->getPage();
    self::assertNotNull(
      $page->find('css', '.apex-menu__icon svg'),
      'No icon span rendered under stark.',
    );

    $style = $page->find('css', 'style[data-apex-menu-icon="display"]');
    self::assertNotNull($style, 'No display CSS was injected under stark.');
    self::assertStringContainsString(
      '--apex-menu-icon-gap:20px',
      $style->getText(),
    );
  }

}
