<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_layout\Functional;

use Drupal\apex_layout\ApexLayoutDefaults;
use Drupal\apex_layout\Feature\ApexLayoutFeatureProvider;
use Drupal\apex_layout\Service\Layout\LayoutCssGeneratorInterface;
use Drupal\apex_layout\Service\Layout\LayoutOptionsProviderInterface;
use Drupal\Tests\apex\Functional\ApexThemeBrowserTestBase;
use Drupal\Tests\apex_layout\Traits\LayoutSchemaTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The form half: one subscriber writing into six tabs it does not own.
 *
 * `apex_layout` declares no route. Its admin surface is one event subscriber
 * that appends fields to six locations another module builds (the global
 * Layout & Dimensions tab, the four container Layout tabs and the Header
 * Layout tab). Each coupling fails silently: `ApexFormLocation::exists()`
 * returns FALSE and the method returns, so only a rendered page can show a
 * missing field.
 *
 * The module builds a different field set per region, and only a negative
 * assertion tells "correct" from "the same fields everywhere". Bottom is the
 * only container with four child regions; main is the only one with sidebars.
 *
 * The breakpoint bounds are held in two places:
 * `testTheBreakpointsDeclareBoundsInBothTheFormAndTheSchema()` for the browser
 * half and `SchemaDefaultsDriftTest` for the schema half.
 * `layout__regions_gap` and `layout__menu_breakpoint` were deleted because
 * `apex_width` and `apex_menu` own those facts;
 * `testTheDeletedOrphanSettingsStayDeleted()` keeps them deleted.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_layout')]
#[RunTestsInSeparateProcesses]
final class LayoutSettingsFormTest extends ApexThemeBrowserTestBase {

  use LayoutSchemaTrait;

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex_layout', 'node'];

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
   * The fields every container Layout tab gets, whatever the region.
   *
   * @var list<string>
   */
  private const PER_REGION_FIELDS = [
    'layout__%s_2col',
    'layout__%s_3col',
    'layout__%s_collapse_breakpoint',
    'layout__per_type_%s_on',
  ];

  /**
   * One child region per container, seeded to make that container's tab exist.
   *
   * @var array<string, string>
   */
  private const CONTAINER_SEED_REGIONS = [
    'top' => 'top_first',
    'bottom' => 'bottom_first',
    'footer' => 'footer_first',
  ];

  /**
   * A container with no blocks anywhere in it gets no layout fields.
   *
   * `ThemeSettingsHelper::getOrganizedRegions()` omits a container unless one
   * of its child regions has an enabled block, so `ApexFormLocation::exists()`
   * returns FALSE and the subscriber skips the region. Deliberate, but it means
   * the visible settings depend on where the blocks are. Asserted in the
   * unseeded state so the seeding elsewhere cannot hide it.
   */
  public function testAContainerWithNoBlocksGetsNoLayoutFieldsAtAll(): void {
    $this->loginAsThemeAdmin();

    $assert = $this->assertSession();
    // Main is the only container with blocks on a default install.
    $assert->fieldExists('layout__main_2col');

    foreach (array_keys(self::CONTAINER_SEED_REGIONS) as $region) {
      foreach (self::PER_REGION_FIELDS as $pattern) {
        $assert->fieldNotExists(sprintf($pattern, $region));
      }
    }
  }

  /**
   * Every layout field renders, in all six locations the subscriber writes to.
   *
   * Each `addField()` site returns silently when its tab is missing, so a
   * field that stopped rendering leaves no other trace.
   */
  public function testEveryLayoutFieldRendersAcrossTheSixTabs(): void {
    $this->placeBlocksInEveryContainer();
    $this->loginAsThemeAdmin();

    $assert = $this->assertSession();
    $assert->statusCodeEquals(200);

    // Global > Layout & Dimensions.
    $assert->fieldExists('layout__collapse_on');
    // Header > Layout.
    $assert->fieldExists('layout__header_collapse_breakpoint');
    // Main Container > Layout, the sidebar pair.
    $assert->fieldExists('layout__sidebar_collapse_on');
    $assert->fieldExists('layout__sidebar_scroll_toggle_on');

    foreach (LayoutOptionsProviderInterface::CONTAINER_REGIONS as $region) {
      foreach (self::PER_REGION_FIELDS as $pattern) {
        $assert->fieldExists(sprintf($pattern, $region));
      }
    }
  }

