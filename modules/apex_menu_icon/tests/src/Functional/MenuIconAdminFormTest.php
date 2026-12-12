<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_menu_icon\Functional;

use Drupal\Tests\apex\Functional\ApexThemeBrowserTestBase;
use Drupal\Tests\apex_menu_icon\Traits\ApexMenuIconFixtureTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The admin half: three forms, and the one config key two of them write.
 *
 * Unusually for an APEX sub-module this one has no theme-settings accordion.
 * Its admin surface is three separate forms in three different trees:
 *
 * - `menu_link_content_form`, altered to carry the per-icon fields. This is
 *   where an icon is actually authored, and the only place the SVG meets
 *   `SvgSanitizer` on the way in.
 * - `menu_edit_form`, altered to carry the per-menu opt-in checkbox.
 * - the module's own `SettingsForm` at
 *   `/admin/config/user-interface/apex-menu-icon`, which owns five config
 *   keys and re-exposes the opt-in as a checkboxes element.
 *
 * The opt-in gates authoring here (the fieldset disappears when a menu is
 * off); `MenuIconRenderTest` covers it gating display.
 *
 * The save path sanitizes the SVG at the trust boundary, routes the color
 * through the canonical `CssColorSanitizer`, and resets what its toggle
 * gates: clearing the textarea deletes the whole `apex_icon` key.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_menu_icon')]
#[RunTestsInSeparateProcesses]
final class MenuIconAdminFormTest extends ApexThemeBrowserTestBase {

  use ApexMenuIconFixtureTrait;

  /**
   * {@inheritdoc}
   *
   * `menu_ui` is installed for the opt-in checkbox alone: the module alters
   * `menu_edit_form`, whose route belongs to menu_ui, which the APEX
   * dependency chain does not pull in. Without it the settings page's
   * `enabled_menus` checkboxes are the only route to the toggle.
   *
   * @var list<string>
   */
  protected static $modules = [
    'apex_menu_icon',
    'menu_link_content',
    'menu_ui',
  ];

  /**
   * The five per-icon fields, by posted field name.
   *
   * @var list<string>
   */
  private const ICON_FIELDS = [
    'icon_settings[svg]',
    'icon_settings[row_2][position]',
    'icon_settings[row_2][height]',
    'icon_settings[row_2][width]',
    'icon_settings[row_2][color]',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->loginAsMenuAdmin();
  }

  /**
   * All five icon fields appear on a link in an opted-in menu.
   */
  public function testIconFieldsAppearOnAnOptedInMenu(): void {
    $this->enableIconsOn('main');
    $link = $this->createIconLink('Plain');
    $this->drupalGet($this->linkEditUrl($link->id()));

    $this->assertSession()->statusCodeEquals(200);
    foreach (self::ICON_FIELDS as $field) {
      $this->assertSession()->fieldExists($field);
    }
  }

  /**
   * None of them appear on a link in a menu that is not opted in.
   *
   * `formMenuLinkContentFormAlter()` returns before adding anything when the
   * link's menu is off the list, so no icon can be authored there.
   */
  public function testIconFieldsAreAbsentOnAMenuThatIsOff(): void {
    $this->enableIconsOn();
    $link = $this->createIconLink('Plain');
    $this->drupalGet($this->linkEditUrl($link->id()));

    $this->assertSession()->statusCodeEquals(200);
    foreach (self::ICON_FIELDS as $field) {
      $this->assertSession()->fieldNotExists($field);
    }
  }

