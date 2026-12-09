<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_layout_builder\Functional;

use Drupal\Tests\apex\Functional\ApexThemeBrowserTestBase;
use Drupal\Tests\apex_layout_builder\Traits\LayoutBuilderSectionTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The Layout Builder admin styles load under an APEX theme and nowhere else.
 *
 * `ApexLayoutBuilderHooks::pageAttachments()` is a module hook, so it runs
 * for every theme. The owner decided (2026-10-10) that the styles, which read
 * APEX tokens, are not loaded under Olivero or any other non-APEX theme.
 *
 * Core forces `_admin_route: FALSE` on the main Layout Builder page
 * (`OverridesSectionStorage::buildRoutes()`), so it renders in the default
 * theme; the two tests differ only in which theme that is.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_layout_builder')]
#[RunTestsInSeparateProcesses]
final class LayoutBuilderAdminCssThemeScopeTest extends ApexThemeBrowserTestBase {

  use LayoutBuilderSectionTrait;

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex_layout_builder', 'layout_builder', 'node'];

  /**
   * The stylesheet the hook attaches through `apex_layout_builder/admin`.
   */
  private const ADMIN_CSS = 'css/admin/admin-layout-builder.css';

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->enableLayoutOverrides();
  }

  /**
   * POSITIVE: under the APEX theme the Layout Builder page gets the styles.
   */
  public function testAdminCssLoadsUnderAnApexTheme(): void {
    $this->visitLayoutPage();

    $this->assertSession()->responseContains(self::ADMIN_CSS);
  }

  /**
   * NEGATIVE: under a non-APEX default theme the styles are absent.
   */
  public function testAdminCssIsAbsentUnderANonApexTheme(): void {
    $this->config('system.theme')->set('default', 'stark')->save();
    $this->rebuildAll();

    $this->visitLayoutPage();

    $this->assertSession()->responseNotContains(self::ADMIN_CSS);
  }

  /**
   * Opens a node's Layout Builder page and proves it is that page.
   *
   * Without the status and button checks a "not contains" could pass on an
   * access-denied or error page.
   */
  private function visitLayoutPage(): void {
    $node = $this->createLayoutNode();
    $this->loginAsLayoutAdmin();
    $this->drupalGet('node/' . $node->id() . '/layout');

    $assert = $this->assertSession();
    $assert->statusCodeEquals(200);
    $assert->buttonExists('Save layout');
  }

}