  /**
   * The 4-column select exists for bottom and for no other container.
   *
   * `bottom` is the only container with four child regions
   * (`LayoutCalculatorInterface::CONTAINER_CHILDREN`), so a 4-column select
   * elsewhere offers a layout the calculator can never produce.
   */
  public function testTheFourColumnSelectBelongsToBottomAlone(): void {
    $this->placeBlocksInEveryContainer();
    $this->loginAsThemeAdmin();

    $assert = $this->assertSession();
    $assert->fieldExists('layout__bottom_4col');

    foreach (['top', 'main', 'footer'] as $region) {
      $assert->fieldNotExists("layout__{$region}_4col");
    }
  }

  /**
   * The mobile order select belongs to the main container alone.
   *
   * Mobile order reorders sidebar slots, and only main has sidebars.
   */
  public function testTheMobileOrderSelectBelongsToMainAlone(): void {
    $this->loginAsThemeAdmin();

    $this->assertSession()->fieldExists('layout__mobile_order');
    $this->assertSame(
      1,
      count($this->getSession()->getPage()->findAll(
        'css',
        '[name="layout__mobile_order"]',
      )),
      'The mobile order select is rendered more than once.',
    );
  }

  /**
   * Every select renders the default its schema declares.
   *
   * Compares the schema against what a site builder is shown, which is
   * `apex_theme.settings`' seeded value; the Unit drift test only compares the
   * schema with the owning constants.
   */
  public function testEverySelectRendersTheDefaultItsSchemaDeclares(): void {
    $this->placeBlocksInEveryContainer();
    $this->loginAsThemeAdmin();

    $defaults = $this->layoutSchemaDefaults();
    $selects = array_filter(
      $defaults,
      static fn (mixed $value): bool => is_string($value),
    );
    $this->assertNotEmpty($selects);

    foreach ($selects as $field => $default) {
      if (!is_string($field)) {
        continue;
      }
      $element = $this->getSession()->getPage()->find(
        'css',
        '[name="' . $field . '"]',
      );
      if ($element === NULL) {
        continue;
      }
      $this->assertSame(
        $default,
        $element->getValue(),
        sprintf('%s does not render its schema default.', $field),
      );
    }
  }

  /**
   * Every select offers exactly the choices its schema allows.
   *
   * Options come from `LayoutOptionsProvider`, allowed values from the
   * schema's `Choice` constraints; a mismatch is a value that can be picked and
   * not saved, or permitted and hidden.
   */
  public function testEverySelectOffersExactlyTheChoicesItsSchemaAllows(): void {
    $this->placeBlocksInEveryContainer();
    $this->loginAsThemeAdmin();

    $checked = 0;
    foreach ($this->layoutSchemaChoices() as $field => $choices) {
      $select = $this->getSession()->getPage()->find(
        'css',
        'select[name="' . $field . '"]',
      );
      $this->assertNotNull($select, $field . ' has no select on the form.');
      $rendered = array_map(
        static fn ($option): string => (string) $option->getValue(),
        $select->findAll('css', 'option'),
      );
      $this->assertSame(
        $choices,
        $rendered,
        sprintf('%s offers options its schema does not allow.', $field),
      );
      $checked++;
    }
    $this->assertGreaterThan(0, $checked, 'No constrained select rendered.');
  }

  /**
   * The breakpoints are bounded in the rendered form AND in the schema.
   *
   * `LayoutCssGeneratorInterface::MIN_BREAKPOINT` / `MAX_BREAKPOINT` /
   * `DEFAULT_BREAKPOINT` are the owners. This asserts what a site builder is
   * offered; SchemaDefaultsDriftTest asserts the schema literals equal the
   * constants. Only a rendered page shows `#min`/`#max` survived the assembly.
   */
  public function testTheBreakpointsDeclareBoundsInBothTheFormAndTheSchema(): void {
    $this->placeBlocksInEveryContainer();
    $this->loginAsThemeAdmin();

    $ranges = $this->layoutSchemaRanges();
    $withoutDefault = $this->layoutSchemaKeysWithoutDefault();

    foreach (array_keys(LayoutCssGeneratorInterface::DEFAULT_BREAKPOINTS) as $region) {
      $key = "layout__{$region}_collapse_breakpoint";
      $this->assertArrayHasKey($key, $ranges, 'The schema lost its Range.');
      $this->assertNotContains(
        $key,
        $withoutDefault,
        sprintf('%s lost its schema default.', $key),
      );
    }

    foreach (array_keys(LayoutCssGeneratorInterface::DEFAULT_BREAKPOINTS) as $region) {
      $key = "layout__{$region}_collapse_breakpoint";

      $field = $this->getSession()->getPage()->find(
        'css',
        '[name="' . $key . '"]',
      );
      $this->assertNotNull($field, sprintf('%s did not render.', $key));
      $this->assertSame(
        (string) LayoutCssGeneratorInterface::MIN_BREAKPOINT,
        $field->getAttribute('min'),
      );
      $this->assertSame(
        (string) LayoutCssGeneratorInterface::MAX_BREAKPOINT,
        $field->getAttribute('max'),
      );
      $this->assertSame(
        (string) LayoutCssGeneratorInterface::DEFAULT_BREAKPOINT,
        $field->getValue(),
        sprintf('%s does not fall back to the owning constant.', $key),
      );
    }
  }

