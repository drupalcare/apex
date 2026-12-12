<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_off_canvas\Functional;

use Drupal\Tests\apex\Functional\ApexThemeBrowserTestBase;
use Drupal\Tests\apex_off_canvas\Traits\OffCanvasSchemaTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The form half: eight fields across three sections, and their four statements.
 *
 * This module declares no route. Its admin surface is one event subscriber
 * reaching into a tab group another module builds, and every way that
 * coupling can break is silent: `onThemeSettingsFormAlter()` returns early
 * when `apex_settings` or `apex_settings.nav_offcanvas` is missing, and
 * `addRegionConfigSettings()` when `nav_offcanvas.region_configuration` is.
 * The result is a settings page that renders perfectly without this module's
 * eight fields and logs nothing; only a rendered page can show it.
 *
 * Each setting is stated four times:
 *
 *   - `config/schema/apex_off_canvas.schema.yml` declares a `default_value`, a
 *     `Range` per number and a `Choice` list for the position.
 *   - `OffCanvasConfigInterface` declares the same defaults as constants.
 *   - `OffCanvasFormBuilder` re-types every range as `#min`/`#max` and the
 *     choice list as `#options`, and reads the constants for `#default_value`.
 *   - `OffCanvasConfig` re-reads the constants as runtime fallbacks (pinned in
 *     OffCanvasRenderTest, where they are observable as CSS).
 *
 * `OffCanvasDefaultsDriftTest` pins schema `default_value` against the
 * constants. This class asserts the pair it cannot see: the six `Range` bounds
 * against the twelve `#min`/`#max` literals, and the values a site builder
 * sees in a browser.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_off_canvas')]
#[RunTestsInSeparateProcesses]
final class OffCanvasSettingsFormTest extends ApexThemeBrowserTestBase {

  use OffCanvasSchemaTrait;

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex_off_canvas'];

  /**
   * {@inheritdoc}
   *
   * The form builds the off-canvas sections only when `nav_offcanvas` holds an
   * enabled block, and apex_theme ships its off-canvas block disabled, so a
   * stock install has none. Any block will do; the region is what is wired.
   */
  protected function setUp(): void {
    parent::setUp();
    $this->drupalPlaceBlock('system_powered_by_block', [
      'region' => 'nav_offcanvas',
      'theme' => 'apex_theme',
      'id' => 'off_canvas_test_block',
    ]);
    $this->rebuildAll();
  }

  /**
   * The theme settings form this module writes into.
   */
  private const FORM_PATH = 'admin/appearance/settings/apex_theme';

  /**
   * The permissions needed to reach that form at all.
   *
   * @var list<string>
   */
  private const ADMIN_PERMISSIONS = [
    'administer themes',
    'access administration pages',
  ];

  /**
   * Every field name, grouped by the section that builds it.
   *
   * One list, because the browser posts these names, `apex_theme.settings`
   * stores them, `OffCanvasConfig` reads them back by string, and
   * `ApexOffCanvasFeatureProvider::getSettingsKeys()` names all eight again.
   *
   * @var array<string, list<string>>
   */
  private const FIELDS = [
    'region_configuration' => [
      'off_canvas__position',
      'off_canvas__animation_speed',
      'off_canvas__zindex',
    ],
    'panel_dimensions' => [
      'off_canvas__width_sm_min',
      'off_canvas__width_sm_max',
      'off_canvas__width_lg_min',
      'off_canvas__width_lg_max',
    ],
    'trigger_button' => [
      'off_canvas__trigger_svg',
    ],
  ];

  /**
   * All three sections and all eight fields render.
   *
   * The two tabs are asserted by title because the subscriber creates them;
   * the region-configuration fields are appended to a tab it does not own, so
   * their presence proves the coupling and the tabs' presence proves the
   * build.
   */
  public function testAllThreeSectionsAndAllEightFieldsRender(): void {
    $this->drupalLogin($this->drupalCreateUser(self::ADMIN_PERMISSIONS));
    $this->drupalGet(self::FORM_PATH);

    $assert = $this->assertSession();
    $assert->statusCodeEquals(200);
    $assert->pageTextContains('Panel Dimensions');
    $assert->pageTextContains('Trigger Button');
    $assert->pageTextContains('Off-Canvas Position');

    foreach (self::FIELDS as $fields) {
      foreach ($fields as $field) {
        $assert->fieldExists($field);
      }
    }
  }

