<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_menu\Functional;

use Drupal\apex_menu\ApexMenuDefaults;
use Drupal\apex_menu\Service\Menu\MenuTypeManager;
use Drupal\Component\Serialization\Json;
use Drupal\Tests\apex\Functional\ApexThemeBrowserTestBase;
use Drupal\Tests\apex_menu\Traits\ApexMenuFixtureTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The form half: the block configuration form as a browser reaches it.
 *
 * Nine vertical tabs and 31 settings on `admin/structure/block/manage/{block}`,
 * with three feature toggles: the two style toggles, which are derived from
 * the stored values rather than stored, and the first-link-as-image switch,
 * which gates five sub-fields. `#states` is client-side, so all fourteen gated
 * inputs are still POSTed with their box unchecked; the three reset tests
 * submit exactly that shape.
 *
 * A dimension's `#max` follows the stored unit (the rem ceiling is the px one
 * divided by the root size). A reset test that seeds `30rem` and posts `30`
 * never reaches `blockSubmit()`: core rejects the number element and the form
 * silently does not save. Seed the unit you post in.
 *
 * The administrator cannot see this block on the front end: every link in the
 * fixture menu is an anonymous-only user route, so the `checkAccess`
 * manipulator empties the tree for the logged-in user. The form to config to
 * page round trip is read back after a logout.
 *
 * Open: the feature provider declares 30 block-configuration keys to a
 * registry that only scans `{theme}.settings` for orphans, so none can match
 * (apex_social returns an empty list on purpose), and the list omits
 * `menu__style_hover_text_color`.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_menu')]
#[RunTestsInSeparateProcesses]
final class ApexMenuBlockFormTest extends ApexThemeBrowserTestBase {

  use ApexMenuFixtureTrait;

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['menu_link_content'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->createMenuTree();
    $this->placeMenuBlock();
    $this->loginAsBlockAdmin();
  }

  /**
   * Every vertical tab the block builds is reachable on the form.
   */
  public function testAllNineTabsAreBuilt(): void {
    $this->drupalGet($this->blockConfigureUrl());
    $assert = $this->assertSession();

    $assert->statusCodeEquals(200);
    foreach ([
      'Menu Display',
      'Menu Style',
      'Responsive Behavior',
      'Layout Options',
      'Mega Menu Options',
      'Extra Features',
      'Accessibility',
      'Developer Options',
      'Menu Levels',
    ] as $title) {
      $assert->pageTextContains($title);
    }
  }

  /**
   * The form's defaults are the plugin's declared defaults.
   */
  public function testFormDefaultsAreThePluginDefaults(): void {
    $this->drupalGet($this->blockConfigureUrl());
    $assert = $this->assertSession();

    $assert->fieldValueEquals(
      'settings[menu_display][menu__interaction_mode]',
      'click',
    );
    $assert->fieldValueEquals('settings[responsive][menu__breakpoint]', '992');
    $assert->fieldValueEquals(
      'settings[responsive][menu__animation_speed_large]',
      '50',
    );
    $assert->fieldValueEquals('settings[layout][menu__alignment]', 'center');
    $assert->fieldValueEquals(
      'settings[layout][menu__expand_direction]',
      'right',
    );
    $assert->fieldValueEquals(
      'settings[mega_menu][menu__mega_layout]',
      'mega-1-1',
    );
    $assert->fieldValueEquals('settings[menu_levels][menu__level]', '1');
    $assert->fieldValueEquals('settings[menu_levels][menu__depth]', '0');
    $assert->checkboxChecked(
      'settings[menu_levels][menu__expand_all_items_on]',
    );
  }

  /**
   * The capability map the admin behavior reads is published verbatim.
   *
   * The JS hides settings a selected type cannot use and is told which through
   * drupalSettings, so the published map must be the service's, not a copy.
   */
  public function testTypeCapabilitiesArePublishedToTheAdminBehavior(): void {
    $this->drupalGet($this->blockConfigureUrl());

    self::assertSame(
      (new MenuTypeManager())->getTypeCapabilities(),
      $this->apexMenuSettings()['typeCapabilities'],
    );
  }

