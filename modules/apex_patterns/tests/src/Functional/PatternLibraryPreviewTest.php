<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_patterns\Functional;

use Drupal\user\RoleInterface;
use Drupal\Tests\apex\Functional\ApexThemeBrowserTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The bare preview page for the width frames: access, 404, no site chrome.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_patterns')]
#[RunTestsInSeparateProcesses]
final class PatternLibraryPreviewTest extends ApexThemeBrowserTestBase {

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex_patterns', 'toolbar'];

  /**
   * The preview under test.
   */
  private const PATH = 'apex/patterns/library/actions/preview';

  /**
   * Without the permissions the preview is refused.
   */
  public function testAnonymousAndMissingPermissionAreForbidden(): void {
    $this->drupalGet(self::PATH);
    $this->assertSession()->statusCodeEquals(403);
    // Media grants `view media` to every authenticated user on install, so
    // take it away to leave this user with only `view apex pattern library`.
    // As user_role_revoke_permissions() did (deprecated in 11.5).
    $this->container->get('entity_type.manager')->getStorage('user_role')
      ->loadOverrideFree(RoleInterface::AUTHENTICATED_ID)
      ->revokePermission('view media')
      ->trustData()
      ->save();
    $this->drupalLogin($this->drupalCreateUser(['view apex pattern library']));
    $this->drupalGet(self::PATH);
    $this->assertSession()->statusCodeEquals(403);
  }

  /**
   * The library and the patterns page have separate permissions.
   */
  public function testLibraryAndPatternsPagePermissionsAreSeparate(): void {
    $this->drupalLogin($this->drupalCreateUser(['view apex pattern library', 'view media']));
    $this->drupalGet('apex/patterns');
    $this->assertSession()->statusCodeEquals(403);
    $this->drupalLogin($this->drupalCreateUser(['view apex patterns', 'view media']));
    $this->drupalGet('apex/patterns/library');
    $this->assertSession()->statusCodeEquals(403);
    $this->drupalGet(self::PATH);
    $this->assertSession()->statusCodeEquals(403);
  }

  /**
   * An unknown group or region is a 404, as on the group page.
   */
  public function testUnknownGroupOrRegionIsNotFound(): void {
    $this->drupalLogin($this->drupalCreateUser(['view apex pattern library', 'view media']));
    $this->drupalGet('apex/patterns/library/nope/preview');
    $this->assertSession()->statusCodeEquals(404);
    $this->drupalGet(self::PATH, ['query' => ['region' => 'nope']]);
    $this->assertSession()->statusCodeEquals(404);
  }

  /**
   * The page keeps .apex-page and shows no toolbar, even for a toolbar user.
   */
  public function testBareChromeKeepsApexPageAndDropsToolbar(): void {
    $this->drupalLogin($this->drupalCreateUser([
      'view apex pattern library',
      'view media',
      'access toolbar',
    ]));
    $this->drupalGet(self::PATH, ['query' => ['region' => 'content']]);
    $assert = $this->assertSession();
    $assert->statusCodeEquals(200);
    $assert->elementExists('css', '.apex-page .apex-patterns-library__items');
    $assert->elementNotExists('css', '#toolbar-administration');
    $assert->elementNotExists('css', '.apex-patterns-library__regions');
    // The group page, by contrast, still has the toolbar.
    $this->drupalGet('apex/patterns/library/actions');
    $assert->elementExists('css', '#toolbar-administration');
  }

  /**
   * The preview varies by the region parameter, like the group page.
   */
  public function testPreviewVariesByRegion(): void {
    $this->drupalLogin($this->drupalCreateUser(['view apex pattern library', 'view media']));
    $this->drupalGet(self::PATH);
    $this->assertSession()->responseHeaderContains('X-Drupal-Cache-Contexts', 'url.query_args:region');
  }

}