  /**
   * Every field renders the default its schema declares.
   *
   * The browser-visible end of the defaults chain: `OffCanvasFormBuilder` reads
   * `OffCanvasConfigInterface`'s constants for `#default_value`, and
   * `apex_theme.settings` ships no `off_canvas__*` key, so on a fresh install
   * this compares the constant shown against the schema that declares it.
   */
  public function testEveryFieldRendersTheDefaultItsSchemaDeclares(): void {
    $this->drupalLogin($this->drupalCreateUser(self::ADMIN_PERMISSIONS));
    $this->drupalGet(self::FORM_PATH);

    $defaults = $this->offCanvasSchemaDefaults();
    $this->assertCount(
      count(array_merge(...array_values(self::FIELDS))),
      $defaults,
      'The schema and this test disagree on how many settings exist.',
    );

    foreach ($defaults as $field => $default) {
      if (!is_string($field)) {
        continue;
      }
      $this->assertSame(
        (string) $default,
        (string) $this->assertSession()->fieldExists($field)->getValue(),
        sprintf('%s renders a default the schema does not declare.', $field),
      );
    }
  }

  /**
   * All six number fields render the bounds their schema constraints declare.
   *
   * Twelve literals in `OffCanvasFormBuilder` against six `Range` constraints
   * in the schema. The bounds are the only guard on these values: the runtime
   * builder applies no clamp, so a number past the browser reaches the emitted
   * CSS unaltered (pinned in OffCanvasRenderTest).
   */
  public function testAllSixNumberFieldsRenderTheirSchemaRange(): void {
    $this->drupalLogin($this->drupalCreateUser(self::ADMIN_PERMISSIONS));
    $this->drupalGet(self::FORM_PATH);

    $ranges = $this->offCanvasSchemaRanges();
    $this->assertCount(6, $ranges, 'The schema no longer ranges six numbers.');

    foreach ($ranges as $field => $range) {
      if (!is_string($field)) {
        continue;
      }
      $element = $this->assertSession()->fieldExists($field);
      $this->assertSame(
        (string) $range['min'],
        (string) $element->getAttribute('min'),
        sprintf('%s renders a minimum the schema does not declare.', $field),
      );
      $this->assertSame(
        (string) $range['max'],
        (string) $element->getAttribute('max'),
        sprintf('%s renders a maximum the schema does not declare.', $field),
      );
    }
  }

  /**
   * The position select offers exactly the values its schema allows.
   *
   * A `Choice` list and an `#options` array are the same fact written twice.
   * Theme settings are not validated against schema constraints on save and
   * `OffCanvasConfig` has no allowlist, so a forbidden option would go
   * straight into a class name on `#nav-offcanvas`.
   */
  public function testThePositionSelectOffersExactlyTheSchemaChoices(): void {
    $this->drupalLogin($this->drupalCreateUser(self::ADMIN_PERMISSIONS));
    $this->drupalGet(self::FORM_PATH);

    $choices = $this->offCanvasSchemaChoices();
    $this->assertSame(
      ['off_canvas__position'],
      array_keys($choices),
      'The schema constrains a different set of settings by Choice.',
    );

    $element = $this->assertSession()->fieldExists('off_canvas__position');
    $rendered = [];
    foreach ($element->findAll('css', 'option') as $option) {
      $rendered[] = (string) $option->getAttribute('value');
    }
    // Order is presentation (the select offers the default, right, first);
    // membership is the contract.
    sort($rendered);
    $allowed = $choices['off_canvas__position'];
    sort($allowed);
    $this->assertSame($allowed, $rendered);
  }