  /**
   * The dimension fields carry the bounds this module owns.
   */
  public function testDimensionFieldsCarryTheModuleOwnedBounds(): void {
    $this->drupalGet($this->blockConfigureUrl());

    $range = ApexMenuDefaults::dimensionRange('menu__style_font_size');
    $wrapper = $this->getSession()->getPage()
      ->find('css', '.apex-admin-dim');
    self::assertNotNull($wrapper, 'The shared dimension field rendered.');
    self::assertSame(
      (string) $range->minPx,
      $wrapper->getAttribute('data-apex-dim-min-px'),
    );
    self::assertSame(
      (string) $range->maxPx,
      $wrapper->getAttribute('data-apex-dim-max-px'),
    );
    self::assertSame(
      (string) $range->maxRem,
      $wrapper->getAttribute('data-apex-dim-max-rem'),
    );
  }

  /**
   * Both style toggles are derived from the stored values, never stored.
   */
  public function testStyleTogglesAreDerivedFromTheStoredValues(): void {
    $this->drupalGet($this->blockConfigureUrl());
    $assert = $this->assertSession();

    $assert->checkboxNotChecked(
      'settings[menu_style][dimensions][custom_dimensions_on]',
    );
    $assert->checkboxNotChecked(
      'settings[menu_style][colors][custom_colors_on]',
    );
    self::assertArrayNotHasKey(
      'custom_dimensions_on',
      $this->storedBlockSettings(),
    );
    self::assertArrayNotHasKey(
      'custom_colors_on',
      $this->storedBlockSettings(),
    );

    $this->reconfigureMenuBlock([
      'menu__style_padding_block_nested' => 4.0,
      'menu__style_hover_color' => '#123456',
    ]);
    $this->drupalGet($this->blockConfigureUrl());

    $assert->checkboxChecked(
      'settings[menu_style][dimensions][custom_dimensions_on]',
    );
    $assert->checkboxChecked(
      'settings[menu_style][colors][custom_colors_on]',
    );
  }

  /**
   * A dimension round-trips through the form, unit included.
   */
  public function testDimensionRoundTripsThroughTheForm(): void {
    $this->drupalGet($this->blockConfigureUrl());
    $this->submitForm([
      'settings[menu_style][dimensions][custom_dimensions_on]' => TRUE,
      $this->dimensionValueField(
        'font_size_dimension',
        'menu__style_font_size',
      ) => '1.25',
      $this->dimensionUnitField(
        'font_size_dimension',
        'menu__style_font_size',
      ) => 'rem',
    ], 'Save block');

    $stored = $this->storedBlockSettings();
    self::assertSame(1.25, $stored['menu__style_font_size']);
    self::assertSame('rem', $stored['menu__style_font_size_unit']);
  }

  /**
   * Unchecking the dimensions toggle resets what it gated.
   *
   * `#states` is client-side only, so the three value inputs and three unit
   * selects are still posted; this asserts the six keys return to defaults
   * rather than reappear on a re-check.
   */
  public function testUncheckingDimensionsResetsAllSixKeys(): void {
    $this->reconfigureMenuBlock([
      'menu__style_font_size' => 30.0,
      'menu__style_font_size_unit' => 'px',
      'menu__style_padding_block' => 20.0,
      'menu__style_padding_block_unit' => 'px',
      'menu__style_padding_block_nested' => 10.0,
      'menu__style_padding_block_nested_unit' => 'px',
    ]);

    $this->drupalGet($this->blockConfigureUrl());
    $this->submitForm([
      'settings[menu_style][dimensions][custom_dimensions_on]' => FALSE,
      $this->dimensionValueField(
        'font_size_dimension',
        'menu__style_font_size',
      ) => '30',
      $this->dimensionValueField(
        'padding_block_dimension',
        'menu__style_padding_block',
      ) => '20',
      $this->dimensionValueField(
        'padding_nested_dimension',
        'menu__style_padding_block_nested',
      ) => '10',
    ], 'Save block');

    $stored = $this->storedBlockSettings();
    foreach (array_keys(ApexMenuDefaults::FIELD_CATEGORIES) as $name) {
      self::assertSame(
        ApexMenuDefaults::STYLE_DIMENSION_VALUE,
        $stored[$name],
      );
      self::assertSame(
        ApexMenuDefaults::STYLE_DIMENSION_UNIT,
        $stored[$name . '_unit'],
      );
    }
  }

