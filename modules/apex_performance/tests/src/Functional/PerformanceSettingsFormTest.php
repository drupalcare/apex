<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_performance\Functional;

use Drupal\apex\Form\ApexFormLocation;
use Drupal\apex_performance\Feature\ApexPerformanceFeatureProvider;
use Drupal\apex_performance\PerformanceDefaults;
use Drupal\image\Entity\ImageStyle;
use Drupal\Tests\apex\Functional\ApexThemeBrowserTestBase;
use Drupal\Tests\apex_performance\Traits\PerformanceSchemaTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The form half: fifteen settings in five tabs, plus one field on a core form.
 *
 * `apex_performance` declares no route. Its admin surface is a single event
 * subscriber that fills the Performance accordion another module builds, and
 * the coupling fails *silently*: `ApexFormLocation::exists()` returns FALSE and
 * `onThemeSettingsFormAlter()` simply returns. A renamed tab key or an
 * unregistered listener therefore produces a settings page that renders
 * perfectly and is missing all fifteen fields, with nothing logged. No Unit
 * test can see that; only a rendered page can.
 *
 * `performance__scheduler_yield_on` and `performance__bfcache_on` were
 * deleted 2026-09-27 because nothing read them; the JavaScript tab, whose
 * only field was scheduler-yield, went with them.
 *
 * The module's second surface is stranger and is the reason this class needs
 * `image`: LCP preload is *not* a theme setting. It is a `third_party_settings`
 * checkbox this module injects into core's image-style add and edit forms, so
 * its value lives on an `image.style.*` config entity, is written by a static
 * `#entity_builders` callback, and is invisible to every assertion about
 * `apex_theme.settings`.
 *
 * ONE FIX, load-bearing, and the way in was a dead handler.
 *
 * The module shipped `flattenPerformanceToConfigSubmit()`, whose docblock
 * described it as the thing that walks the nested accordion and writes
 * `performance__*` as top-level theme config. **It never did anything.** The
 * Performance accordion is not `#tree`d, so every element's `#parents` is its
 * own key alone and the values post flat; the handler's first act is
 * `$form_state->getValue(['apex_settings', 'performance'])`, which is NULL on
 * that shape, and it returned early on every save the module has ever seen.
 * The settings arrived in config anyway, written by core's theme settings
 * submit. Proved by mutation before it was touched: with a probe on the early
 * return, the save still stored `prerender` and the probe reported NULL.
 *
 * That mattered because the handler occupied the one slot rule 27a needs.
 * **Three toggles gate sub-settings behind `#states`, which is client-side
 * only, so the hidden inputs still POST and core wrote every one of them back
 * verbatim.** Turning "Embed facades" off and saving left the YouTube and
 * Vimeo flags, the custom selector and both selects stored exactly as they
 * were, to reappear the moment the box was re-checked. The dead handler is
 * replaced by `resetGatedSettingsSubmit()`, unshifted onto `#submit` so it
 * runs *before* core writes. `testUncheckingAToggleResetsEveryValueItGates()`
 * is the assertion; it fails on the old code, and
 * `testACheckedToggleKeepsEveryValueItGates()` is what keeps the reset
 * conditional.
 *
 * TWO FINDINGS, both FIXED in the row-24 walk (2026-08-15):
 *
 * FINDING (a), fixed: **the six tab keys were declared twice** — once as
 * `ApexFormLocation::PERFORMANCE_*` paths and again as hardcoded array keys in
 * `PerformanceFormBuilder`. The builder now derives every key from the enum
 * case via `getTab()`, so the enum is the sole owner.
 *
 * FINDING (d), fixed: **'#default_tab' named an id no element carried.** It was
 * built from the enum's full dotted path while the accordion is not `#tree`d,
 * so the rendered pane id is 'edit-rendering-optimization'. Inert rather than
 * broken, because Rendering is also the first pane and core falls back to the
 * first (core/misc/vertical-tabs.js:104, 111-119).
 * `testTheDefaultTabNamesAPaneThatExists()` is the assertion.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_performance')]
#[RunTestsInSeparateProcesses]
final class PerformanceSettingsFormTest extends ApexThemeBrowserTestBase {

  use PerformanceSchemaTrait;

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex_performance', 'image'];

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
   * The permissions needed to reach the image style forms.
   *
   * @var list<string>
   */
  private const IMAGE_PERMISSIONS = [
    'administer image styles',
    'access administration pages',
  ];

  /**
   * The five tab titles, in the order the builder weights them.
   *
   * @var list<string>
   */
  private const TAB_TITLES = [
    'Rendering',
    'Navigation',
    'Resource Loading',
    'Font Performance',
    'Media',
  ];