  /**
   * A save stores all eight values under apex_theme.settings.
   *
   * The subscriber only builds the elements; the coordinator's submit handler
   * writes them, so a field it does not know about is posted and dropped
   * without a trace. The four width fields are nested inside two `fieldset`
   * elements, which produces a nested value tree if a `#tree` ever appears
   * above them.
   */
  public function testASaveStoresAllEightValues(): void {
    $this->drupalLogin($this->drupalCreateUser(self::ADMIN_PERMISSIONS));
    $this->drupalGet(self::FORM_PATH);
    $this->submitForm([
      'off_canvas__position' => 'left',
      'off_canvas__animation_speed' => 250,
      'off_canvas__zindex' => 777,
      'off_canvas__width_sm_min' => 200,
      'off_canvas__width_sm_max' => 300,
      'off_canvas__width_lg_min' => 500,
      'off_canvas__width_lg_max' => 700,
      'off_canvas__trigger_svg' => '<svg viewBox="0 0 8 8"></svg>',
    ], 'Save configuration');

    $this->assertSession()->statusCodeEquals(200);
    $settings = $this->config('apex_theme.settings');
    $this->assertSame('left', $settings->get('off_canvas__position'));
    $this->assertSame(250, (int) $settings->get('off_canvas__animation_speed'));
    $this->assertSame(777, (int) $settings->get('off_canvas__zindex'));
    $this->assertSame(200, (int) $settings->get('off_canvas__width_sm_min'));
    $this->assertSame(300, (int) $settings->get('off_canvas__width_sm_max'));
    $this->assertSame(500, (int) $settings->get('off_canvas__width_lg_min'));
    $this->assertSame(700, (int) $settings->get('off_canvas__width_lg_max'));
    $this->assertSame(
      '<svg viewBox="0 0 8 8"/>',
      $settings->get('off_canvas__trigger_svg'),
      'The stored SVG is not what the sanitizer returns for this input.',
    );
  }

  /**
   * A hostile trigger SVG never rests in config.
   *
   * Core's theme-settings submit stores the raw textarea value; the module's
   * `submitForm()` runs afterwards and overwrites it with the sanitizer's
   * output. `SvgSanitizer` rejects dangerous markup outright, so a payload
   * carrying `<script>` collapses to the empty string and the trigger falls
   * back to the theme's icon.
   *
   * Asserted on config, not the page: the render path sanitizes again, so a
   * page assertion would pass with this handler deleted and leave untrusted
   * markup at rest.
   */
  public function testAHostileTriggerSvgIsSanitizedBeforeItRests(): void {
    $this->drupalLogin($this->drupalCreateUser(self::ADMIN_PERMISSIONS));
    $this->drupalGet(self::FORM_PATH);
    $this->submitForm([
      'off_canvas__trigger_svg' =>
        '<svg onload="alert(1)"><script>alert(2)</script></svg>',
    ], 'Save configuration');

    $this->assertSame(
      '',
      $this->config('apex_theme.settings')->get('off_canvas__trigger_svg'),
      'Untrusted SVG markup was stored verbatim.',
    );
  }

  /**
   * A width minimum above its own maximum is refused.
   *
   * Each width is also validated against its pair, or `min: 800 / max: 100`
   * would save and the CSS would let the minimum win.
   * ThemeSettingsSubscriber::validateWidths() compares the pair and nothing is
   * stored when it fails.
   */
  public function testAWidthMinimumAboveItsMaximumIsRefused(): void {
    $this->drupalLogin($this->drupalCreateUser(self::ADMIN_PERMISSIONS));
    $this->drupalGet(self::FORM_PATH);
    $before = $this->config('apex_theme.settings')->get('off_canvas__width_sm_min');
    $this->submitForm([
      'off_canvas__width_sm_min' => 800,
      'off_canvas__width_sm_max' => 100,
    ], 'Save configuration');

    $this->assertSession()->pageTextContains('The maximum width must be at least the minimum width');
    $this->assertSame(
      $before,
      $this->config('apex_theme.settings')->get('off_canvas__width_sm_min'),
      'A refused submit stored the crossed pair anyway.',
    );
  }

}