  /**
   * Unchecking the colors toggle empties all four keys.
   */
  public function testUncheckingColorsResetsAllFourKeys(): void {
    $this->reconfigureMenuBlock([
      'menu__style_text_color' => '#111111',
      'menu__style_bg_color' => '#222222',
      'menu__style_hover_color' => '#333333',
      'menu__style_hover_text_color' => '#444444',
    ]);

    $this->drupalGet($this->blockConfigureUrl());
    $this->submitForm([
      'settings[menu_style][colors][custom_colors_on]' => FALSE,
      $this->colorField('menu__style_text_color') => '#111111',
      $this->colorField('menu__style_bg_color') => '#222222',
      $this->colorField('menu__style_hover_color') => '#333333',
      $this->colorField('menu__style_hover_text_color') => '#444444',
    ], 'Save block');

    $stored = $this->storedBlockSettings();
    foreach ([
      'menu__style_text_color',
      'menu__style_bg_color',
      'menu__style_hover_color',
      'menu__style_hover_text_color',
    ] as $key) {
      self::assertSame('', $stored[$key]);
    }
  }

  /**
   * The four colors are the shared APEX color field, checked on the server.
   *
   * They come from `apex.form.color_field_builder`: `#maxlength` derived from
   * this block's schema and a hex check that refuses a bad value before it is
   * stored.
   */
  public function testTheColorFieldsAreSharedAndCheckedOnTheServer(): void {
    $this->reconfigureMenuBlock(['menu__style_text_color' => '#111111']);
    $this->drupalGet($this->blockConfigureUrl());
    foreach ([
      'menu__style_text_color',
      'menu__style_bg_color',
      'menu__style_hover_color',
      'menu__style_hover_text_color',
    ] as $key) {
      $field = $this->assertSession()->fieldExists($this->colorField($key));
      $this->assertStringContainsString(
        'apex-color-input',
        (string) $field->getAttribute('class'),
      );
      $this->assertSame('^#[a-fA-F0-9]{6}$', $field->getAttribute('pattern'));
      $this->assertSame('7', $field->getAttribute('maxlength'));
    }

    $this->submitForm([
      'settings[menu_style][colors][custom_colors_on]' => TRUE,
      $this->colorField('menu__style_text_color') => 'red;x',
    ], 'Save block');
    $this->assertSession()->elementExists('css', '.messages--error');
    self::assertSame(
      '#111111',
      $this->storedBlockSettings()['menu__style_text_color'],
    );
  }

  /**
   * Unchecking first-link-as-image restores all five sub-field defaults.
   */
  public function testUncheckingFirstLinkImageResetsItsSubFields(): void {
    $this->reconfigureMenuBlock([
      'menu__first_link_image_on' => TRUE,
      'menu__first_link_svg' => '<svg viewBox="0 0 24 24"></svg>',
      'menu__first_link_label' => 'Home',
      'menu__first_link_width' => 64,
      'menu__first_link_height' => 64,
      'menu__first_link_external_on' => TRUE,
    ]);

    $this->drupalGet($this->blockConfigureUrl());
    $this->submitForm([
      'settings[extras][menu__first_link_image_on]' => FALSE,
    ], 'Save block');

    $stored = $this->storedBlockSettings();
    self::assertFalse($stored['menu__first_link_image_on']);
    self::assertSame('', $stored['menu__first_link_svg']);
    self::assertSame('', $stored['menu__first_link_label']);
    self::assertSame(32, $stored['menu__first_link_width']);
    self::assertSame(32, $stored['menu__first_link_height']);
    self::assertFalse($stored['menu__first_link_external_on']);
  }

  /**
   * A dangerous SVG is rejected before it reaches storage.
   */
  public function testUnsafeSvgIsSanitizedOnWrite(): void {
    $this->drupalGet($this->blockConfigureUrl());
    $this->submitForm([
      'settings[extras][menu__first_link_image_on]' => TRUE,
      'settings[extras][first_link_settings][menu__first_link_svg]'
        => '<svg><script>alert(1)</script><path d="M0 0"/></svg>',
    ], 'Save block');

    self::assertSame('', $this->storedBlockSettings()['menu__first_link_svg']);
  }