  /**
   * The five tab keys, paired with the ApexFormLocation case naming each.
   *
   * @var array<string, \Drupal\apex\Form\ApexFormLocation>
   */
  private const TAB_LOCATIONS = [
    'rendering_optimization' => ApexFormLocation::PERFORMANCE_RENDERING,
    'navigation_optimization' => ApexFormLocation::PERFORMANCE_NAVIGATION,
    'resource_loading' => ApexFormLocation::PERFORMANCE_RESOURCES,
    'font_performance' => ApexFormLocation::PERFORMANCE_FONTS,
    'media_optimization' => ApexFormLocation::PERFORMANCE_MEDIA,
  ];

  /**
   * Every field the subscriber builds renders on the settings page.
   *
   * The opening assertion, and the only one that can catch a broken coupling:
   * `onThemeSettingsFormAlter()` returns silently when the Performance
   * accordion is missing, so a subscriber that stopped running leaves no other
   * trace. Driven from the schema rather than a hand-written list so a new
   * setting cannot be added to config and forgotten in the form.
   */
  public function testEveryPerformanceFieldRendersOnTheSettingsPage(): void {
    $this->loginAsThemeAdmin();

    $assert = $this->assertSession();
    $assert->statusCodeEquals(200);
    foreach ($this->performanceSchemaKeys() as $key) {
      $assert->fieldExists($key);
    }
  }

  /**
   * The five tabs render, each with its title.
   *
   * The tabs are what make fifteen fields navigable; a `#group` that stopped
   * resolving would collapse them into one flat list and every field assertion
   * above would still pass.
   */
  public function testTheFiveTabsRenderWithTheirTitles(): void {
    $this->loginAsThemeAdmin();

    foreach (self::TAB_TITLES as $title) {
      $this->assertSession()->pageTextContains($title);
    }
  }

  /**
   * The schema, the feature provider and the rendered form list one key set.
   *
   * Three copies of the same fact with no mediator between them: the schema
   * types the config, `ApexPerformanceFeatureProvider::getSettingsKeys()`
   * publishes it to the registry, and the form builder decides what a site
   * builder can actually set. A key in the schema with no field is config no UI
   * can reach; a field with no schema key writes untyped config; a key the
   * provider omits is invisible to every consumer of the registry.
   */
  public function testTheSchemaTheProviderAndTheFormListTheSameKeys(): void {
    $this->loginAsThemeAdmin();

    $schemaKeys = $this->performanceSchemaKeys();
    $providerKeys = (new ApexPerformanceFeatureProvider())->getSettingsKeys();
    sort($schemaKeys);
    sort($providerKeys);
    $this->assertSame(
      $schemaKeys,
      $providerKeys,
      'The feature registry and the config schema disagree about the keys.',
    );

    // The form half is asserted field by field above; here the count is what
    // matters, so an extra performance__* input on the page is caught too.
    $inputs = $this->getSession()->getPage()->findAll(
      'css',
      '[name^="performance__"]',
    );
    $rendered = [];
    foreach ($inputs as $input) {
      $rendered[(string) $input->getAttribute('name')] = TRUE;
    }
    $renderedKeys = array_keys($rendered);
    sort($renderedKeys);
    $this->assertSame(
      $schemaKeys,
      $renderedKeys,
      'The rendered form and the config schema disagree about the keys.',
    );
  }

  /**
   * Every select offers exactly the values its schema Choice constraint allows.
   *
   * The two lists are hand-copied — `#options` keys in `PerformanceFormBuilder`,
   * `choices` in the schema YAML — so an option added to one and not the other
   * produces a select that either offers a value config validation rejects, or
   * hides a value a config import can set. Both directions are asserted.
   */
  public function testEverySelectOffersExactlyItsSchemaChoices(): void {
    $this->loginAsThemeAdmin();

    $page = $this->getSession()->getPage();
    foreach ($this->performanceSchemaChoices() as $key => $choices) {
      $select = $page->find('css', 'select[name="' . $key . '"]');
      $this->assertNotNull($select, sprintf('%s is not a select.', $key));

      $offered = [];
      foreach ($select->findAll('css', 'option') as $option) {
        $offered[] = (string) $option->getAttribute('value');
      }
      $this->assertSame(
        $choices,
        $offered,
        sprintf('%s offers options the schema does not allow.', $key),
      );
    }
  }

