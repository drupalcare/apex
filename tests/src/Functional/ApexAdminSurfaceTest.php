<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Functional;

use Drupal\Tests\BrowserTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The parent module's admin surface: the APEX section, its link and help.
 *
 * The parent ships no settings form of its own. What it does ship is the
 * /admin/config/apex section that every sub-module hangs its own settings page
 * under, the menu link that makes that section reachable, and a help page. If
 * the section or its link regresses, every sub-module's UI drops out of the
 * admin menu at once.
 *
 * Deliberately a plain BrowserTestBase, not ApexThemeBrowserTestBase: this is
 * admin-theme surface, so installing apex_theme and its 22 module dependencies
 * would buy nothing and cost the whole fixture. Pay for the theme fixture only
 * when the assertion is about an APEX-rendered front-end page.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex')]
#[RunTestsInSeparateProcesses]
final class ApexAdminSurfaceTest extends BrowserTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['apex', 'help'];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * The section is closed until a sub-module registers a page under it.
   *
   * The parent alone does not open /admin/config/apex: core adds
   * `_access_admin_menu_block_page` to any route served by
   * SystemController::systemAdminMenuBlockPage, which denies access while the
   * section has no accessible child links. A site with the engine but no
   * features sees a 403 and no dangling APEX link on /admin/config; the parent
   * owns the container, sub-modules own the contents.
   */
  public function testAdminSectionIsClosedWithoutSubModules(): void {
    $assert = $this->assertSession();

    // The section is permission-gated first: anonymous never reaches it.
    $this->drupalGet('admin/config/apex');
    $assert->statusCodeEquals(403);

    $this->drupalLogin($this->drupalCreateUser([
      'access administration pages',
      'administer site configuration',
    ]));

    $this->drupalGet('admin/config/apex');
    $assert->statusCodeEquals(403);

    $this->drupalGet('admin/config');
    $assert->statusCodeEquals(200);
    $assert->linkNotExists('APEX');
  }

  /**
   * Installing a sub-module opens the section and lists its page.
   *
   * The other half of the same contract: apex.links.menu.yml declares the
   * parent link, and a sub-module's own links.menu.yml sets `parent:
   * apex.admin`. This asserts the two halves actually meet — the mechanism by
   * which every APEX feature becomes reachable from the admin menu.
   */
  public function testAdminSectionOpensWhenASubModuleRegistersAPage(): void {
    $this->container->get('module_installer')->install(['apex_schemes']);
    $this->rebuildAll();

    $this->drupalLogin($this->drupalCreateUser([
      'access administration pages',
      'administer site configuration',
      'view color schemes',
    ]));

    $assert = $this->assertSession();

    $this->drupalGet('admin/config');
    $assert->statusCodeEquals(200);
    $assert->linkExists('APEX');

    $this->drupalGet('admin/config/apex');
    $assert->statusCodeEquals(200);
    $assert->linkExists('Color Schemes');
  }

  /**
   * The help page renders the hook_help() body.
   */
  public function testHelpPageRenders(): void {
    $this->drupalLogin($this->drupalCreateUser(['access help pages']));
    $this->drupalGet('admin/help/apex');

    $assert = $this->assertSession();
    $assert->statusCodeEquals(200);
    $assert->pageTextContains('Theme Detection');
    $assert->pageTextContains('Service-Based Architecture');
  }

}
