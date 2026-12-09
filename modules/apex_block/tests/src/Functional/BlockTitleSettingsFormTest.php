<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_block\Functional;

use Behat\Mink\Element\NodeElement;
use Drupal\apex_block\Feature\ApexBlockFeatureProvider;
use Drupal\apex_block\Service\BlockTitleVisibility\BlockTitleVisibilityMigratorInterface;
use Drupal\Tests\apex\Functional\ApexThemeBrowserTestBase;
use Drupal\Tests\apex\Traits\UntouchedSaveTrait;
use Drupal\Tests\apex_block\Traits\ApexBlockFixtureTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The form half: one gate on the theme form, two dropdowns on every block.
 *
 * `apex_block` has two admin surfaces and they behave nothing alike. One is an
 * event subscriber adding a checkbox and a fieldset to a single theme-settings
 * tab, in the shape every other APEX sub-module uses. The other is a
 * `hook_form_block_form_alter()` that **deletes a core form element** —
 * `label_display`, the checkbox core has offered on every block since Drupal 8
 * — and puts two selects of its own in its place, saving them through a
 * procedural entity builder. Removing a core element is the most invasive thing
 * any module in this lane does, and everything surprising below follows from
 * it.
 *
 * ALL THREE FINDINGS ARE FIXED — Stage 1 walk, 2026-08-13. The tests below
 * now assert the fixed behavior; each keeps its finding letter so the history
 * stays findable.
 *
 * FINDING (a), FIXED: **saving a block through the altered form nulled core's
 * `label_display`.** The alter unsets the element; core's
 * `BlockPluginTrait::submitConfigurationForm()` then still ran
 * `$this->configuration['label_display'] = $form_state->getValue('label_display')`
 * unconditionally, and a value for an element that no longer exists is NULL.
 * NULL is blank and outside core's own `'0'`/`'visible'` Choice constraint. It
 * rendered correctly under `apex_theme`, whose `block-title.html.twig` reads
 * `configuration.label`, but core's `BlockHooks::preprocessBlock()` sets
 * `$variables['label'] = ''` for an empty `label_display` — so under any
 * template that renders `{{ label }}`, **including this module's own fallback
 * path once the gate is switched off**, that block's title was gone. Measured
 * on `dd.local`: a block set to "Visible" rendered no title at all after the
 * feature was turned off. The note here used to say "the fix is one line in
 * the entity builder"; it is not, because core overwrites the entity builder's
 * write afterwards — see ApexBlockHooks::syncLabelDisplayValidate().
 *
 * FINDING (b), FIXED: **the alter ignored the block's own theme; the migrator
 * did not.** `isFeatureEnabled()` asks whether the *default* theme is
 * APEX-based, so with `apex_theme` as the front end the dropdowns also
 * appeared on blocks belonging to the admin theme, where no APEX template
 * runs. Both halves now derive the per-block question from
 * `BlockTitleVisibilityMigratorInterface::appliesToTheme()`.
 *
 * FINDING (c), FIXED: **"Default Settings for New Blocks" set nothing.** The
 * subscriber rendered `block__default_visibility` and `block__default_tag`,
 * the schema declared them with `Choice` constraints, `apex_theme` seeded them
 * and a Unit drift test guarded the tag list — and **no runtime code read
 * either key**. A new block now takes them; an existing block still derives
 * from its own `label_display`, which is a real per-block fact a site-wide
 * default must not overrule.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_block')]
#[RunTestsInSeparateProcesses]
final class BlockTitleSettingsFormTest extends ApexThemeBrowserTestBase {

  use ApexBlockFixtureTrait;
  use UntouchedSaveTrait;

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex_block', 'block'];

  /**
   * The three theme settings the subscriber renders.
   *
   * @var list<string>
   */
  private const THEME_SETTINGS = [
    'block__title_visibility_on',
    'block__default_visibility',
    'block__default_tag',
  ];