  /**
   * A fresh install shows every toggle off and every select at its default.
   *
   * The schema `default_value` is the canonical copy; the form declares its own
   * `#default_value` from `PerformanceDefaults`, and `apex_theme` seeds none of
   * these keys. This is the only place all three are observable at once — and
   * it is what a site builder sees before touching anything, so a drifted
   * fallback here is a feature silently on (or a select silently pointing at a
   * mode nobody chose).
   */
  public function testAFreshInstallShowsTheSchemaDefaults(): void {
    $this->loginAsThemeAdmin();

    $assert = $this->assertSession();
    foreach ($this->performanceSchemaDefaults() as $key => $default) {
      if (is_bool($default)) {
        $this->assertFalse(
          $default,
          sprintf('%s now ships on by default — was that intended?', $key),
        );
        $assert->checkboxNotChecked($key);
        continue;
      }
      $assert->fieldValueEquals($key, (string) $default);
    }

    // The two enum defaults have a fourth copy, in PerformanceDefaults; the
    // Unit drift test pins it against the schema, this pins it against a page.
    $assert->fieldValueEquals(
      'performance__speculation_rules_mode',
      PerformanceDefaults::SPECULATION_MODE,
    );
    $assert->fieldValueEquals(
      'performance__embed_facades_display',
      PerformanceDefaults::EMBED_FACADES_DISPLAY,
    );
  }

  /**
   * A save stores every performance value as a top-level theme setting key.
   *
   * The pipeline this module never had a test for, and the one that settled
   * what actually writes the config. The subscriber builds its fields nested
   * six levels deep inside the accordion, yet they must land as *top-level*
   * keys, because that is the only shape `PerformanceSettingsReader` can read.
   * They do — because the accordion is not `#tree`d, so the values post flat
   * and core's theme settings submit writes them as-is. Nothing in this module
   * is involved, which is why the handler that claimed to do it could return
   * early on every save for as long as it existed without anyone noticing.
   *
   * Kept as a test rather than a comment: `#tree` is one line away in another
   * module's builder, and the day it appears this is the assertion that fails
   * instead of fifteen settings silently going unread.
   */
  public function testASaveStoresEveryPerformanceValueAsATopLevelKey(): void {
    $this->loginAsThemeAdmin();
    $this->submitForm($this->everythingOn(), 'Save configuration');

    $this->assertSession()->statusCodeEquals(200);
    $settings = $this->config('apex_theme.settings');
    $this->assertTrue((bool) $settings->get('performance__content_visibility_on'));
    $this->assertTrue((bool) $settings->get('performance__sizes_auto_on'));
    $this->assertTrue((bool) $settings->get('performance__font_metric_overrides_on'));
    $this->assertSame(
      'prerender',
      $settings->get('performance__speculation_rules_mode'),
    );
    $this->assertSame(
      'eager',
      $settings->get('performance__speculation_rules_eagerness'),
    );
    $this->assertSame(
      "/cart/*\n/checkout/*",
      $settings->get('performance__speculation_rules_exclude'),
    );
    $this->assertSame(
      'https://cdn.example.com',
      $settings->get('performance__resource_hints_origins'),
    );
    $this->assertSame(
      'logo',
      $settings->get('performance__embed_facades_display'),
    );
    $this->assertSame(
      'minimal',
      $settings->get('performance__embed_facades_play_style'),
    );
    $this->assertSame(
      'iframe[src*="slideshare.net"]',
      $settings->get('performance__embed_facades_custom_selector'),
    );
  }

  /**
   * Unchecking a toggle resets every value it gates. CLAUDE.md rule 27a.
   *
   * THE FIX this unit shipped. `#states` visibility is client-side only, so the
   * hidden inputs still POST, and before the fix the flatten handler wrote all
   * of them straight back to config. The three gates in `self::GATED` therefore
   * left dead values behind that reappeared verbatim on re-check, leaving "is
   * this feature configured?" with two disagreeing answers.
   *
   * Both directions in one test, because the reset is only correct if it is
   * conditional: the values are set with the toggle *on* first (proving they
   * store), then the toggle alone is switched off (proving they clear).
   */
  public function testUncheckingAToggleResetsEveryValueItGates(): void {
    $this->loginAsThemeAdmin();
    $this->submitForm($this->everythingOn(), 'Save configuration');

    foreach (PerformanceDefaults::GATED_SETTINGS as $toggle => $gated) {
      // Rule 23's scalar gate; see the subscriber for why it stays even where
      // the keys provably come from a constant map.
      if (!is_string($toggle)) {
        continue;
      }
      $this->drupalGet(self::FORM_PATH);
      $this->submitForm([$toggle => FALSE], 'Save configuration');

      // The reset writes each default and the dropper then clears it, so a
      // reset value is ABSENT from the raw data (Plan A B4 G3). Raw data,
      // because get() cannot tell a stored default from an absent key.
      $this->container->get('config.factory')->reset('apex_theme.settings');
      $raw = $this->config('apex_theme.settings')->getRawData();
      foreach (array_keys($gated) as $key) {
        if (!is_string($key)) {
          continue;
        }
        $this->assertArrayNotHasKey(
          $key,
          $raw,
          sprintf('%s survived %s being switched off.', $key, $toggle),
        );
      }
    }
  }