  /**
   * A safe SVG survives the write with its geometry intact.
   */
  public function testSafeSvgSurvivesTheWrite(): void {
    $this->drupalGet($this->blockConfigureUrl());
    $this->submitForm([
      'settings[extras][menu__first_link_image_on]' => TRUE,
      'settings[extras][first_link_settings][menu__first_link_svg]'
        => '<svg viewBox="0 0 24 24"><path d="M4 4h16v16H4z"/></svg>',
      'settings[extras][first_link_settings][first_link_dimensions]'
        . '[menu__first_link_label]' => 'Home',
    ], 'Save block');

    $stored = $this->storedBlockSettings();
    self::assertStringContainsString(
      'M4 4h16v16H4z',
      $stored['menu__first_link_svg'],
    );
    self::assertSame('Home', $stored['menu__first_link_label']);
  }

  /**
   * The scalar settings are coerced to the types the schema declares.
   */
  public function testScalarSettingsAreCoercedOnSave(): void {
    $this->drupalGet($this->blockConfigureUrl());
    $this->submitForm([
      'settings[responsive][menu__animation_speed_large]' => '120',
      'settings[responsive][menu__animation_speed_small]' => '45',
      'settings[menu_levels][menu__level]' => '2',
      'settings[menu_levels][menu__depth]' => '3',
      'settings[menu_levels][menu__expand_all_items_on]' => FALSE,
      'settings[developer][menu__debug_enabled_on]' => TRUE,
      'settings[mega_menu][menu__mega_level2_headers_on]' => TRUE,
    ], 'Save block');

    $stored = $this->storedBlockSettings();
    self::assertSame(120, $stored['menu__animation_speed_large']);
    self::assertSame(45, $stored['menu__animation_speed_small']);
    self::assertSame(2, $stored['menu__level']);
    self::assertSame(3, $stored['menu__depth']);
    self::assertFalse($stored['menu__expand_all_items_on']);
    self::assertTrue($stored['menu__debug_enabled_on']);
    self::assertTrue($stored['menu__mega_level2_headers_on']);
  }

  /**
   * Keyboard support is part of every menu, so there is nothing to switch.
   *
   * The W3C APG disclosure navigation keys ship on every APEX menu; the old
   * "Enable Keyboard Navigation" checkbox and its menu__keyboard_enabled_on
   * key were removed. This pins that neither comes back.
   */
  public function testThereIsNoKeyboardSetting(): void {
    $this->drupalGet($this->blockConfigureUrl());
    $this->assertSession()->fieldNotExists('settings[accessibility][menu__keyboard_enabled_on]');
    $this->assertSession()->pageTextNotContains('Enable Keyboard Navigation');

    $this->submitForm([], 'Save block');
    self::assertArrayNotHasKey('menu__keyboard_enabled_on', $this->storedBlockSettings());
  }

  /**
   * Choosing another menu type round-trips from the form to a visitor's page.
   *
   * The read-back is anonymous because every link in the fixture menu is an
   * anonymous-only route, so `menu.default_tree_manipulators:checkAccess`
   * empties the tree for the administrator.
   */
  public function testChangingTheMenuTypeReachesThePage(): void {
    $this->drupalGet($this->blockConfigureUrl());
    $this->submitForm([
      'settings[menu_display][menu__type]' => 'mega',
      'settings[responsive][menu__breakpoint]' => '1200',
    ], 'Save block');

    self::assertSame('mega', $this->storedBlockSettings()['menu__type']);

    $this->drupalLogout();
    $this->drupalGet('user/register');
    self::assertContains('apex-menu--type-mega', $this->navModifierClasses());
    self::assertContains('apex-menu--bp-1200', $this->navModifierClasses());
  }

  /**
   * The colors are validated on the server.
   *
   * The fields come from `apex.form.color_field_builder`, whose element
   * validator refuses `#gggggg` posted without the browser.
   */
  public function testColorFieldsAreValidatedOnTheServer(): void {
    $this->drupalGet($this->blockConfigureUrl());
    $field = $this->getSession()->getPage()->find(
      'css',
      '[name="' . $this->colorField('menu__style_text_color') . '"]',
    );
    self::assertNotNull($field, 'The text color field rendered.');
    self::assertSame('^#[a-fA-F0-9]{6}$', $field->getAttribute('pattern'));

    $this->submitForm([
      'settings[menu_style][colors][custom_colors_on]' => TRUE,
      $this->colorField('menu__style_text_color') => '#gggggg',
    ], 'Save block');

    $this->assertSession()->elementExists('css', '.messages--error');
    self::assertNotSame(
      '#gggggg',
      $this->storedBlockSettings()['menu__style_text_color'],
    );
  }