  /**
   * The two orphan settings stay deleted.
   *
   * `layout__regions_gap` and `layout__menu_breakpoint` restated facts another
   * module owns (see the class docblock). The deletion must hold in the config
   * schema, the feature provider's key list and the rendered form, so a key
   * re-added without a form field fails here.
   */
  public function testTheDeletedOrphanSettingsStayDeleted(): void {
    $this->loginAsThemeAdmin();

    $deleted = ['layout__regions_gap', 'layout__menu_breakpoint'];
    $schema = $this->layoutSchema();
    $declared = \Drupal::service('class_resolver')
      ->getInstanceFromDefinition(ApexLayoutFeatureProvider::class)
      ->getSettingsKeys();

    foreach ($deleted as $key) {
      $this->assertArrayNotHasKey($key, $schema, $key . ' is back in the schema.');
      $this->assertNotContains($key, $declared, $key . ' is back in the feature provider.');
      $this->assertSession()->fieldNotExists($key);
    }
  }

  /**
   * The scroll toggle declares the collapse checkbox as its visibility gate.
   *
   * `#states` is the client-side half of the pair whose server-side half is
   * `resetGatedSettingsSubmit()`; both must name the same checkbox. The
   * selector goes through `ApexFormLocation::getCheckboxSelector()` because a
   * field in vertical tabs can render under its full path or its short name.
   */
  public function testTheScrollToggleIsGatedOnTheCollapseCheckbox(): void {
    $this->loginAsThemeAdmin();

    $field = $this->getSession()->getPage()->find(
      'css',
      '[name="layout__sidebar_scroll_toggle_on"]',
    );
    $this->assertNotNull($field);
    $this->assertStringContainsString(
      'layout__sidebar_collapse_on',
      (string) $field->getAttribute('data-drupal-states'),
      'The scroll toggle no longer declares its gate.',
    );
  }

  /**
   * Saving with the collapse toggle off restores the value it gates.
   *
   * End to end through a real POST. `ThemeSettingsResetTest` proves the
   * handler in isolation; only this proves it is registered on a form built by
   * another module and runs before core's save.
   */
  public function testSavingWithTheCollapseToggleOffResetsTheScrollToggle(): void {
    $this->loginAsThemeAdmin();
    $this->submitForm([
      'layout__sidebar_collapse_on' => TRUE,
      'layout__sidebar_scroll_toggle_on' => TRUE,
    ], 'Save configuration');
    $this->assertTrue(
      (bool) $this->themeSetting('layout__sidebar_scroll_toggle_on'),
      'The scroll toggle did not save while its gate was on.',
    );

    $this->drupalGet(self::FORM_PATH);
    $this->submitForm([
      'layout__sidebar_collapse_on' => FALSE,
      'layout__sidebar_scroll_toggle_on' => TRUE,
    ], 'Save configuration');

    $this->assertSame(
      ApexLayoutDefaults::SIDEBAR_SCROLL_TOGGLE_ON,
      (bool) $this->themeSetting('layout__sidebar_scroll_toggle_on'),
      'A hidden field outlived the toggle that gates it.',
    );
  }