  /**
   * The two block settings the form alter renders.
   *
   * @var list<string>
   */
  private const BLOCK_FIELDS = [
    'settings[block__title_visibility]',
    'settings[block__title_tag]',
  ];

  /**
   * The gate and its two defaults render on the theme settings form.
   *
   * The opening assertion. `addField()` returns FALSE *silently* when the tab
   * it targets is missing, so a renamed `ApexFormLocation` case would leave a
   * settings page that renders perfectly and has lost the feature, with nothing
   * logged anywhere.
   */
  public function testTheGateAndItsDefaultsRenderOnTheThemeSettingsForm(): void {
    $this->loginAsThemeAdmin();

    $assert = $this->assertSession();
    $assert->statusCodeEquals(200);
    foreach (self::THEME_SETTINGS as $key) {
      $assert->fieldExists($key);
    }
  }

  /**
   * The gate is tagged with the module that built it.
   *
   * `data-module` is what the settings page's own admin JavaScript filters on,
   * so a field that loses the attribute disappears from the module filter while
   * still rendering. The subscriber tags the checkbox and the fieldset, not the
   * two selects inside the fieldset — the filter works on the fieldset, so the
   * assertion is on what is actually tagged rather than on all three.
   */
  public function testTheGateIsTaggedWithItsModule(): void {
    $this->loginAsThemeAdmin();

    $field = $this->getSession()->getPage()->find(
      'css',
      '[name="block__title_visibility_on"]',
    );
    $this->assertNotNull($field, 'The feature gate did not render.');
    $this->assertSame('apex_block', $field->getAttribute('data-module'));
  }

  /**
   * The form shows the schema defaults even though the theme seeds nothing.
   *
   * ⚠ INVERTED 2026-09-07, and the inversion is the whole point. This used to
   * assert that `apex_theme.settings.yml` SEEDS all three keys, and that the
   * subscriber's `?? 0` / `?? 'visible'` / `?? 'h2'` fallbacks therefore
   * "never run on a stock install". Commit bb6220e1 -- *"apex_theme shipped 46
   * settings for modules it does not depend on, and one of them broke the
   * install"* -- deliberately removed them, because `apex_theme` does not
   * declare `apex_block` as a dependency. The seeds are gone on purpose.
   *
   * So the fallbacks are now the LIVE path on a stock install, not dead code,
   * and this test is what proves they produce the schema's own defaults. That
   * is a stronger contract than the one it replaced: it exercises the code
   * that actually runs.
   */
  public function testTheFormShowsTheSchemaDefaultsWithoutAnySeed(): void {
    $schema = $this->blockThemeSettingsSchema();
    $settings = $this->config('apex_theme.settings');

    $this->loginAsThemeAdmin();

    foreach (self::THEME_SETTINGS as $key) {
      $this->assertArrayHasKey($key, $schema);
      // THE PREMISE, asserted rather than assumed: nothing is seeded. If a
      // seed ever comes back, the fallback assertions below would pass for a
      // reason that has nothing to do with the fallbacks.
      $this->assertNull(
        $settings->get($key),
        sprintf('%s is seeded again in apex_theme.settings. The theme does '
          . 'not depend on apex_block (bb6220e1), so it must not ship its '
          . 'keys -- and this test would stop testing the fallback path.', $key),
      );
    }

    $this->assertFalse($this->renderedField('block__title_visibility_on')->isChecked());
    $this->assertSame('visible', $this->renderedValue('block__default_visibility'));
    $this->assertSame(
      BlockTitleVisibilityMigratorInterface::DEFAULT_TAG,
      $this->renderedValue('block__default_tag'),
    );
  }