  /**
   * A real POST stores a sanitized icon in the link's options.
   */
  public function testSavingAnIconStoresIt(): void {
    $this->enableIconsOn('main');
    $link = $this->createIconLink('Plain');
    $this->drupalGet($this->linkEditUrl($link->id()));
    $this->submitForm([
      'icon_settings[svg]' => '<svg viewBox="0 0 16 16">'
        . '<path d="M0 0h16v16H0z"/></svg>',
      'icon_settings[row_2][position]' => 'after',
      'icon_settings[row_2][height]' => '24',
      'icon_settings[row_2][width]' => '32',
      'icon_settings[row_2][color]' => '#00ff00',
    ], 'Save');

    $stored = $this->storedIconOptions($link->id());
    self::assertStringContainsString('<svg', $stored['svg'] ?? '');
    self::assertSame('after', $stored['position'] ?? '');
    self::assertSame(24, $stored['height'] ?? 0);
    self::assertSame(32, $stored['width'] ?? 0);
    self::assertSame('#00ff00', $stored['color'] ?? '');
  }

  /**
   * The dimensions are stored as real integers, not posted strings.
   *
   * The SDC concatenates them into `--apex-menu-icon-width: {{ width }}px`,
   * and its own prop schema types them `[integer, 'null']`. A string that
   * reached the component would fail SDC prop validation on a site running
   * with validation on, and pass silently everywhere else.
   */
  public function testDimensionsAreStoredAsIntegers(): void {
    $this->enableIconsOn('main');
    $link = $this->createIconLink('Plain');
    $this->drupalGet($this->linkEditUrl($link->id()));
    $this->submitForm([
      'icon_settings[svg]' => '<svg viewBox="0 0 16 16">'
        . '<path d="M0 0h16v16H0z"/></svg>',
      'icon_settings[row_2][height]' => '20',
      'icon_settings[row_2][width]' => '20',
    ], 'Save');

    $stored = $this->storedIconOptions($link->id());
    self::assertIsInt($stored['height'] ?? NULL);
    self::assertIsInt($stored['width'] ?? NULL);
  }

  /**
   * The save boundary strips hostile SVG.
   *
   * `menuLinkContentPresave()` runs the value through the shared
   * `SvgSanitizer` before it reaches `link.options`.
   */
  public function testHostileSvgIsStrippedOnSave(): void {
    $this->enableIconsOn('main');
    $link = $this->createIconLink('Plain');
    $this->drupalGet($this->linkEditUrl($link->id()));
    $this->submitForm([
      'icon_settings[svg]' => '<svg viewBox="0 0 16 16" onload="alert(1)">'
        . '<script>alert(2)</script><path d="M0 0h16v16H0z"/></svg>',
      'icon_settings[row_2][position]' => 'before',
      'icon_settings[row_2][height]' => '16',
      'icon_settings[row_2][width]' => '16',
    ], 'Save');

    $svg = $this->storedIconOptions($link->id())['svg'] ?? '';
    self::assertStringNotContainsString('<script', $svg);
    self::assertStringNotContainsString('onload', $svg);
  }

  /**
   * An invalid color is refused on the form, and nothing is saved.
   *
   * The field comes from the shared `apex.form.color_field_builder`, whose
   * `#element_validate` refuses `#gggggg` with an error, so the whole save is
   * refused and the editor can correct it.
   *
   * `MenuIconManager::sanitizeColor()` still runs at presave and render, as
   * defense in depth for a writer that bypasses this form;
   * `MenuIconManagerTest` pins that side.
   */
  public function testInvalidColorIsRefusedOnTheForm(): void {
    $this->enableIconsOn('main');
    $link = $this->createIconLink('Plain');
    $this->drupalGet($this->linkEditUrl($link->id()));
    $this->submitForm([
      'icon_settings[svg]' => '<svg viewBox="0 0 16 16">'
        . '<path d="M0 0h16v16H0z"/></svg>',
      'icon_settings[row_2][position]' => 'before',
      'icon_settings[row_2][height]' => '16',
      'icon_settings[row_2][width]' => '16',
      'icon_settings[row_2][color]' => '#gggggg',
    ], 'Save');

    $this->assertSession()->pageTextContains('must be a six-digit hex color');
    self::assertSame(
      [],
      $this->storedIconOptions($link->id()),
      'The refused post saved nothing, the icon included.',
    );
  }