  /**
   * Saving with a per-type toggle off restores that region's overrides.
   *
   * The keys depend on the site's content types, so the handler matches them
   * by shape; that branch needs a real node type.
   */
  public function testSavingWithThePerTypeToggleOffResetsThatRegionsOverrides(): void {
    $this->drupalCreateContentType(['type' => 'article', 'name' => 'Article']);
    $this->loginAsThemeAdmin();

    $override = 'layout__main_2col_article';
    $this->assertSession()->fieldExists($override);

    $this->submitForm([
      'layout__per_type_main_on' => TRUE,
      $override => 'apex-grid-4-1',
    ], 'Save configuration');
    $this->assertSame('apex-grid-4-1', $this->themeSetting($override));

    $this->drupalGet(self::FORM_PATH);
    $this->submitForm([
      'layout__per_type_main_on' => FALSE,
      $override => 'apex-grid-4-1',
    ], 'Save configuration');

    // The default dropper runs after the reset, so the key is absent.
    $this->assertNull(
      $this->themeSetting($override),
      'A per-content-type override outlived the toggle that gates it.',
    );

    // With nothing stored the field must offer what the site would use; a
    // reset that broke the fallback would pass the assertion above.
    $this->drupalGet(self::FORM_PATH);
    $this->assertSame(
      ApexLayoutDefaults::layoutFor('main', 2),
      $this->assertSession()->fieldExists($override)->getValue(),
    );
  }

  /**
   * The ungated global select survives a per-type reset beside it.
   *
   * `layout__main_2col` and `layout__main_2col_article` share a prefix, so the
   * handler tells them apart on shape alone; a mistake would reset the
   * site-wide layout whenever per-type overrides are turned off.
   */
  public function testThePerTypeResetLeavesTheGlobalSelectAlone(): void {
    $this->drupalCreateContentType(['type' => 'article', 'name' => 'Article']);
    $this->loginAsThemeAdmin();

    $this->submitForm([
      'layout__per_type_main_on' => FALSE,
      'layout__main_2col' => 'apex-grid-4-1',
      'layout__main_2col_article' => 'apex-grid-4-1',
    ], 'Save configuration');

    $this->assertSame('apex-grid-4-1', $this->themeSetting('layout__main_2col'));
  }

  /**
   * A breakpoint outside the constants' bounds is refused by the form.
   *
   * `#min`/`#max` on a `number` element are enforced server-side by core.
   */
  public function testABreakpointOutsideTheBoundsIsRefused(): void {
    $this->loginAsThemeAdmin();
    $this->submitForm([
      'layout__main_collapse_breakpoint'
        => LayoutCssGeneratorInterface::MAX_BREAKPOINT + 1,
    ], 'Save configuration');

    $this->assertSession()->statusMessageNotContains(
      'The configuration options have been saved',
    );
    $this->assertNull(
      $this->themeSetting('layout__main_collapse_breakpoint'),
      'An out-of-range breakpoint was stored.',
    );
  }

  /**
   * The per-type accordion carries one details element per content type.
   *
   * The accordion is built from `node_type` entities, so this test creates two
   * types before looking.
   */
  public function testThePerTypeAccordionCarriesOneDetailsPerContentType(): void {
    $this->placeBlocksInEveryContainer();
    $this->drupalCreateContentType(['type' => 'article', 'name' => 'Article']);
    $this->drupalCreateContentType(['type' => 'page', 'name' => 'Basic page']);
    $this->loginAsThemeAdmin();

    $assert = $this->assertSession();
    foreach (['article', 'page'] as $type) {
      // Main has 2- and 3-column overrides; bottom adds a 4-column one.
      $assert->fieldExists("layout__main_2col_{$type}");
      $assert->fieldExists("layout__main_3col_{$type}");
      $assert->fieldNotExists("layout__main_4col_{$type}");
      $assert->fieldExists("layout__bottom_4col_{$type}");
    }
  }

  /**
   * Places one block in a child region of each blockless container.
   *
   * The other three containers have no blocks on a default install, so their
   * Layout tabs would not exist. See
   * ::testAContainerWithNoBlocksGetsNoLayoutFieldsAtAll().
   */
  private function placeBlocksInEveryContainer(): void {
    foreach (self::CONTAINER_SEED_REGIONS as $region) {
      $this->drupalPlaceBlock('system_powered_by_block', [
        'region' => $region,
        'theme' => 'apex_theme',
      ]);
    }
    $this->resetAll();
  }

  /**
   * Logs in a theme administrator and opens the settings form.
   */
  private function loginAsThemeAdmin(): void {
    $this->drupalLogin($this->drupalCreateUser(self::ADMIN_PERMISSIONS));
    $this->drupalGet(self::FORM_PATH);
  }

  /**
   * Reads a stored theme setting, bypassing every default.
   *
   * `ThemeSettingsProvider` merges in install defaults, which would mask a
   * value the reset handler failed to write.
   *
   * @param string $key
   *   The `layout__*` setting name.
   *
   * @return mixed
   *   The stored value, or NULL when the key was never written.
   */
  private function themeSetting(string $key): mixed {
    return $this->config('apex_theme.settings')->get($key);
  }