  /**
   * Saving the theme form reaches theme config and comes back.
   *
   * The accordions are not `#tree`d, so the values post flat and core's theme
   * settings submit is what writes them; the read back goes through
   * `ThemeSettingsProvider::getSetting()`, a different code path from the one
   * that wrote it.
   */
  public function testSavingTheGateReachesThemeConfigAndComesBack(): void {
    $this->loginAsThemeAdmin();

    $this->submitForm([
      'block__title_visibility_on' => TRUE,
      'block__default_visibility' => 'none',
      'block__default_tag' => 'h4',
    ], 'Save configuration');
    $this->assertSession()->statusMessageContains(
      'The configuration options have been saved',
    );

    $settings = $this->config('apex_theme.settings');
    $this->assertTrue((bool) $settings->get('block__title_visibility_on'));
    $this->assertSame('none', $settings->get('block__default_visibility'));
    $this->assertSame('h4', $settings->get('block__default_tag'));

    $this->drupalGet(self::SETTINGS_FORM);
    $this->assertTrue($this->renderedField('block__title_visibility_on')->isChecked());
    $this->assertSame('h4', $this->renderedValue('block__default_tag'));
  }

  /**
   * An untouched save stores none of this module's settings.
   *
   * Without the default dropper one save copied all three defaults into
   * apex_theme.settings. With the keys cleared first the check also pins
   * form default == schema default; the schema == constant half is
   * BlockTitleTagDefaultsDriftTest.
   */
  public function testAnUntouchedSaveStoresNoneOfTheModulesKeys(): void {
    $this->clearKeysWithPrefix('block__');
    $this->loginAsThemeAdmin();

    $this->assertUntouchedSaveStoresNothing('block__', [
      'block__title_visibility_on',
      'block__default_visibility',
      'block__default_tag',
    ]);
  }

  /**
   * Switching the gate off stores none of the values it gated.
   *
   * Rule 27a resets the hidden-but-posted defaults; the dropper then keeps
   * the reset values, and a gate left at its default, out of config.
   */
  public function testSwitchingTheGateOffStoresNothing(): void {
    $this->setBlockThemeSettings([
      ['block__title_visibility_on', TRUE],
      ['block__default_visibility', 'none'],
      ['block__default_tag', 'h4'],
    ]);
    $this->loginAsThemeAdmin();

    // The gated selects still post their stored values; the reset must win.
    $this->submitForm([
      'block__title_visibility_on' => FALSE,
      'block__default_visibility' => 'none',
      'block__default_tag' => 'h4',
    ], 'Save configuration');
    $this->assertSession()->statusMessageContains(
      'The configuration options have been saved',
    );

    $this->assertSame([], $this->storedKeysWithPrefix('block__'));
  }

  /**
   * With the gate off, core's block form is exactly core's block form.
   *
   * The counterpart that makes every other assertion here mean something: the
   * alter returns before it touches anything, so `label_display` survives and
   * neither dropdown exists. A module that altered unconditionally would pass
   * every test below.
   */
  public function testCoresBlockFormIsUntouchedWhileTheGateIsOff(): void {
    $block = $this->placeApexBlock();
    $this->drupalLogin($this->drupalCreateUser(self::BLOCK_ADMIN_PERMISSIONS));
    $this->drupalGet('admin/structure/block/manage/' . $block->id());

    $assert = $this->assertSession();
    $assert->fieldExists('settings[label_display]');
    foreach (self::BLOCK_FIELDS as $name) {
      $assert->fieldNotExists($name);
    }
  }

  /**
   * With the gate on, core's checkbox is replaced by two selects.
   *
   * The trade this module exists to make. `label_display` is *unset*, not
   * hidden and not disabled — which is what finding (a) is downstream of.
   */
  public function testTheGateSwapsCoresCheckboxForTwoSelects(): void {
    $block = $this->placeApexBlock();
    $this->enableTitleVisibility();

    $this->drupalLogin($this->drupalCreateUser(self::BLOCK_ADMIN_PERMISSIONS));
    $this->drupalGet('admin/structure/block/manage/' . $block->id());

    $assert = $this->assertSession();
    $assert->fieldNotExists('settings[label_display]');
    foreach (self::BLOCK_FIELDS as $name) {
      $assert->fieldExists($name);
    }
  }

