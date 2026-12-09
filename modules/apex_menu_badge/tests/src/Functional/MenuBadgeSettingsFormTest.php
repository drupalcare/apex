<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_menu_badge\Functional;

use Drupal\apex_menu_badge\MenuBadgeDefaults;
use Drupal\Tests\apex_menu_badge\Traits\StatesSelectorAssertionTrait;
use Drupal\Tests\BrowserTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The settings form as a browser reaches it: the reset through a real POST.
 *
 * SettingsFormResetTest pins the reset by calling submitForm() directly,
 * since a programmed submit through FormBuilder would let
 * Checkbox::valueCallback() substitute #default_value for an unchecked box.
 * Only an HTTP request shows that a browser POSTs the three gated fields
 * alongside an unchecked toggle (`#states` is client-side; the inputs stay
 * in the DOM).
 *
 * A plain BrowserTestBase under stark: the form is a ConfigFormBase on its
 * own route, so the theme fixture is unnecessary.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_menu_badge')]
#[RunTestsInSeparateProcesses]
final class MenuBadgeSettingsFormTest extends BrowserTestBase {

  use StatesSelectorAssertionTrait;

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex_menu_badge'];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * The settings form path, from apex_menu_badge.routing.yml.
   */
  private const PATH = 'admin/config/user-interface/apex-menu-badge';

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    // 'access administration pages' is what the parent /admin/config/*
    // listing checks. The route requires 'administer themes': the form
    // configures how menus look, and 'administer site configuration' is handed
    // out far more widely.
    $this->drupalLogin($this->drupalCreateUser([
      'access administration pages',
      'administer themes',
    ]));
  }

  /**
   * The route is permission-gated and reachable from the config UI listing.
   *
   * The permission is the only guard on the module's global settings, so it
   * is asserted in both directions.
   */
  public function testTheAdminSurfaceIsGatedAndDiscoverable(): void {
    $assert = $this->assertSession();

    // The links.menu.yml entry hangs off system.admin_config_ui, which makes
    // the form findable.
    $this->drupalGet('admin/config/user-interface');
    $assert->statusCodeEquals(200);
    $assert->linkByHrefExists('/' . self::PATH);

    $this->drupalGet(self::PATH);
    $assert->statusCodeEquals(200);

    // Pin the real input names. They are the contract this test's POSTs and
    // the form's own #states selectors both depend on.
    $assert->fieldExists('auto_badges[enable_auto_badges]');
    $assert->fieldExists('auto_badges[new_content_days]');
    $assert->fieldExists('auto_badges[updated_content_days]');
    $assert->fieldExists('auto_badges[auto_badge_priority]');
    $assert->fieldExists('display[default_style]');
    $assert->fieldNotExists('display[enable_animations]');

    $this->drupalLogin($this->drupalCreateUser());
    $this->drupalGet(self::PATH);
    $assert->statusCodeEquals(403);

    $this->drupalLogout();
    $this->drupalGet(self::PATH);
    $assert->statusCodeEquals(403);
  }

  /**
   * The three gated fields are gated by a selector that resolves.
   *
   * The selectors must name `auto_badges[enable_auto_badges]`, not the form
   * ID as a prefix; the test above pins the real names but cannot see a
   * mismatch. See StatesSelectorAssertionTrait.
   */
  public function testEveryStatesSelectorNamesAFieldThisFormBuilds(): void {
    $this->drupalGet(self::PATH);
    $this->assertSession()->statusCodeEquals(200);

    // One per gated field: new_content_days, updated_content_days,
    // auto_badge_priority.
    $this->assertStatesSelectorsResolve(3);
  }

  /**
   * A browser POST with the toggle on stores the gated values it carries.
   *
   * The control: a reset test would pass against a form that never stores
   * these values.
   */
  public function testGatedValuesAreStoredWhileTheToggleIsOn(): void {
    $this->submitSettings(TRUE);

    $config = $this->config('apex_menu_badge.settings');
    self::assertTrue($config->get('enable_auto_badges'));
    self::assertSame(30, $config->get('new_content_days'));
    self::assertSame(21, $config->get('updated_content_days'));
    self::assertSame('auto', $config->get('auto_badge_priority'));
  }

  /**
   * Unchecking the toggle in a browser restores every gated default.
   *
   * The POST still carries the three non-default values, as a browser's
   * would: `#states` hides the wrappers, not the inputs.
   */
  public function testUncheckingTheToggleThroughTheBrowserResetsWhatItGates(): void {
    $this->submitSettings(TRUE);
    $this->submitSettings(FALSE);

    $config = $this->config('apex_menu_badge.settings');
    self::assertFalse($config->get('enable_auto_badges'));
    self::assertSame(
      MenuBadgeDefaults::NEW_CONTENT_DAYS,
      $config->get('new_content_days'),
    );
    self::assertSame(
      MenuBadgeDefaults::UPDATED_CONTENT_DAYS,
      $config->get('updated_content_days'),
    );
    self::assertSame(
      MenuBadgeDefaults::AUTO_BADGE_PRIORITY,
      $config->get('auto_badge_priority'),
    );

    // The reloaded form agrees with what was stored.
    $this->drupalGet(self::PATH);
    $this->assertSession()->fieldValueEquals(
      'auto_badges[new_content_days]',
      (string) MenuBadgeDefaults::NEW_CONTENT_DAYS,
    );
  }

  /**
   * The reset leaves the ungated and opt-in settings untouched.
   *
   * `default_style` is gated by nothing, and `enabled_menus` guards per-link
   * editor content that no config export can restore, so switching the
   * auto-badge feature off must not touch the opt-in list.
   */
  public function testTheResetLeavesUngatedAndOptInSettingsAlone(): void {
    $this->submitSettings(FALSE, display: [
      'default_style' => 'pill',
    ], menus: ['main']);

    $config = $this->config('apex_menu_badge.settings');
    self::assertFalse($config->get('enable_auto_badges'));
    self::assertSame('pill', $config->get('default_style'));
    self::assertContains('main', (array) $config->get('enabled_menus'));
  }

  /**
   * Submits the settings form over HTTP.
   *
   * @param bool $autoBadgesOn
   *   Value for the "Enable automatic badges" checkbox.
   * @param array<string, scalar> $gated
   *   Overrides for the three gated fields. The defaults are deliberately
   *   non-default values, so a missing reset is visible.
   * @param array<string, scalar> $display
   *   Overrides for the ungated display field.
   * @param list<string> $menus
   *   Menu machine names to opt in.
   */
  private function submitSettings(
    bool $autoBadgesOn,
    array $gated = [],
    array $display = [],
    array $menus = [],
  ): void {
    $gated += [
      'new_content_days' => 30,
      'updated_content_days' => 21,
      'auto_badge_priority' => 'auto',
    ];
    $display += [
      'default_style' => 'default',
    ];

    $edit = ['auto_badges[enable_auto_badges]' => $autoBadgesOn];
    foreach ($gated as $name => $value) {
      $edit['auto_badges[' . $name . ']'] = $value;
    }
    foreach ($display as $name => $value) {
      $edit['display[' . $name . ']'] = $value;
    }
    foreach ($menus as $menu) {
      $edit['menus[enabled_menus][' . $menu . ']'] = TRUE;
    }

    $this->drupalGet(self::PATH);
    $this->submitForm($edit, 'Save configuration');
    $this->assertSession()->statusMessageContains(
      'The configuration options have been saved.',
    );
  }

}