  /**
   * A save nobody typed in stores none of this module's own defaults.
   *
   * Every field renders `stored ?? <default>`, and core's
   * `ThemeSettingsForm::submitForm()` saves every value it rendered
   * (`ThemeSettingsForm.php:482-484`, `:533`). Showing a default is right;
   * persisting one gives the fact a second owner.
   *
   * `layout__main_2col` is dropped like the rest: its default is "automatic"
   * (''), and absent means automatic.
   */
  public function testASaveWithNothingTypedStoresNoDefaults(): void {
    $this->placeBlocksInEveryContainer();
    $this->loginAsThemeAdmin();
    $this->submitForm([], 'Save configuration');

    $this->assertSession()->elementNotExists('css', '.messages--error');

    $stored = array_keys(array_filter(
      $this->config('apex_theme.settings')->getRawData(),
      static fn (string $key): bool => str_starts_with($key, 'layout__'),
      ARRAY_FILTER_USE_KEY,
    ));
    sort($stored);

    // Anything left is a default that got persisted.
    $this->assertSame([], $stored);
  }

  /**
   * Main's two-column "automatic" is dropped; an explicit 1:1 is kept.
   *
   * "Automatic" carries no information and is dropped, while equal columns is a
   * real choice that must be kept. The kept half is the control: a map that
   * dropped everything would pass the first assertion.
   */
  public function testMainTwoColumnAutomaticIsDroppedAndAnExplicitChoiceKept(): void {
    $this->placeBlocksInEveryContainer();
    $this->loginAsThemeAdmin();
    $this->submitForm(['layout__main_2col' => ''], 'Save configuration');
    $this->assertNull(
      $this->themeSetting('layout__main_2col'),
      '"Automatic" was persisted; absence already means automatic.',
    );

    $this->drupalGet(self::FORM_PATH);
    $this->submitForm(['layout__main_2col' => 'apex-grid-1-1'], 'Save configuration');
    $this->assertSame(
      'apex-grid-1-1',
      $this->themeSetting('layout__main_2col'),
      'An explicit equal-columns choice was dropped.',
    );
  }

  /**
   * A real choice outranks the drop, on the same save that clears the rest.
   *
   * The control for the tests above: a drop that cleared everything would
   * pass them both.
   */
  public function testARealChoiceSurvivesTheSaveThatDropsTheDefaults(): void {
    $this->placeBlocksInEveryContainer();
    $this->loginAsThemeAdmin();
    $this->submitForm([
      'layout__top_3col' => 'apex-grid-2-1-1',
      'layout__sidebar_collapse_on' => TRUE,
    ], 'Save configuration');

    $this->assertSame('apex-grid-2-1-1', $this->themeSetting('layout__top_3col'));
    $this->assertTrue((bool) $this->themeSetting('layout__sidebar_collapse_on'));
    $this->assertNull($this->themeSetting('layout__top_2col'));
    $this->assertNull($this->themeSetting('layout__mobile_order'));
  }

  /**
   * A per-type override select shows the GLOBAL, not this module's constant.
   *
   * `LayoutCalculator::getConfiguredLayout():114-129` falls through to
   * `layout__{region}_{n}col` when a content type has no override, so that is
   * what the form must show; otherwise one save would store the constant as an
   * override of the owner's global.
   *
   * The fixture moves the global away from the constant: with the two equal
   * this test cannot fail.
   */
  public function testAPerTypeOverrideOffersTheGlobalRatherThanTheConstant(): void {
    // The per-type selects are built from content types.
    $this->drupalCreateContentType(['type' => 'article', 'name' => 'Article']);
    $this->placeBlocksInEveryContainer();
    $this->loginAsThemeAdmin();
    $this->submitForm([
      'layout__top_3col' => 'apex-grid-2-1-1',
      'layout__per_type_top_on' => TRUE,
    ], 'Save configuration');

    $field = $this->getSession()->getPage()->find(
      'css',
      '[name="layout__top_3col_article"]',
    );
    $this->assertNotNull($field, 'The per-type select for article must exist.');
    $this->assertSame(
      'apex-grid-2-1-1',
      $field->getValue(),
      'The per-type select must offer the global, not layoutFor().',
    );

    // Agreeing with the global carries no information, so nothing is stored.
    $this->submitForm([], 'Save configuration');
    $this->assertNull($this->themeSetting('layout__top_3col_article'));
    $this->assertSame('apex-grid-2-1-1', $this->themeSetting('layout__top_3col'));
  }

}