  /**
   * The tag select offers exactly the canonical allowlist.
   *
   * `ALLOWED_TAGS` on the migrator interface is the declared single source of
   * truth for this list, and three consumers restate it: the schema's `Choice`
   * constraint (guarded by the Unit drift test), the preprocess hook's
   * validation, and these `#options`. Only this test looks at the rendered
   * markup, so an option added to the form and nowhere else fails here first.
   */
  public function testTheTagSelectOffersExactlyTheCanonicalAllowlist(): void {
    $block = $this->placeApexBlock();
    $this->enableTitleVisibility();

    $this->drupalLogin($this->drupalCreateUser(self::BLOCK_ADMIN_PERMISSIONS));
    $this->drupalGet('admin/structure/block/manage/' . $block->id());

    $offered = [];
    foreach ($this->renderedField('settings[block__title_tag]')->findAll('css', 'option') as $option) {
      $offered[] = (string) $option->getValue();
    }
    sort($offered);

    $allowed = BlockTitleVisibilityMigratorInterface::ALLOWED_TAGS;
    sort($allowed);

    $this->assertSame($allowed, $offered);
  }

  /**
   * The visibility select offers exactly the canonical three modes.
   *
   * **The tag list has had this pin since Stage 1; the visibility list has
   * not** — measured 2026-08-21, and the asymmetry was the whole finding. The
   * `VISIBILITY_*` constants are restated as `#options` in *two* places
   * (`ThemeSettingsSubscriber.php:130-132` for the site-wide default and
   * `ApexBlockHooks.php:138-140` for the per-block form), and nothing compared
   * either against the constants that own them.
   *
   * This is the site-wide half. A mode added to `#options` alone would be
   * offered and stored, then rejected by `BlockTitleVisibilityMigrator`'s
   * `match` on the way to the template — the module's own signature defect
   * class, a control a builder sets and watches do nothing.
   *
   * The roster is derived from the constants rather than restated, so this
   * method cannot itself become another copy.
   */
  public function testTheVisibilitySelectOffersExactlyTheCanonicalModes(): void {
    $this->enableTitleVisibility();
    $this->loginAsThemeAdmin();
    $this->drupalGet('admin/appearance/settings/apex_theme');

    $expected = [
      BlockTitleVisibilityMigratorInterface::VISIBILITY_VISIBLE,
      BlockTitleVisibilityMigratorInterface::VISIBILITY_HIDDEN,
      BlockTitleVisibilityMigratorInterface::VISIBILITY_NONE,
    ];
    sort($expected);

    $offered = [];
    $select = $this->assertSession()->selectExists('block__default_visibility');
    foreach ($select->findAll('css', 'option') as $option) {
      $offered[] = (string) $option->getValue();
    }
    sort($offered);

    $this->assertSame(
      $expected,
      $offered,
      'The rendered visibility select disagrees with the VISIBILITY_* '
      . 'constants that own the vocabulary.',
    );
  }

  /**
   * The site-wide TAG select offers exactly the canonical allowlist.
   *
   * **The other diagonal.** `testTheTagSelectOffersExactlyTheCanonicalAllowlist()`
   * pins the tag list on the **per-block** form, and mutation-probing proved
   * it: removing `'h4'` from `ApexBlockHooks.php` turns it red, while removing
   * `'h4'` from `ThemeSettingsSubscriber.php` leaves it **green**. Two forms
   * build two independent `#options` arrays from the same constant, and only
   * one of the four cells was covered.
   */
  public function testTheDefaultTagSelectOffersExactlyTheCanonicalAllowlist(): void {
    $this->enableTitleVisibility();
    $this->loginAsThemeAdmin();
    $this->drupalGet('admin/appearance/settings/apex_theme');

    $expected = BlockTitleVisibilityMigratorInterface::ALLOWED_TAGS;
    sort($expected);

    $offered = [];
    $select = $this->assertSession()->selectExists('block__default_tag');
    foreach ($select->findAll('css', 'option') as $option) {
      $offered[] = (string) $option->getValue();
    }
    sort($offered);

    $this->assertSame(
      $expected,
      $offered,
      'The site-wide default-tag select disagrees with ALLOWED_TAGS. The '
      . 'per-block select is pinned by a different test and cannot see this.',
    );
  }

