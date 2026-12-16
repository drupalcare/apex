<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_theme_settings\Functional;

use Drupal\Tests\apex\Functional\ApexThemeBrowserTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The theme-settings form pipeline: the alter guard and the three handlers.
 *
 * Apex_theme_settings is the coordinator every other APEX sub-module hooks
 * into. It owns one alter and three submit handlers, and all four are things
 * no Unit or Kernel test can reach, because each of them only exists once a
 * real HTTP POST is involved:
 *
 *   1. ApexThemeSettingsFormAlterHooks::formAlter() builds the whole
 *      apex_settings structure, but only for an APEX-based theme. The guard
 *      is the interesting half — Drupal calls the alter for *every* theme's
 *      settings form, so a regression there does not break APEX, it leaks
 *      APEX into stark.
 *   2. apex_theme_settings_normalize_values_submit() is array_unshift()ed
 *      onto '#submit' so it runs before core saves. HTTP posts strings and
 *      checkbox integers; the config that ships to a site should hold real
 *      booleans and real numbers. Only a browser supplies the wrong types in
 *      the first place, so only a browser can prove they were fixed.
 *   3. apex_theme_settings_remove_disabled_module_settings_submit() runs
 *      after the save and deletes keys no enabled provider owns.
 *   4. apex_theme_settings_reset_disabled_features_submit() runs last, on
 *      purpose: orphans from uninstalled modules are already gone before the
 *      per-prefix reset iterates the config data.
 *
 * Ordering is the part worth pinning. Each handler is individually harmless
 * and jointly they are a pipeline; a Unit test can assert what one of them
 * does to a FormState, and never that the three ran in the order that makes
 * the result correct.
 *
 * The fixture rule's first clause applies squarely: this module stores
 * nothing of its own, it edits `{theme}.settings`, whose merged schema exists
 * for apex_theme.settings alone. Under stark there is no form to alter and
 * nowhere to put a value, so the theme fixture is not optional here.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_theme_settings')]
#[RunTestsInSeparateProcesses]
final class ThemeSettingsFormPipelineTest extends ApexThemeBrowserTestBase {

  /**
   * {@inheritdoc}
   *
   * 'file' is core's, not ours, and it is here for a reason worth writing
   * down: core builds the logo and favicon fieldsets only when file.module is
   * installed (ThemeSettingsForm, "only available when file.module is
   * enabled"), so without it there is nothing for the builder to re-title and
   * the third claim of the first test could not be made at all.
   *
   * It also surfaced a latent defect this suite does not fix — see the note
   * on testApexStructureIsBuiltForApexThemesOnly().
   *
   * @var list<string>
   */
  protected static $modules = [
    'apex_theme_settings',
    'file',
    'apex_theme_settings_probe_test',
  ];

  /**
   * The theme settings form path for the installed APEX theme.
   */
  private const APEX_SETTINGS_PATH = 'admin/appearance/settings/apex_theme';

  /**
   * The theme settings form path for a core theme, which must stay untouched.
   */
  private const CORE_SETTINGS_PATH = 'admin/appearance/settings/stark';

