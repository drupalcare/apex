<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_schemes\Functional;

use Drupal\apex_schemes\Entity\ColorScheme;
use Drupal\apex_schemes\Entity\ColorSchemeRule;
use Drupal\Tests\BrowserTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The Color Scheme collection: the half of this module that stark can hold.
 *
 * Apex_schemes gates its two admin surfaces differently, which is why this
 * sits next to ColorSchemeRuleAdminTest: ColorSchemeRuleAccessCheck::applies()
 * claims only the rules paths, so the scheme collection is gated by permission
 * alone. Asserting that under `stark` proves it is not theme-dependent without
 * the 22-module theme fixture. All four surfaces ship in this module;
 * ColorSchemeCreationWithoutAiTest pins that.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_schemes')]
#[RunTestsInSeparateProcesses]
final class ColorSchemeCollectionTest extends BrowserTestBase {

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex_schemes'];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * The collection path.
   */
  private const COLLECTION = 'admin/config/apex/color-schemes';

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    ColorScheme::create([
      'id' => 'ocean_calm',
      'label' => 'Ocean Calm',
      'description' => 'A cool blue scheme.',
      'status' => TRUE,
      'weight' => 0,
      'generation_method' => 'scheme_engine',
      'changed' => 0,
    ])->save();
  }

  /**
   * The scheme collection is gated by permission, not by the active theme.
   *
   * The rule surface 403s unless an APEX theme is the site default; this one
   * does not (applies() matches the rules prefix only). `view color schemes`
   * is the weakest key, and this list builder is not a form, so read access
   * is read-only here.
   */
  public function testCollectionIsPermissionGatedButNotThemeGated(): void {
    $assert = $this->assertSession();

    $this->drupalGet(self::COLLECTION);
    $assert->statusCodeEquals(403);

    $this->drupalLogin($this->drupalCreateUser(['access administration pages']));
    $this->drupalGet(self::COLLECTION);
    $assert->statusCodeEquals(403);

    $this->drupalLogin($this->drupalCreateUser(['view color schemes']));
    $this->drupalGet(self::COLLECTION);
    $assert->statusCodeEquals(200);
    $assert->pageTextContains('Ocean Calm');
    $assert->pageTextContains('A cool blue scheme.');
    // getCreatedByLabel() reads generation_method, not the AI provider.
    $assert->pageTextContains('APEX Scheme Engine');
    $assert->pageTextContains('Enabled');
    // The row was created with changed = 0, and still does not read "Never":
    // ColorScheme::preSave() stamps the request time unconditionally, so the
    // list builder's "Never" branch cannot be reached by a saved entity.
    $assert->pageTextNotContains('Never');
    // No form: the list builder extends ConfigEntityListBuilder.
    $assert->elementNotExists('css', '.region-content form');
  }

  /**
   * The empty state offers a link to a route this module ships.
   *
   * The link is built with Url::fromRoute() to a route this module ships, so
   * the second assertion reads 403: a route exists and refuses a user holding
   * only 'view color schemes'. A 200 would mean the add form lost its
   * permission requirement.
   */
  public function testEmptyCollectionOffersAnAddLinkThatResolves(): void {
    $assert = $this->assertSession();
    $scheme = ColorScheme::load('ocean_calm');
    $this->assertInstanceOf(ColorScheme::class, $scheme);
    $scheme->delete();

    $this->drupalLogin($this->drupalCreateUser(['view color schemes']));
    $this->drupalGet(self::COLLECTION);
    $assert->statusCodeEquals(200);
    $assert->pageTextContains('No color schemes have been created yet.');
    $assert->linkByHrefExists('/' . self::COLLECTION . '/add');

    $this->drupalGet(self::COLLECTION . '/add');
    $assert->statusCodeEquals(403);
  }

  /**
   * The delete confirm page names the rules that go with the scheme.
   *
   * A rule that points at a custom scheme depends on it, so deleting the
   * scheme deletes the rule. The confirm page must say so before the click.
   */
  public function testDeleteConfirmListsDependentRules(): void {
    ColorSchemeRule::create([
      'id' => 'uses_ocean_calm',
      'label' => 'Rule on Ocean Calm',
      'scheme_id' => 'custom:ocean_calm',
    ])->save();

    $this->drupalLogin($this->drupalCreateUser([
      'view color schemes',
      'delete color schemes',
    ]));
    $this->drupalGet(self::COLLECTION . '/ocean_calm/delete');
    $assert = $this->assertSession();
    $assert->statusCodeEquals(200);
    $assert->pageTextContains('Configuration deletions');
    $assert->pageTextContains('Rule on Ocean Calm');
    $assert->buttonExists('Delete');

    $this->submitForm([], 'Delete');
    $assert->pageTextContains('Deleted the color scheme Ocean Calm.');
    $this->assertNull(ColorScheme::load('ocean_calm'));
    $this->assertNull(ColorSchemeRule::load('uses_ocean_calm'));
  }

  /**
   * Deleting a scheme needs the delete permission, and the confirm step.
   *
   * The route's only requirement is _entity_access, so this is the one place
   * ColorSchemeAccessControlHandler's 'delete' arm is reachable over HTTP.
   */
  public function testDeleteFormHonorsEntityAccess(): void {
    $assert = $this->assertSession();
    $deletePath = self::COLLECTION . '/ocean_calm/delete';

    $this->drupalLogin($this->drupalCreateUser(['view color schemes']));
    $this->drupalGet($deletePath);
    $assert->statusCodeEquals(403);

    $this->drupalLogin($this->drupalCreateUser([
      'view color schemes',
      'delete color schemes',
    ]));
    $this->drupalGet($deletePath);
    $assert->statusCodeEquals(200);
    $assert->pageTextContains(
      'Are you sure you want to delete the color scheme Ocean Calm?',
    );

    $this->submitForm([], 'Delete');
    $assert->pageTextContains('Deleted the color scheme Ocean Calm.');
    $assert->addressEquals(self::COLLECTION);

    $this->refreshVariables();
    $this->assertNull(ColorScheme::load('ocean_calm'));
  }

}