  /**
   * The per-block VISIBILITY select offers exactly the canonical modes.
   *
   * The fourth cell. `ApexBlockHooks.php:138-140` restates the `VISIBILITY_*`
   * vocabulary for the block form, independently of the subscriber's copy.
   */
  public function testThePerBlockVisibilitySelectOffersExactlyTheCanonicalModes(): void {
    $block = $this->placeApexBlock();
    $this->enableTitleVisibility();
    $this->drupalLogin($this->drupalCreateUser(self::BLOCK_ADMIN_PERMISSIONS));
    $this->drupalGet('admin/structure/block/manage/' . $block->id());

    $expected = [
      BlockTitleVisibilityMigratorInterface::VISIBILITY_VISIBLE,
      BlockTitleVisibilityMigratorInterface::VISIBILITY_HIDDEN,
      BlockTitleVisibilityMigratorInterface::VISIBILITY_NONE,
    ];
    sort($expected);

    $offered = [];
    foreach ($this->renderedField('settings[block__title_visibility]')->findAll('css', 'option') as $option) {
      $offered[] = (string) $option->getValue();
    }
    sort($offered);

    $this->assertSame(
      $expected,
      $offered,
      'The per-block visibility select disagrees with the VISIBILITY_* '
      . 'constants that own the vocabulary.',
    );
  }

  /**
   * A block with no stored mode gets one derived from its legacy setting.
   *
   * The alter's `match (TRUE)` on `label_display` is what a site builder sees
   * the first time they open a block after enabling the feature, and it is one
   * of the two places in this module that maps the legacy value. The other is
   * the migrator, and they do not agree — see the render half's finding.
   */
  public function testAnUnmigratedBlocksModeIsDerivedFromItsLegacySetting(): void {
    $visible = $this->placeApexBlock(['id' => 'apex_probe_visible']);
    $hidden = $this->placeApexBlock([
      'id' => 'apex_probe_hidden',
      'label_display' => '0',
    ]);
    $this->enableTitleVisibility();
    $this->drupalLogin($this->drupalCreateUser(self::BLOCK_ADMIN_PERMISSIONS));

    $this->drupalGet('admin/structure/block/manage/' . $visible->id());
    $this->assertSame(
      BlockTitleVisibilityMigratorInterface::VISIBILITY_VISIBLE,
      $this->renderedValue('settings[block__title_visibility]'),
    );

    $this->drupalGet('admin/structure/block/manage/' . $hidden->id());
    $this->assertSame(
      BlockTitleVisibilityMigratorInterface::VISIBILITY_HIDDEN,
      $this->renderedValue('settings[block__title_visibility]'),
    );
  }

  /**
   * A stored mode wins over the derived one, and both selects round-trip.
   *
   * The entity builder is the module's only procedural code and the only thing
   * that writes these two keys, so this is the assertion that the whole
   * dropdown-instead-of-checkbox trade actually persists anything.
   */
  public function testSavingTheBlockFormStoresBothSettingsAndTheyComeBack(): void {
    $block = $this->placeApexBlock();
    $this->enableTitleVisibility();

    $this->drupalLogin($this->drupalCreateUser(self::BLOCK_ADMIN_PERMISSIONS));
    $this->drupalGet('admin/structure/block/manage/' . $block->id());
    $this->submitForm([
      'settings[block__title_visibility]' => 'visually_hidden',
      'settings[block__title_tag]' => 'h5',
    ], 'Save block');

    $stored = $this->storedTitleSettings((string) $block->id());
    $this->assertSame('visually_hidden', $stored['block__title_visibility']);
    $this->assertSame('h5', $stored['block__title_tag']);

    $this->drupalGet('admin/structure/block/manage/' . $block->id());
    $this->assertSame(
      'visually_hidden',
      $this->renderedValue('settings[block__title_visibility]'),
    );
    $this->assertSame(
      'h5',
      $this->renderedValue('settings[block__title_tag]'),
    );
  }