  /**
   * The color field is the shared one, and its normalization is what stores.
   *
   * The submit handler reads the validated value, so the builder's
   * normalization reaches storage (`#abc` becomes `#aabbcc`).
   */
  public function testTheColorIsTheSharedFieldAndStoresNormalized(): void {
    $this->enableIconsOn('main');
    $link = $this->createIconLink('Plain');
    $this->drupalGet($this->linkEditUrl($link->id()));

    $input = $this->assertSession()->elementExists(
      'css',
      'input[name="icon_settings[row_2][color]"]',
    );
    self::assertStringContainsString(
      'apex-color-input',
      (string) $input->getAttribute('class'),
      'The icon color is built by the shared color field builder.',
    );

    $this->submitForm([
      'icon_settings[svg]' => '<svg viewBox="0 0 16 16">'
        . '<path d="M0 0h16v16H0z"/></svg>',
      'icon_settings[row_2][position]' => 'before',
      'icon_settings[row_2][height]' => '16',
      'icon_settings[row_2][width]' => '16',
      'icon_settings[row_2][color]' => '#abc',
    ], 'Save');

    self::assertSame(
      '#aabbcc',
      strtolower((string) ($this->storedIconOptions($link->id())['color'] ?? '')),
    );
  }

  /**
   * A CSS-injection color is refused on the form, so nothing is stored.
   *
   * The value is per-link content in the link field's `options` map, not
   * config, so no schema supplies a `#maxlength` bound (core's default is
   * 128). The builder's `#element_validate` hex guard refuses the
   * `;`-bearing payload and the whole save is refused.
   *
   * `MenuIconManager::sanitizeColor()` runs inside `buildIcon()` too, so this
   * is defense in depth; `MenuIconManagerTest::
   * testABypassWriteCannotInjectADeclaration()` pins the render side.
   */
  public function testOverlongColorIsRefused(): void {
    $this->enableIconsOn('main');
    $link = $this->createIconLink('Plain');
    $this->drupalGet($this->linkEditUrl($link->id()));
    $this->submitForm([
      'icon_settings[svg]' => '<svg viewBox="0 0 16 16">'
        . '<path d="M0 0h16v16H0z"/></svg>',
      'icon_settings[row_2][position]' => 'before',
      'icon_settings[row_2][height]' => '16',
      'icon_settings[row_2][width]' => '16',
      'icon_settings[row_2][color]' => '#f00;background:url(x)',
    ], 'Save');

    self::assertSame(
      [],
      $this->storedIconOptions($link->id()),
      'The over-length post was refused, so nothing was stored.',
    );
  }

  /**
   * Clearing the SVG deletes the whole icon.
   *
   * The textarea is the feature's own switch: emptying it sets `_remove_icon`,
   * and `menuLinkContentPresave()` unsets `apex_icon` entirely rather than
   * skipping the write, so nothing reappears when an icon is added again.
   */
  public function testClearingTheSvgDeletesTheIcon(): void {
    $this->enableIconsOn('main');
    $link = $this->createIconLink('Iconned', $this->iconPayload());
    self::assertNotSame([], $this->storedIconOptions($link->id()));

    $this->drupalGet($this->linkEditUrl($link->id()));
    $this->submitForm(['icon_settings[svg]' => ''], 'Save');

    self::assertSame([], $this->storedIconOptions($link->id()));
  }

  /**
   * The stored icon comes back as the form's default values.
   */
  public function testStoredIconRoundTripsIntoTheForm(): void {
    $this->enableIconsOn('main');
    $link = $this->createIconLink('Iconned', $this->iconPayload('after'));
    $this->drupalGet($this->linkEditUrl($link->id()));

    $this->assertSession()
      ->fieldValueEquals('icon_settings[row_2][position]', 'after');
    $this->assertSession()
      ->fieldValueEquals('icon_settings[row_2][height]', '24');
    $this->assertSession()
      ->fieldValueEquals('icon_settings[row_2][width]', '32');
    $this->assertSession()
      ->fieldValueEquals('icon_settings[row_2][color]', '#ff0000');
  }