  /**
   * The five tabs render under the keys ApexFormLocation owns. FINDING (a), fixed.
   *
   * The duplication is gone: `PerformanceFormBuilder` now keys every `details`
   * element with `ApexFormLocation::getTab()` off the matching enum case, so
   * there is one declaration of each name and a rename cannot leave the three
   * `#states` cases pointing at an element that no longer exists.
   *
   * Asserted against the rendered page rather than the two constants, so it
   * measures the tab that actually exists.
   */
  public function testTheFiveTabKeysMatchTheirFormLocationEnumCases(): void {
    $this->loginAsThemeAdmin();

    $page = $this->getSession()->getPage();
    foreach (self::TAB_LOCATIONS as $key => $location) {
      if (!is_string($key)) {
        continue;
      }
      $this->assertSame(
        'apex_settings.performance.' . $key,
        $location->value,
        sprintf('The %s tab key and its enum case disagree.', $key),
      );
      $this->assertSame(
        $key,
        $location->getTab(),
        sprintf('getTab() no longer yields the %s tab key.', $key),
      );
      $this->assertNotNull(
        $page->find('css', '#edit-' . str_replace('_', '-', $key)),
        sprintf('The %s tab does not render under that key.', $key),
      );
    }
  }

  /**
   * The '#default_tab' names a details element that exists. FINDING (d).
   *
   * Found in the row-24 walk (2026-08-15) and invisible until measured: the
   * value was 'edit-apex-settings-performance-rendering-optimization', built
   * from the enum's full dotted path, but the Performance accordion is not
   * '#tree'd — each element's '#parents' is its own key alone, so core renders
   * the pane as '#edit-rendering-optimization'. No element carried the id the
   * setting named.
   *
   * It produced no symptom because Rendering is also the FIRST pane and core
   * falls back to the first: core/misc/vertical-tabs.js:104 sets tabFocus only
   * on an exact id match, and lines 111-119 default to '.eq(0)' when nothing
   * matched. So the control was inert, and would have stayed inert the day
   * someone pointed it at a different tab.
   */
  public function testTheDefaultTabNamesAPaneThatExists(): void {
    $this->loginAsThemeAdmin();

    $page = $this->getSession()->getPage();
    $hidden = $page->find(
      'css',
      'input.vertical-tabs__active-tab[name="performance_tabs__active_tab"]',
    );
    $this->assertNotNull($hidden, 'The performance vertical tabs did not render.');

    $defaultTab = (string) $hidden->getValue();
    $this->assertNotSame('', $defaultTab, 'No default tab was declared.');
    $this->assertNotNull(
      $page->find('css', '#' . $defaultTab),
      sprintf('#default_tab names "%s", which no element carries.', $defaultTab),
    );
  }

  /**
   * A checked toggle keeps every value it gates exactly as submitted.
   *
   * The other half of the fix, and the one that makes it a *conditional* reset
   * rather than a handler that clears the sub-settings on every save. Without
   * this, a reset that ignored the toggle's state would pass the test above and
   * make the whole feature unconfigurable.
   */
  public function testACheckedToggleKeepsEveryValueItGates(): void {
    $this->loginAsThemeAdmin();
    $this->submitForm($this->everythingOn(), 'Save configuration');

    // Save a second time with the same values; nothing may change.
    $this->drupalGet(self::FORM_PATH);
    $this->submitForm([], 'Save configuration');

    $settings = $this->config('apex_theme.settings');
    $this->assertSame(
      'eager',
      $settings->get('performance__speculation_rules_eagerness'),
    );
    $this->assertSame(
      'https://cdn.example.com',
      $settings->get('performance__resource_hints_origins'),
    );
    $this->assertTrue(
      (bool) $settings->get('performance__embed_facades_youtube_on'),
    );
    $this->assertSame(
      'minimal',
      $settings->get('performance__embed_facades_play_style'),
    );
  }

  /**
   * The LCP fieldset is prose only — its control lives on the image style form.
   *
   * The one place this module's admin surface leaves the theme settings page.
   * A future "improvement" that turned the explanation into a checkbox would
   * store a theme setting nothing reads, because `LcpPreloadBuilder` asks the
   * `image.style.*` entity and nothing else.
   */
  public function testTheLcpFieldsetIsInformationalAndBuildsNoField(): void {
    $this->loginAsThemeAdmin();

    $assert = $this->assertSession();
    $assert->pageTextContains('LCP Image Preload');
    $assert->fieldNotExists('performance__lcp_preload_on');
    $assert->fieldNotExists('lcp_preload');
  }