  /**
   * The marker the form alter stamps on every section the settings rail lists.
   *
   * It replaced the old "Settings - APEX Theme" / "Settings - Drupal Core"
   * accordion subtitles when the page moved to the rail layout.
   */
  private const SECTION_MARKER = '[data-apex-section]';

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->drupalLogin($this->drupalCreateUser(['administer themes']));
  }

  /**
   * The APEX structure is built for an APEX theme and for no other.
   *
   * Both directions in one method because they are one claim, and a site
   * install per assertion is the dominant cost in this suite.
   *
   * The negative half is the one that can regress silently. Core dispatches
   * hook_form_system_theme_settings_alter() for every theme, so if
   * ThemeDetectionServiceInterface::isApexBasedTheme() ever answered
   * generously, stark's settings form would grow twenty APEX accordions and
   * nothing would error — the form would simply be wrong on a theme APEX does
   * not own. Asserting core's own fields are still present on both forms is
   * the other half of that: the alter must add, never replace.
   *
   * FINDING, filed not fixed (runtime change, live-gated).
   * ThemeSettingsBuilder::buildForm() sets '#weight' and '#title' on
   * $form['logo'] and $form['favicon'] unconditionally, but core creates those
   * two fieldsets only when file.module is installed. On a site without it,
   * APEX therefore *creates* two elements that have a title and a weight and
   * no '#type' — phantom entries that render nothing today and would render
   * something the day core's assumptions shift. The fix is an isset() guard
   * per element; it is not made here because this class is test-only and that
   * edit would owe a live run.
   */
  public function testApexStructureIsBuiltForApexThemesOnly(): void {
    $assert = $this->assertSession();

    $this->drupalGet(self::APEX_SETTINGS_PATH);
    $assert->statusCodeEquals(200);

    // The coordinator's own sections, which no sub-module supplies.
    $assert->pageTextContains('Global Site');
    $assert->pageTextContains('Apex Page');
    $assert->pageTextContains('Back to Top');
    $assert->elementExists('css', 'details[data-apex-section="global"]');

    // The three core accordions the builder re-titles and re-weights rather
    // than replaces: they keep their fields and join the settings rail.
    $assert->elementExists('css', 'details[data-apex-section="logo"]');
    $assert->fieldExists('default_logo');
    $assert->fieldExists('default_favicon');

    // The rail and the one open section come from the server, so the first
    // frame needs no script; the address names the section to open.
    $assert->elementExists('css', 'nav.apex-nav a.apex-nav__link[data-apex-target="global"]');
    $assert->elementsCount('css', '[data-apex-current]', 1);

    // FieldLayout ran: the favicon fields sit in the group of their switch,
    // and no wrapper of ours can be mistaken for a field by core's states.js.
    $assert->elementExists('css', 'details[data-apex-section="favicon"] .apex-admin-dep input[name="favicon_path"]');
    $assert->elementNotExists('css', '.apex-admin-dep.js-form-wrapper, .apex-admin-cap.js-form-wrapper');

    $this->drupalGet(self::APEX_SETTINGS_PATH, ['query' => ['section' => 'logo']]);
    $assert->elementsCount('css', '[data-apex-current]', 1);
    $assert->elementExists('css', 'details[data-apex-section="logo"][data-apex-current]');
    $assert->elementExists('css', 'a.apex-nav__link[data-apex-target="logo"][aria-current="true"]');

    // A core theme's settings form is left exactly as core built it.
    $this->drupalGet(self::CORE_SETTINGS_PATH);
    $assert->statusCodeEquals(200);
    $assert->elementNotExists('css', self::SECTION_MARKER);
    $assert->elementNotExists('css', '.apex-nav');
    $assert->pageTextNotContains('Apex Page');
    $assert->fieldExists('default_logo');
  }

  /**
   * A failed save opens the section to correct, and the next save stays there.
   */
  public function testFailedSaveOpensTheSectionToCorrect(): void {
    $assert = $this->assertSession();
    $this->drupalGet(self::APEX_SETTINGS_PATH, ['query' => ['section' => 'global']]);
    $this->submitForm(['default_logo' => FALSE, 'logo_path' => 'no/such/file.png'], 'Save configuration');
    $assert->pageTextContains('The custom logo path is invalid.');
    $assert->elementsCount('css', '[data-apex-current]', 1);
    $assert->elementExists('css', 'details[data-apex-section="logo"][data-apex-current]');

    $this->submitForm(['default_logo' => TRUE, 'logo_path' => ''], 'Save configuration');
    $assert->pageTextContains('The configuration options have been saved.');
    $assert->elementExists('css', 'details[data-apex-section="logo"][data-apex-current]');
  }

  /**
   * Core finds the hook that sends the admin tabs with the page.
   */
  public function testTabsHookIsRegistered(): void {
    $this->assertTrue($this->container->get('module_handler')->hasImplementations('block_build_local_tasks_block_alter', 'apex_theme_settings'));
  }

  /**
   * The `hidden` region gets no settings accordion, though it reaches the form.
   *
   * WHY THIS EXISTS. The Stage 2 walk of 2026-08-22 replaced the filter at
   * `ThemeSettingsHelper.php:181` with a bare `TRUE` and **both tiers stayed
   * green** — 11 Unit tests and this class's 4 Functional tests, 137
   * assertions. Nothing in the module reached the one line that decides which
   * regions a site builder is offered.
   *
   * THE PART THAT HAD TO BE CHECKED IN CORE BEFORE THIS TEST WAS WORTH
   * WRITING. `getThemeRegions()` asks core which of a theme's regions are
   * visible, and the obvious reading is that core has already dropped anything
   * hidden — which would make the APEX filter dead code and this test a pin on
   * nothing. It has not. `Theme::listVisibleRegions()`
   * (`core/lib/Drupal/Core/Extension/Theme.php:60-66`) reads
   *
   * @code
   * array_diff_key($this->listAllRegions(), array_flip($this->info['regions_hidden']))
   * @endcode
   *
   * so the exclusion is driven ENTIRELY by the `regions_hidden:` key, and
   * **`apex_theme.info.yml` declares no such key** — it declares
   * `hidden: 'Hidden'` at line 92 as an ordinary region. The only thing that
   * populates `regions_hidden` here is core's own
   * `SystemHooks::systemInfoAlter()`
   * (`core/modules/system/src/Hook/SystemHooks.php:307-308`), which adds
   * `page_top` and `page_bottom` and nothing else. So `hidden` comes back
   * along with the rest and the APEX filter is the only thing removing it.
   * Two identifiers sharing the word "hidden" are not the same mechanism
   * (rule 33), and reading core is what settled which one acts.
   *
   * UPDATED 2026-08-30 and the ASSERTIONS DID NOT MOVE. This paragraph used to
   * quote `system.module:321`'s `!isset($info['regions_hidden'])` branch.
   * `system_region_list()` is deprecated in Drupal 11.4 and removed in 13.0;
   * `getThemeRegions()` now calls `listVisibleRegions()` directly, which is
   * what the deprecated function delegated to anyway
   * (`core/modules/system/system.module:348`). The branch quoted before no
   * longer exists in core at that line, which is the ordinary fate of a
   * `file:line` in a doc — but the conclusion it supported is unchanged, and
   * re-deriving it from the code that decides today is the only way to know
   * that rather than to assume it.
   *
   * THE FIRST ASSERTION IS THE CONTROL AND IT IS NOT DECORATION. Without it
   * this test passes just as happily on a theme that never declared a `hidden`
   * region at all — proving the absence of something that was never present,
   * which is the empty-grep shape in test form. It asserts the region really
   * does arrive at the filter, so the second assertion is about the filter and
   * not about the fixture.
   *
   * REPORTED, NOT FIXED — theme-side, and the boundary is one-directional.
   * The Drupal-core-first shape here is for `apex_theme.info.yml` to declare
   * `regions_hidden: [hidden]`, which would let core do this and make the APEX
   * constant redundant. That file belongs to the theme lane, so it is written
   * up rather than edited. **Until it is, this filter is load-bearing and must
   * not be deleted as duplication.**
   */
  public function testHiddenRegionsAreFilteredOutOfTheSettingsForm(): void {
    /** @var \Drupal\apex_theme_settings\Service\Settings\ThemeSettingsHelperInterface $helper */
    $helper = \Drupal::service('apex_theme_settings.helper');

    // CONTROL: the region exists and core hands it to the filter unfiltered.
    $this->assertArrayHasKey(
      'hidden',
      $helper->getThemeRegions('apex_theme'),
      'apex_theme declares a `hidden` region and core returns it, because the '
      . 'theme sets no `regions_hidden:` key. If this fails, the fixture '
      . 'changed and the assertion below would be proving nothing.',
    );

    // The filter removes it from everything the form is built from.
    $organized = $helper->getOrganizedRegions('apex_theme');
    $this->assertNotContains(
      'hidden',
      $this->regionIdsIn($organized),
      'A region on HIDDEN_REGIONS reached the settings form, which offers a '
      . 'site builder settings for a region that is not theirs to configure.',
    );

    // And it is absent from the page a builder actually looks at, with a
    // region that IS offered as the second control.
    $this->drupalGet(self::APEX_SETTINGS_PATH);
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->pageTextContains('Header');
    $this->assertSession()->responseNotContains('apex-region-hidden');
  }

  /**
   * Every region id anywhere in the organized-regions structure.
   *
   * The shape nests containers around regions, so a flat scan is what the
   * claim needs: "nowhere in this structure", not "not at the top level".
   *
   * @param array<string, mixed> $organized
   *   The return of getOrganizedRegions().
   *
   * @return list<string>
   *   Every region id found, at any depth.
   */
  private function regionIdsIn(array $organized): array {
    $found = [];
    $walk = static function (array $level) use (&$walk, &$found): void {
      foreach ($level as $key => $value) {
        if (is_string($key)) {
          $found[] = $key;
        }
        if (is_array($value)) {
          $walk($value);
        }
      }
    };
    $walk($organized);

    return $found;
  }

  /**
   * Posted values are stored as booleans and numbers, not as HTTP strings.
   *
   * The premise cannot be constructed in a Unit test: a checkbox arrives as
   * the integer 1 or 0 and a number field arrives as the string '400',
   * because that is what an HTTP request carries. Core's theme-settings
   * submit writes form values into config verbatim, so without the normalize
   * handler the shipped config of every APEX site would hold `back_to_top__
   * scroll_threshold_value: '400'` and `a11y__skip_main_on: 1` — legal, and
   * wrong for a config export and for any strict-schema consumer.
   *
   * Two named fields carry the claim and a sweep of the whole saved config
   * guards the general rule, since the naming convention (§8) is what the
   * handler keys off: every `_on` is a checkbox, every `_value` is numeric.
   * The sweep counts what it checked — a convention-driven assertion that
   * silently matched nothing would be worse than no assertion at all.
   */
  public function testPostedValuesAreNormalizedToTheirRealTypes(): void {
    $this->drupalGet(self::APEX_SETTINGS_PATH);
    $this->assertSession()->statusCodeEquals(200);

    // The checkbox is posted unchecked: its schema default is TRUE, and the
    // default dropper removes a value equal to its default, so posting TRUE
    // would store nothing and prove nothing about the type.
    $this->submitForm([
      'a11y__skip_main_on' => FALSE,
      'back_to_top__scroll_threshold_value' => '600',
    ], 'Save configuration');
    $this->assertSession()->statusCodeEquals(200);

    $this->assertFalse(
      $this->storedSetting('a11y__skip_main_on'),
      'An unchecked checkbox did not store as boolean FALSE.',
    );
    $this->assertSame(
      600,
      $this->storedSetting('back_to_top__scroll_threshold_value'),
      'A posted number did not store as an integer.',
    );

    $checkedToggles = 0;
    $checkedNumbers = 0;

    foreach ($this->storedSettings() as $key => $value) {
      // The Recursive Domain Guard (CLAUDE.md 23) — raw config data is
      // traversed here exactly as the handler traverses it.
      if (!is_string($key)) {
        continue;
      }
      if (!str_contains($key, '__')) {
        continue;
      }

      if (str_ends_with($key, '_on') && $value !== NULL) {
        $this->assertIsBool(
          $value,
          sprintf('%s is a toggle but did not store as a boolean.', $key),
        );
        $checkedToggles++;
      }

      if (str_ends_with($key, '_value') && is_scalar($value)) {
        $this->assertIsNotString(
          $value,
          sprintf('%s is numeric but stored as a string.', $key),
        );
        $checkedNumbers++;
      }
    }

    $this->assertGreaterThan(0, $checkedToggles, 'No toggles were checked.');
    $this->assertGreaterThan(0, $checkedNumbers, 'No numbers were checked.');
  }

  /**
   * Saving the form drops keys no enabled provider owns, and keeps the rest.
   *
   * Ownership is decided by the feature registry plus the APEX naming
   * convention: apex_{foo} owns `{foo}__*`. Three cases have to hold at once
   * and only the first is obvious.
   *
   * A key whose module is not installed is an orphan and goes. A key that is
   * in no schema but whose prefix belongs to an installed module stays —
   * this is the case that keeps apex_color alive, since every one of its
   * settings keys is generated per region and none can be enumerated in
   * advance. And a core theme setting has no `__` at all, so it must be
   * invisible to the whole mechanism; deleting `logo` while cleaning up after
   * a disabled sub-module would be a spectacular way to fail.
   */
  public function testOrphanedKeysGoAndOwnedAndCoreKeysStay(): void {
    // apex_preloader is not among apex_theme's dependencies, so nothing
    // installed owns the `preloader__` prefix.
    $this->assertFalse(
      \Drupal::moduleHandler()->moduleExists('apex_preloader'),
      'apex_preloader is installed, so it is not an orphan to test with.',
    );

    $this->config('apex_theme.settings')
      ->set('preloader__delay_value', 999)
      ->set('a11y__unschemad_probe', 'kept')
      ->save();

    $this->drupalGet(self::APEX_SETTINGS_PATH);
    $this->submitForm([], 'Save configuration');
    $this->assertSession()->statusCodeEquals(200);

    $this->assertNull(
      $this->storedSetting('preloader__delay_value'),
      'A key owned by an uninstalled module survived the save.',
    );
    $this->assertSame(
      'kept',
      $this->storedSetting('a11y__unschemad_probe'),
      'A dynamically generated key of an installed module was deleted.',
    );
    $this->assertNotNull(
      $this->storedSetting('logo'),
      'A core theme setting was caught by the APEX cleanup.',
    );
  }

  /**
   * A master toggle switched off resets the keys it gates, and only then.
   *
   * This is the third handler, and the state of the tree is the reason it
   * needs saying out loud: `color_editor__on` is the ONLY `{prefix}__on`
   * master toggle any shipped module declares, and apex_color_editor owns no
   * other key under that prefix. So ThemeSettingsResetService today finds one
   * participant with nothing to reset, and the mechanism — which the module's
   * class docblock describes as tier 1/3 of the settings lifecycle — has
   * never actually fired on a real site. Rule 27a resets are being done
   * per-module instead, in each module's own EventSubscriber
   * (ApexShareDefaults::gatedSettings() is the worked example).
   *
   * The probe key below is therefore not a convenience, it is the only way to
   * observe the behavior at all; it is written directly into config because
   * no form field could produce it. That the test has to invent its own
   * participant is the finding, recorded on the board — deciding whether the
   * central service gets adopted or retired is the maintainer's call, not
   * this test's.
   *
   * Both directions, because "cleared" only means something once "kept" has
   * been shown: the probe surviving a save with the toggle ON also proves the
   * orphan cleanup that runs immediately before did not simply eat it.
   */
  public function testMasterToggleOffResetsThePrefixItGates(): void {
    $this->config('apex_theme.settings')
      ->set('color_editor__probe_value', 42)
      ->save();

    $this->drupalGet(self::APEX_SETTINGS_PATH);
    $this->submitForm(['color_editor__on' => TRUE], 'Save configuration');
    $this->assertSession()->statusCodeEquals(200);

    $this->assertTrue(
      $this->storedSetting('color_editor__on'),
      'The master toggle did not store as on.',
    );
    $this->assertSame(
      42,
      $this->storedSetting('color_editor__probe_value'),
      'A gated key was reset while its master toggle was still on.',
    );

    $this->submitForm(['color_editor__on' => FALSE], 'Save configuration');
    $this->assertSession()->statusCodeEquals(200);

    // The toggle itself is deliberately preserved — it carries the disabled
    // state, and resetting it would show the feature as enabled again on the
    // next page load.
    $this->assertFalse(
      $this->storedSetting('color_editor__on'),
      'The master toggle did not store as off.',
    );
    // No schema default exists for the probe, so the service clears it rather
    // than leaving a stale value behind.
    $this->assertNull(
      $this->storedSetting('color_editor__probe_value'),
      'A gated key outlived the master toggle that gates it.',
    );
  }

  /**
   * Reads a stored theme setting back from the saved config object.
   *
   * @param string $key
   *   The theme-settings key.
   *
   * @return mixed
   *   The stored value, or NULL when the key is unset.
   */
  private function storedSetting(string $key): mixed {
    // Re-read rather than reuse: the form save happened in the request the
    // browser made, not in this process.
    return $this->config('apex_theme.settings')->get($key);
  }

  /**
   * Reads the whole saved theme settings config, exactly as stored.
   *
   * @return array<string, mixed>
   *   The raw config data.
   */
  private function storedSettings(): array {
    return $this->config('apex_theme.settings')->getRawData();
  }

}