  /**
   * The dimension bounds are enforced server-side.
   *
   * The fields are plain `#type => number` with no custom
   * `#element_validate`, so `$element += $info` leaves core's
   * `Number::validateNumber` in place and the declared bound is real (a custom
   * callback would displace it and make `#max` browser-only).
   */
  public function testDimensionBoundsAreEnforced(): void {
    $this->enableIconsOn('main');
    $link = $this->createIconLink('Plain');
    $this->drupalGet($this->linkEditUrl($link->id()));
    $this->submitForm([
      'icon_settings[svg]' => '<svg viewBox="0 0 16 16">'
        . '<path d="M0 0h16v16H0z"/></svg>',
      'icon_settings[row_2][position]' => 'before',
      'icon_settings[row_2][height]' => '9999',
      'icon_settings[row_2][width]' => '16',
    ], 'Save');

    $this->assertSession()->statusCodeEquals(200);
    self::assertSame(
      [],
      $this->storedIconOptions($link->id()),
      'The out-of-range post was refused, so no icon was stored.',
    );
  }

  /**
   * The menu edit form carries the opt-in, and ticking it writes the config.
   */
  public function testMenuEditFormTogglesTheOptIn(): void {
    $this->drupalGet($this->menuEditUrl());
    $this->assertSession()->fieldExists('apex_menu_icon_enabled');
    $this->assertSession()
      ->checkboxNotChecked('edit-apex-menu-icon-enabled');

    $this->submitForm(['apex_menu_icon_enabled' => TRUE], 'Save');
    self::assertSame(['main'], $this->storedEnabledMenus());

    $this->drupalGet($this->menuEditUrl());
    $this->submitForm(['apex_menu_icon_enabled' => FALSE], 'Save');
    self::assertSame([], $this->storedEnabledMenus());
  }

  /**
   * FINDING (c), fixed: both writers of `enabled_menus` store one shape.
   *
   * `apex_menu_icon_menu_form_submit()` has always written `array_values()` —
   * a list, which is what the schema's `sequence` describes and what a config
   * export renders as `- main`. `SettingsForm::submitForm()` wrote
   * `array_filter($form_state->getValue(...))` straight off a `checkboxes`
   * element, which is a map keyed by menu name: `main: main`.
   *
   * Nothing broke at read time — `enabledMenus()` calls `array_values()`, so
   * both forms answered the question correctly. What differed was everything
   * downstream of the stored file: a config export taken after saving the
   * settings page did not match one taken after ticking the box on the menu
   * edit page, so the same site in the same state produced two different YAML
   * files and `drush config:status` reported drift that no one caused.
   *
   * This is why the assertion is `assertSame` and not a shape check on one
   * writer: the defect was never a bad value, it was two writers of one key
   * disagreeing, and only comparing them can catch that.
   */
  public function testBothWritersStoreTheSameShape(): void {
    $this->drupalGet($this->menuEditUrl());
    $this->submitForm(['apex_menu_icon_enabled' => TRUE], 'Save');
    $fromMenuForm = $this->storedEnabledMenus();

    $this->enableIconsOn();
    $this->drupalGet($this->settingsFormUrl());
    $this->submitForm(['menus[enabled_menus][main]' => TRUE], 'Save configuration');
    $fromSettingsForm = $this->storedEnabledMenus();

    self::assertSame(['main'], $fromMenuForm);
    self::assertSame(['main'], $fromSettingsForm);
    self::assertSame($fromMenuForm, $fromSettingsForm);
  }