  /**
   * The form opens on a clamped value.
   *
   * The schema carries `Length: 7` and the hex `Regex`, and the builder
   * derives `#maxlength` from it. The form shows the clamped value; config
   * keeps the stored one, so a page load never rewrites it.
   */
  public function testAnOverlongStoredColorIsClampedInTheFormButNotInConfig(): void {
    $color = 'rgba(255, 255, 255, 0.5)';
    $this->reconfigureMenuBlock(['menu__style_bg_color' => $color]);

    $this->drupalGet($this->blockConfigureUrl());
    $this->assertSession()->fieldValueEquals(
      $this->colorField('menu__style_bg_color'),
      'rgba(25',
    );
    self::assertSame($color, $this->storedBlockSettings()['menu__style_bg_color']);
  }

  /**
   * A wrong-shape stored color still blocks saves (open).
   *
   * The clamp fixes only what truncation can fix: `rgba(255, 255, 255, 0.5)`
   * truncates to `rgba(25`, still not hex, so saving an unrelated field is
   * refused on a field the administrator never touched. The stored value is
   * schema-invalid (hex `Regex`), so it arrives only by bypassing validation.
   */
  public function testAStoredColorTheSchemaRefusesStillBlocksTheSave(): void {
    $this->reconfigureMenuBlock([
      'menu__style_bg_color' => 'rgba(255, 255, 255, 0.5)',
    ]);

    $this->drupalGet($this->blockConfigureUrl());
    $this->submitForm([
      'settings[menu_levels][menu__depth]' => '2',
    ], 'Save block');

    $this->assertSession()->elementExists('css', '.messages--error');
    $this->assertSession()->pageTextContains('must be a six-digit hex color');
    self::assertSame(0, $this->storedBlockSettings()['menu__depth']);
  }

  /**
   * The large-screen speed is offered to click mode only, and so is its note.
   *
   * Hover mode above the breakpoint is revealed by CSS alone, so
   * `calculateDuration()`, the only consumer of this number, is never called
   * and the field would do nothing.
   *
   * Asserted from `data-drupal-states`, which `FormHelper::processStates()`
   * (core, FormHelper.php:212) encodes server-side, so no browser is needed.
   *
   * The small-screen field must not carry the condition: under the breakpoint
   * a hover menu falls back to the click handlers, so that value is used.
   */
  public function testTheLargeScreenSpeedIsHiddenInHoverMode(): void {
    $this->drupalGet($this->blockConfigureUrl());
    $assert = $this->assertSession();

    $mode = 'settings[menu_display][menu__interaction_mode]';
    $large = $assert->fieldExists(
      'settings[responsive][menu__animation_speed_large]',
    );
    $states = Json::decode(
      (string) $large->getAttribute('data-drupal-states'),
    );

    self::assertSame(
      ['visible' => [":input[name=\"{$mode}\"]" => ['!value' => 'hover']]],
      $states,
    );

    // The mega note describes that field, so it is gated on the mode too.
    $note = $assert->elementExists(
      'css',
      '[data-drupal-states*="menu__interaction_mode"].description',
    );
    $noteStates = Json::decode(
      (string) $note->getAttribute('data-drupal-states'),
    );
    self::assertSame('hover', $noteStates['visible'][":input[name=\"{$mode}\"]"]['!value']);
    self::assertSame(
      'mega',
      $noteStates['visible'][':input[name="settings[menu_display][menu__type]"]']['value'],
    );

    // The small-screen field is deliberately left ungated.
    $small = $assert->fieldExists(
      'settings[responsive][menu__animation_speed_small]',
    );
    self::assertNull($small->getAttribute('data-drupal-states'));
  }

  /**
   * The feature provider declares block keys and is one key short.
   */
  public function testFeatureProviderKeyListDisagreesWithThePlugin(): void {
    $declared = $this->container->get('apex_menu.feature_provider')
      ->getSettingsKeys();
    $stored = array_keys($this->storedBlockSettings());

    self::assertContains('menu__style_hover_text_color', $stored);
    self::assertNotContains('menu__style_hover_text_color', $declared);

    // The declared keys are block config; the ownership map scans
    // `{theme}.settings`.
    $themeSettings = $this->config('apex_theme.settings')->getRawData();
    foreach ($declared as $key) {
      self::assertArrayNotHasKey($key, $themeSettings);
    }
  }

}
