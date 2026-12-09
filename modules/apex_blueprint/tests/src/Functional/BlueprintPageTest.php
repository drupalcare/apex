<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_blueprint\Functional;

use Drupal\Tests\apex\Functional\ApexThemeBrowserTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The public blueprint page: access, the APEX-only rule, and cacheability.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_blueprint')]
#[RunTestsInSeparateProcesses]
final class BlueprintPageTest extends ApexThemeBrowserTestBase {

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex_blueprint'];

  /**
   * The page under test.
   */
  private const PATH = 'apex/blueprint';

  /**
   * The permission the route requires.
   */
  private const PERMISSION = 'view apex blueprint';

  /**
   * Without the permission the page is refused, anonymous or logged in.
   */
  public function testWithoutThePermissionItIsForbidden(): void {
    $this->drupalGet(self::PATH);
    $this->assertSession()->statusCodeEquals(403);

    $this->drupalLogin($this->drupalCreateUser(['access content']));
    $this->drupalGet(self::PATH);
    $this->assertSession()->statusCodeEquals(403);
  }

  /**
   * With the permission it is a standalone document listing every region.
   *
   * Owner, 2026-10-04: the page is "completely out of Drupal" — no theme
   * markup, no toolbar, no script — and indexable: its own description,
   * canonical, social cards and structured data.
   */
  public function testWithThePermissionItIsAStandaloneDocument(): void {
    $this->drupalLogin($this->drupalCreateUser([self::PERMISSION]));
    $this->drupalGet(self::PATH);
    $this->assertSession()->statusCodeEquals(200);
    $assert = $this->assertSession();

    // Nothing of the site's theme or Drupal's page is in it.
    $assert->elementNotExists('css', '.apex-page');
    $assert->elementNotExists('css', '#toolbar-administration');
    $assert->elementNotExists('css', 'script:not([type="application/ld+json"])');

    // One heading per level, and the three landmarks.
    $assert->elementsCount('css', 'h1', 1);
    foreach (['body > header', 'body > main', 'body > footer'] as $landmark) {
      $assert->elementsCount('css', $landmark, 1);
    }

    // What a search engine and a social card read.
    $assert->elementExists('css', 'meta[name="description"][content]');
    $assert->elementExists('css', 'meta[name="robots"][content*="index"]');
    $assert->elementExists('css', 'link[rel="canonical"][href$="' . self::PATH . '"]');
    $assert->elementExists('css', 'meta[property="og:title"]');
    $ldJson = $this->getSession()->getPage()->find('css', 'script[type="application/ld+json"]');
    $this->assertNotNull($ldJson);
    $data = json_decode($ldJson->getHtml(), TRUE);
    $this->assertIsArray($data, 'The structured data is not valid JSON.');
    $this->assertSame('WebPage', $data['@type']);

    // Every region in the roster is on the page.
    $provider = $this->container->get('apex.regions_provider');
    foreach ($provider->getAllRegions() as $id) {
      $assert->elementExists('css', sprintf('[data-region="%s"]', $id));
    }

    // Containers state their collapse breakpoint.
    $assert->elementsCount('css', '.bp-container__breakpoint', 4);

    // The APEX credit does not pass ranking (Google: template link schemes).
    $assert->elementExists('css', '.bp-foot__credit a[rel~="nofollow"]');
  }

  /**
   * The response names the config it was built from.
   */
  public function testItCarriesItsCacheTags(): void {
    $this->drupalLogin($this->drupalCreateUser([self::PERMISSION]));
    $this->drupalGet(self::PATH);
    $this->assertSession()->statusCodeEquals(200);

    $tags = explode(' ', (string) $this->getSession()->getResponseHeader('X-Drupal-Cache-Tags'));
    foreach (['config:apex_theme.settings', 'config:apex.regions'] as $tag) {
      $this->assertContains($tag, $tags);
    }

    $contexts = (string) $this->getSession()->getResponseHeader('X-Drupal-Cache-Contexts');
    $this->assertStringContainsString('theme', $contexts);
  }

  /**
   * Under a non-APEX default theme the page does not exist (rule 12b).
   *
   * Positive control first: the same user gets 200 under apex_theme, so the
   * 404 can only come from the theme switch.
   */
  public function testUnderANonApexThemeItIsNotFound(): void {
    $this->drupalLogin($this->drupalCreateUser([self::PERMISSION]));
    $this->drupalGet(self::PATH);
    $this->assertSession()->statusCodeEquals(200);

    $this->config('system.theme')->set('default', 'stark')->save();
    $this->drupalGet(self::PATH);
    $this->assertSession()->statusCodeEquals(404);
    $this->assertSession()->elementNotExists('css', '.apex-blueprint-page');
  }

}