  /**
   * The two "Default" selects reach the icon fields.
   *
   * Both route through `ApexMenuIconHooks::siteDefaults()` rather than the
   * hard-coded `MenuIconManagerInterface::DEFAULT_ICON_*` constants.
   * `icon_gap` and `enable_transitions` are CSS-shaped and covered by
   * MenuIconRenderTest against the injected declaration.
   */
  public function testTheSiteDefaultsReachTheIconFields(): void {
    $this->drupalGet($this->settingsFormUrl());
    $this->assertSession()->statusCodeEquals(200);
    $this->submitForm([
      'defaults[default_position]' => 'after',
      'defaults[default_size]' => '32',
      'display[icon_gap]' => '18',
      'display[enable_transitions]' => FALSE,
    ], 'Save configuration');

    $stored = $this->storedIconSettings();
    self::assertSame('after', $stored['default_position'] ?? NULL);
    self::assertSame(32, (int) ($stored['default_size'] ?? 0));
    self::assertSame(18, (int) ($stored['icon_gap'] ?? 0));

    // A fresh icon field now offers the site default rather than 'before'/16.
    $this->enableIconsOn('main');
    $link = $this->createIconLink('Plain');
    $this->drupalGet($this->linkEditUrl($link->id()));
    $this->assertSession()
      ->fieldValueEquals('icon_settings[row_2][position]', 'after');
    $this->assertSession()
      ->fieldValueEquals('icon_settings[row_2][height]', '32');
    $this->assertSession()
      ->fieldValueEquals('icon_settings[row_2][width]', '32');
  }

  /**
   * The `inherit_color` field is gone.
   *
   * Nothing read it, and the per-link Color field applies unconditionally
   * (pinned by `testTheColorIsTheSharedFieldAndStoresNormalized()`).
   */
  public function testInheritColorFieldIsGone(): void {
    $this->drupalGet($this->settingsFormUrl());
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->fieldNotExists('defaults[inherit_color]');

    $stored = $this->storedIconSettings();
    self::assertArrayNotHasKey('inherit_color', $stored);
  }

  /**
   * The size vocabulary has one owner.
   *
   * `SettingsForm` renders `MenuIconManager::getAvailableSizes()` rather than
   * its own list. The per-item 8-128 numeric bounds are a different fact (a
   * free input's range) and are asserted to contain the vocabulary, not equal
   * it.
   */
  public function testTheSizeVocabularyHasOneOwner(): void {
    $manager = $this->container->get('apex_menu_icon.manager');
    $managerSizes = array_keys($manager->getAvailableSizes());

    $this->drupalGet($this->settingsFormUrl());
    $select = $this->assertSession()
      ->selectExists('defaults[default_size]');
    $formSizes = [];
    foreach ($select->findAll('css', 'option') as $option) {
      $formSizes[] = (int) $option->getValue();
    }

    self::assertContains(48, $formSizes);
    self::assertContains(64, $formSizes);
    self::assertSame($managerSizes, $formSizes);

    // Every offered default is a legal per-item value, or choosing it would
    // produce a field the item form immediately rejects.
    foreach ($managerSizes as $size) {
      self::assertGreaterThanOrEqual(8, $size);
      self::assertLessThanOrEqual(128, $size);
    }
  }

  /**
   * The position vocabulary has one owner too.
   *
   * Same defect as the size list, same fix: `SettingsForm` restated
   * before/after/replace instead of reading `getAvailablePositions()`.
   */
  public function testThePositionVocabularyHasOneOwner(): void {
    $manager = $this->container->get('apex_menu_icon.manager');
    $managerPositions = array_keys($manager->getAvailablePositions());

    $this->drupalGet($this->settingsFormUrl());
    $select = $this->assertSession()
      ->selectExists('defaults[default_position]');
    $formPositions = [];
    foreach ($select->findAll('css', 'option') as $option) {
      $formPositions[] = $option->getValue();
    }

    self::assertSame($managerPositions, $formPositions);
  }

  /**
   * The settings page is reachable from the module's configure link.
   */
  public function testTheSettingsRouteIsReachable(): void {
    $this->drupalGet($this->settingsFormUrl());

    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->fieldExists('defaults[default_position]');
    $this->assertSession()->fieldExists('menus[enabled_menus][main]');
  }

}