  /**
   * C7: saving with visibility 'none' stores the default tag, not a stale one.
   *
   * The tag select is hidden for 'none' (`#states`), so its value is not
   * meaningful; the entity builder writes DEFAULT_TAG rather than whatever the
   * hidden input still carried.
   */
  public function testSavingWithVisibilityNoneStoresTheDefaultTag(): void {
    $block = $this->placeApexBlock();
    $this->enableTitleVisibility();
    $this->drupalLogin($this->drupalCreateUser(self::BLOCK_ADMIN_PERMISSIONS));

    $this->drupalGet('admin/structure/block/manage/' . $block->id());
    $this->submitForm([
      'settings[block__title_visibility]' => 'none',
      'settings[block__title_tag]' => 'h5',
    ], 'Save block');

    $stored = $this->storedTitleSettings((string) $block->id());
    $this->assertSame('none', $stored['block__title_visibility']);
    $this->assertSame(
      BlockTitleVisibilityMigratorInterface::DEFAULT_TAG,
      $stored['block__title_tag'],
    );
  }

  /**
   * FINDING (a), FIXED: the altered form keeps core's label_display truthful.
   *
   * Core writes `label_display` from the form state unconditionally
   * (`core/lib/Drupal/Core/Block/BlockPluginTrait.php:232`), so deleting the
   * element does not stop the write — it only removes the value, leaving NULL.
   * NULL is blank and outside core's `'0'`/`'visible'` Choice constraint
   * (`core/config/schema/core.data_types.schema.yml:458-466`), and core's own
   * preprocess blanks `label` for it, so the title vanished under any template
   * that renders `{{ label }}` — including this module's own fallback path
   * once the gate was switched off.
   *
   * ApexBlockHooks::syncLabelDisplayValidate() now sets the value core is
   * about to read. The entity builder cannot: it runs before the plugin's
   * submit handler, which overwrites it (`BlockForm.php:336`).
   *
   * Each mode is asserted, because the two hidden ones collapse onto `'0'` and
   * a mapping that lost that distinction would still pass a single-mode test.
   */
  public function testSavingABlockThroughTheAlteredFormKeepsLabelDisplayTruthful(): void {
    $block = $this->placeApexBlock();
    $this->assertSame(
      'visible',
      $this->storedBlockSettings((string) $block->id())['label_display'],
    );

    $this->enableTitleVisibility();
    $this->drupalLogin($this->drupalCreateUser(self::BLOCK_ADMIN_PERMISSIONS));

    $expected = BlockTitleVisibilityMigratorInterface::LABEL_DISPLAY_BY_VISIBILITY;

    foreach ($expected as $mode => $labelDisplay) {
      if (!is_string($mode)) {
        continue;
      }
      $this->drupalGet('admin/structure/block/manage/' . $block->id());
      $this->submitForm([
        'settings[block__title_visibility]' => $mode,
        'settings[block__title_tag]' => 'h2',
      ], 'Save block');

      $stored = $this->storedTitleSettings((string) $block->id());
      $this->assertSame($mode, $stored['block__title_visibility']);
      $this->assertSame(
        $labelDisplay,
        $this->storedBlockSettings((string) $block->id())['label_display'],
        "mode '{$mode}' did not write core's label_display",
      );
    }
  }

