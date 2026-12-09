<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_schemes\Functional;

use Drupal\apex_schemes\Entity\ColorSchemeRule;
use Drupal\Tests\apex\Functional\ApexThemeBrowserTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The Color Scheme Rule admin surface: who reaches it, and what it writes.
 *
 * The rules are config entities, but ColorSchemeRuleAccessCheck::applies()
 * claims every /admin/config/apex/color-scheme-rules path and refuses it
 * unless the site's default theme is APEX-based, so under `stark` every route
 * is a 403; the theme fixture is installed for that gate, not for storage.
 *
 * The methods cover the theme gate, the permission gate (an OR-list of four
 * permissions the routes never name) and the admin UI's writes, all of which
 * are forms: the reorder form, and the edit form as the only admin-UI writer
 * of a rule's status (the apex_ai_bridge ToggleSchemeRule tool and the
 * rule-test Drush commands also set it, outside the admin UI).
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_schemes')]
#[RunTestsInSeparateProcesses]
final class ColorSchemeRuleAdminTest extends ApexThemeBrowserTestBase {

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex_schemes', 'block'];

  /**
   * The collection path, which is also the draggable reorder form.
   */
  private const COLLECTION = 'admin/config/apex/color-scheme-rules';

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    ColorSchemeRule::create([
      'id' => 'front_page',
      'label' => 'Front page rule',
      'status' => TRUE,
      'weight' => 0,
      'scheme_category' => 'classic',
      'scheme_id' => 'apex-charcoal-gray',
      'scheme_mode' => 'light',
      'ground_set' => 'neutral',
      'conjunction' => 'and',
      'conditions' => [],
    ])->save();
  }

  /**
   * Every rule route is refused unless an APEX theme is the site default.
   *
   * The check runs isApexBasedTheme() against system.theme:default, not the
   * rendering (admin) theme. Switching the default away must close the surface
   * for an administrator and switching back must reopen it; system.theme is a
   * cacheable dependency so the second half is not served stale.
   */
  public function testRuleAdminIsGatedOnAnApexDefaultTheme(): void {
    $assert = $this->assertSession();
    $this->drupalLogin($this->drupalCreateUser([
      'administer color scheme rules',
      'create color scheme rules',
    ]));

    $paths = [
      self::COLLECTION,
      self::COLLECTION . '/add',
      self::COLLECTION . '/front_page/edit',
      self::COLLECTION . '/front_page/delete',
    ];

    foreach ($paths as $path) {
      $this->drupalGet($path);
      $assert->statusCodeEquals(200);
    }

    $this->config('system.theme')->set('default', 'stark')->save();

    foreach ($paths as $path) {
      $this->drupalGet($path);
      $assert->statusCodeEquals(403);
    }

    $this->config('system.theme')->set('default', 'apex_theme')->save();

    $this->drupalGet(self::COLLECTION);
    $assert->statusCodeEquals(200);
  }

  /**
   * The collection opens for any of four permissions, and lists what it holds.
   *
   * The routes carry no _permission: the custom check is the only gate and it
   * allows administer / view / edit / delete alike, so "view color scheme
   * rules" (`restrict access: false`) is the weakest key and the one pinned.
   *
   * Row assertions are here because ColorSchemeRuleListBuilder::buildRow()
   * produces markup only through DraggableListBuilder's form.
   */
  public function testCollectionOpensForEveryRulePermission(): void {
    $assert = $this->assertSession();

    $this->drupalGet(self::COLLECTION);
    $assert->statusCodeEquals(403);

    $this->drupalLogin($this->drupalCreateUser(['access administration pages']));
    $this->drupalGet(self::COLLECTION);
    $assert->statusCodeEquals(403);

    $this->drupalLogin($this->drupalCreateUser(['view color scheme rules']));
    $this->drupalGet(self::COLLECTION);
    $assert->statusCodeEquals(200);
    $assert->pageTextContains('Front page rule');
    $assert->pageTextContains('Enabled');
    // humanize(): machine names are shown title-cased, and the scheme column
    // additionally drops the 'apex-' prefix.
    $assert->pageTextContains('Classic');
    $assert->pageTextContains('Charcoal Gray');
  }

  /**
   * The read-only permission reads but gets no reorder form.
   *
   * The collection is a DraggableListBuilder, reached and submitted through
   * the custom access check that treats all four permissions alike, so a
   * view-only account could reorder rules, and rule order decides which scheme
   * wins (ColorSchemeNegotiator returns the first match). The listing renders
   * without its form for accounts that cannot `update`, and submitForm() states
   * the same condition.
   *
   * Asserted here is the render half: no Save button, no weight field, stored
   * weight untouched. The submit-side guard is not exercised: the form token
   * is bound to the building session, so a crafted POST from a second account
   * fails as a stale form before reaching it. The admin half is asserted too,
   * since a fix withholding the form from everybody would pass the viewer's.
   */
  public function testViewOnlyPermissionCannotReorderRules(): void {
    $assert = $this->assertSession();
    $this->drupalLogin($this->drupalCreateUser(['view color scheme rules']));

    // The listing still renders, with its rows: read access is unchanged.
    $this->drupalGet(self::COLLECTION);
    $assert->statusCodeEquals(200);
    $assert->pageTextContains('Front page rule');
    $assert->buttonNotExists('Save');
    $assert->fieldNotExists('entities[front_page][weight]');
    $this->assertSame(0, $this->loadRule()->getWeight());

    // An account that may update sees the form and can save.
    $this->drupalLogin($this->drupalCreateUser([
      'view color scheme rules',
      'edit color scheme rules',
    ]));
    $this->drupalGet(self::COLLECTION);
    $assert->buttonExists('Save');
    $this->submitForm(['entities[front_page][weight]' => 7], 'Save');
    $assert->pageTextContains('Rule order has been saved.');
    $this->assertSame(7, $this->loadRule()->getWeight());
  }

  /**
   * In the admin UI, rule status is written only by the edit form.
   *
   * The enable/disable operation route was removed with its controller and
   * script: core offers those operations only for an entity declaring
   * enable/disable link templates
   * (ConfigEntityListBuilder::getDefaultOperations()), and ColorSchemeRule
   * declares neither, so nothing ever reached it. The edit form's "Enabled"
   * checkbox is the one admin-UI writer (the apex_ai_bridge ToggleSchemeRule
   * tool and the rule-test Drush commands also set status, outside the admin
   * UI, and are not covered here). A POST to the old path that
   * carries a valid token proves the route is gone, not merely refused: 404,
   * not 403, and the status is unchanged. Mink cannot send a bare POST with
   * headers, so the test's HTTP client is used with the session's cookies.
   */
  public function testAdminUiWritesRuleStatusOnlyThroughTheEditForm(): void {
    $assert = $this->assertSession();
    $this->drupalLogin($this->drupalCreateUser([
      'administer color scheme rules',
    ]));

    // The fixture's scheme id is not in the test site's registry, and the form
    // refuses an unknown one; any registered scheme will do, since status is
    // what is asserted.
    $schemes = $this->container->get('apex_schemes.registry')
      ->getAllSchemesByCategory();
    $schemeId = (string) array_key_first(array_merge(...array_values($schemes)));
    $this->assertNotSame('', $schemeId);

    // The edit form turns the rule off, then on again.
    $this->drupalGet(self::COLLECTION . '/front_page/edit');
    $this->submitForm(['status' => FALSE, 'scheme_id' => $schemeId], 'Save');
    $assert->pageTextContains('Updated the Front page rule color scheme rule.');
    $this->assertFalse($this->loadRule()->getStatus());

    $this->drupalGet(self::COLLECTION . '/front_page/edit');
    $this->submitForm(['status' => TRUE, 'scheme_id' => $schemeId], 'Save');
    $assert->pageTextContains('Updated the Front page rule color scheme rule.');
    $this->assertTrue($this->loadRule()->getStatus());

    // The removed operation path: no route, whatever the request carries.
    $this->drupalGet('session/token');
    $token = $this->getSession()->getPage()->getContent();
    $response = $this->getHttpClient()->post(
      $this->buildUrl(self::COLLECTION . '/front_page/disable'),
      [
        'cookies' => $this->getSessionCookies(),
        'headers' => [
          'X-CSRF-Token' => $token,
          'X-Requested-With' => 'XMLHttpRequest',
        ],
        'http_errors' => FALSE,
        'allow_redirects' => FALSE,
      ],
    );
    $this->assertSame(404, $response->getStatusCode());
    $this->assertTrue($this->loadRule()->getStatus());
  }

  /**
   * Loads the test rule as the site under test last wrote it.
   *
   * ::refreshVariables() is the load-bearing call: the config factory's static
   * cache in the test process never sees a write made by an out-of-band HTTP
   * request (drupalGet() calls it for writes that go through Mink).
   *
   * @return \Drupal\apex_schemes\ColorSchemeRuleInterface
   *   The reloaded rule.
   */
  private function loadRule(): object {
    $this->refreshVariables();
    $storage = $this->container->get('entity_type.manager')
      ->getStorage('color_scheme_rule');
    $storage->resetCache(['front_page']);
    $rule = $storage->load('front_page');
    $this->assertInstanceOf(ColorSchemeRule::class, $rule);

    return $rule;
  }

}