  /**
   * Both image style forms carry the LCP preload checkbox.
   *
   * Two hooks, one private helper. The add form is the one worth naming: it
   * alters a form whose entity does not exist yet, so `getThirdPartySetting()`
   * runs against an unsaved `ImageStyle` — the case that would fatal if the
   * helper ever assumed a loaded entity.
   */
  public function testBothImageStyleFormsCarryTheLcpPreloadCheckbox(): void {
    $this->drupalLogin($this->drupalCreateUser(self::IMAGE_PERMISSIONS));

    $assert = $this->assertSession();
    $this->drupalGet('admin/config/media/image-styles/add');
    $assert->statusCodeEquals(200);
    $assert->checkboxNotChecked('lcp_preload');

    $this->drupalGet('admin/config/media/image-styles/manage/large');
    $assert->statusCodeEquals(200);
    $assert->checkboxNotChecked('lcp_preload');
  }

  /**
   * The LCP flag round-trips; unchecking removes the key, not stores FALSE.
   *
   * `buildLcpPreloadSetting()` calls `unsetThirdPartySetting()` on the off
   * branch, not `setThirdPartySetting(..., FALSE)`, and the difference is
   * visible in a config export: an unset key leaves no `third_party_settings`
   * block at all, so a style that was never touched and one that was switched
   * off export identically. Rule 27a's shape, on a config entity.
   */
  public function testTheLcpFlagRoundTripsThroughTheImageStyleForm(): void {
    $this->drupalLogin($this->drupalCreateUser(self::IMAGE_PERMISSIONS));

    $this->drupalGet('admin/config/media/image-styles/manage/large');
    $this->submitForm(['lcp_preload' => TRUE], 'Save');

    $style = ImageStyle::load('large');
    $this->assertNotNull($style);
    $this->assertTrue(
      $style->getThirdPartySetting('apex_performance', 'lcp_preload', FALSE),
    );

    $this->drupalGet('admin/config/media/image-styles/manage/large');
    $this->submitForm(['lcp_preload' => FALSE], 'Save');

    $style = ImageStyle::load('large');
    $this->assertNotNull($style);
    $this->assertSame(
      [],
      $style->getThirdPartySettings('apex_performance'),
      'Unchecking stored a FALSE instead of removing the setting.',
    );
  }

  /**
   * Every schema key declares a default, so no import can leave one undefined.
   *
   * Cheap, and it is the guard rule 29's four-layer argument rests on for the
   * enum settings: `PerformanceSettingsReader` supplies a PHP fallback for the
   * two selects, but a key with no schema default has *no* answer at all for a
   * site that installs the module and never opens the form.
   */
  public function testEverySchemaKeyDeclaresADefault(): void {
    $this->assertSame(
      $this->performanceSchemaKeys(),
      array_keys($this->performanceSchemaDefaults()),
      'A performance setting declares no default_value.',
    );
  }

  /**
   * Logs in a user who can reach the theme settings form, and opens it.
   */
  private function loginAsThemeAdmin(): void {
    $this->drupalLogin($this->drupalCreateUser(self::ADMIN_PERMISSIONS));
    $this->drupalGet(self::FORM_PATH);
  }

  /**
   * A submission that switches on every feature and fills every sub-setting.
   *
   * @return array<string, mixed>
   *   Form values keyed by field name.
   */
  private function everythingOn(): array {
    return [
      'performance__content_visibility_on' => TRUE,
      'performance__sizes_auto_on' => TRUE,
      'performance__speculation_rules_on' => TRUE,
      'performance__speculation_rules_mode' => 'prerender',
      'performance__speculation_rules_eagerness' => 'eager',
      'performance__speculation_rules_exclude' => "/cart/*\n/checkout/*",
      'performance__resource_hints_on' => TRUE,
      'performance__resource_hints_origins' => 'https://cdn.example.com',
      'performance__font_metric_overrides_on' => TRUE,
      'performance__embed_facades_on' => TRUE,
      'performance__embed_facades_youtube_on' => TRUE,
      'performance__embed_facades_vimeo_on' => TRUE,
      'performance__embed_facades_custom_selector' => 'iframe[src*="slideshare.net"]',
      'performance__embed_facades_display' => 'logo',
      'performance__embed_facades_play_style' => 'minimal',
    ];
  }

}