  /**
   * FINDING (b), FIXED: the alter asks the block's own theme, like the migrator.
   *
   * `isFeatureEnabled()` is a question about the *default* theme. The alter
   * used to ask nothing else, so a block belonging to a theme with no APEX in
   * its lineage got the dropdowns too — two controls on a form that no APEX
   * template would ever read, which is this module's signature defect class.
   * The migrator, looping over the same blocks, had always guarded each one
   * with the block's own theme.
   *
   * Both halves now derive that from
   * BlockTitleVisibilityMigratorInterface::appliesToTheme(), so the assertion
   * is that they agree: the foreign block keeps core's own checkbox and is
   * skipped by the migration.
   */
  public function testTheAlterAsksTheBlocksOwnTheme(): void {
    $foreign = $this->drupalPlaceBlock('system_powered_by_block', [
      'id' => 'stark_probe',
      'theme' => 'stark',
      'region' => 'content',
      'label' => 'Stark probe',
      'label_display' => 'visible',
    ]);
    $this->enableTitleVisibility();

    $this->drupalLogin($this->drupalCreateUser(self::BLOCK_ADMIN_PERMISSIONS));
    $this->drupalGet('admin/structure/block/manage/' . $foreign->id());

    $assert = $this->assertSession();
    $assert->fieldExists('settings[label_display]');
    $assert->fieldNotExists('settings[block__title_visibility]');
    $assert->fieldNotExists('settings[block__title_tag]');

    // The other half of the module refuses the very same block, as it always
    // did. The count is asserted as non-zero rather than exact because
    // apex_theme places its own blocks and the migration sweeps all of them;
    // what matters is that it ran and still skipped this one.
    $migrated = $this->container
      ->get('apex_block.title_visibility_migrator')
      ->migrateLegacySettings();
    $this->assertGreaterThan(0, $migrated);
    $this->assertSame(
      [],
      $this->storedTitleSettings((string) $foreign->id()),
      'The migrator now touches non-APEX blocks; the two halves disagree again.',
    );
  }

  /**
   * FINDING (c), FIXED: a NEW block takes the configured defaults.
   *
   * Both keys were declared, seeded, schema-constrained and drift-tested, and
   * nothing read either: a site builder could set "Default Title Tag: H5",
   * add a block, and get H2. Measured on `dd.local` 2026-08-13 at the block
   * *add* form, which is precisely where the fieldset's own label promises
   * they apply.
   *
   * The old version of this test measured an EXISTING block and therefore
   * passed for the wrong reason — it could never have observed the defaults
   * being read, because they must not apply there. That case is now the
   * second half of this test rather than its whole subject.
   */
  public function testANewBlockTakesTheConfiguredDefaults(): void {
    $this->setBlockThemeSettings([
      ['block__title_visibility_on', TRUE],
      ['block__default_visibility', 'none'],
      ['block__default_tag', 'h5'],
    ]);

    $this->drupalLogin($this->drupalCreateUser(self::BLOCK_ADMIN_PERMISSIONS));

    // A block being created: the site defaults are the answer.
    $this->drupalGet('admin/structure/block/add/system_powered_by_block/apex_theme');
    $this->assertSame(
      'none',
      $this->renderedValue('settings[block__title_visibility]'),
      'The configured default visibility is not read on a new block.',
    );
    $this->assertSame(
      'h5',
      $this->renderedValue('settings[block__title_tag]'),
      'The configured default tag is not read on a new block.',
    );
  }

  /**
   * An existing block keeps its own facts; the site defaults do not overrule.
   *
   * The other half of the precedence FINDING (c)'s fix introduced, and the
   * half that protects against over-fixing it: core's `label_display` is a
   * real per-block fact, so a site-wide default must not silently replace it
   * on a block that already exists. Same non-default settings as the test
   * above, opposite expectation.
   */
  public function testAnExistingBlockIgnoresTheConfiguredDefaults(): void {
    $block = $this->placeApexBlock();
    $this->setBlockThemeSettings([
      ['block__title_visibility_on', TRUE],
      ['block__default_visibility', 'none'],
      ['block__default_tag', 'h5'],
    ]);

    $this->drupalLogin($this->drupalCreateUser(self::BLOCK_ADMIN_PERMISSIONS));
    $this->drupalGet('admin/structure/block/manage/' . $block->id());

    $this->assertSame(
      BlockTitleVisibilityMigratorInterface::VISIBILITY_VISIBLE,
      $this->renderedValue('settings[block__title_visibility]'),
      'The site default overruled the block\'s own label_display.',
    );
    $this->assertSame(
      BlockTitleVisibilityMigratorInterface::DEFAULT_TAG,
      $this->renderedValue('settings[block__title_tag]'),
      'The site default overruled an existing block\'s tag.',
    );
  }

  /**
   * The feature provider names block settings, not the theme settings.
   *
   * Every other APEX sub-module's `getSettingsKeys()` returns the theme keys it
   * owns, and the settings coordinator and uninstall path read that list. This
   * one deliberately returns the two *block plugin* keys instead, because that
   * is where the module's values actually live — its class docblock says so.
   *
   * The consequence is worth stating rather than discovering: the three theme
   * keys the schema declares are named by no provider, so nothing derives them
   * from the registry. That is a documented choice, and this test is what makes
   * it a decision rather than an oversight.
   */
  public function testTheFeatureProviderNamesBlockSettingsNotThemeSettings(): void {
    $provider = new ApexBlockFeatureProvider();
    $this->assertSame('apex_block', $provider->getModuleName());

    // ⚠ INVERTED 2026-09-07. This asserted the provider names the BLOCK
    // settings (`block__title_tag`, `block__title_visibility`) and explicitly
    // NOT the theme ones. That was backwards, and 60eca59c fixed the provider
    // without catching up the test.
    //
    // SettingsOwnershipValidator reads this roster to decide which keys in
    // `<theme>.settings` are orphans, and cleanOrphanedKeys() DELETES what
    // nothing claims. So a provider advertising `block__title_visibility` --
    // which lives under `block.settings.*` and is read as
    // `$block->get('settings')[...]` -- was describing a different config
    // object, and leaving the three real theme keys unclaimed and deletable.
    $declared = $provider->getSettingsKeys();
    sort($declared);
    $this->assertSame(
      ['block__default_tag', 'block__default_visibility', 'block__title_visibility_on'],
      $declared,
      'The provider must claim the THEME settings it owns, or the ownership '
      . 'validator treats them as orphans and cleanOrphanedKeys() removes them.',
    );

    // And every theme-settings key in the schema is claimed -- the direction
    // that actually protects them from deletion.
    foreach (array_keys($this->blockThemeSettingsSchema()) as $key) {
      $this->assertContains(
        $key,
        $declared,
        sprintf('%s is in the schema but unclaimed by the provider, so the '
          . 'ownership validator would treat it as an orphan.', $key),
      );
    }

    // The module ships no CSS or JavaScript, and says so.
    $this->assertSame([], $provider->getLibraries());
  }

  /**
   * A rendered form field, asserted to exist.
   *
   * @param string $name
   *   The field's name attribute.
   *
   * @return \Behat\Mink\Element\NodeElement
   *   The field element.
   */
  private function renderedField(string $name): NodeElement {
    $field = $this->getSession()->getPage()->find(
      'css',
      '[name="' . $name . '"]',
    );
    $this->assertNotNull($field, sprintf('%s did not render.', $name));

    return $field;
  }

  /**
   * The value a rendered field currently holds.
   *
   * @param string $name
   *   The field's name attribute.
   *
   * @return string
   *   The rendered value.
   */
  private function renderedValue(string $name): string {
    return (string) $this->renderedField($name)->getValue();
  }

}
