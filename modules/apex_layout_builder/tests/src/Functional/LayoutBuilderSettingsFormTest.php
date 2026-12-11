<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_layout_builder\Functional;

use Drupal\apex\Form\ApexFormLocation;
use Drupal\apex_layout_builder\Feature\ApexLayoutBuilderFeatureProvider;
use Drupal\Tests\apex\Functional\ApexThemeBrowserTestBase;
use Drupal\Tests\apex_layout_builder\Traits\LayoutBuilderSchemaTrait;
use Drupal\Tests\apex_layout_builder\Traits\LayoutBuilderSectionTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The form half: three theme settings whose only job is to seed a fourth form.
 *
 * The module declares no route: an event subscriber appends three number
 * fields to the Global > Layout & Dimensions tab another module builds. The
 * coupling fails silently (`ApexFormLocation::exists()` returns FALSE), so
 * a missing field leaves no trace.
 *
 * Nothing renders from the three settings.
 * `ApexLayoutBase::getDefaultBreakpoint()` reads them once to seed
 * `collapse_breakpoint` of a new section, so their effect is only visible in
 * the "Configure section" form.
 *
 * That form is `_admin_route: TRUE` in `layout_builder.routing.yml`, so the
 * setting must be read from the default theme, not the active (admin) one;
 * the separate-admin-theme test pins this and its APEX-theme sibling keeps it
 * from becoming a blanket "always read the default theme".
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_layout_builder')]
#[RunTestsInSeparateProcesses]
final class LayoutBuilderSettingsFormTest extends ApexThemeBrowserTestBase {

  use LayoutBuilderSchemaTrait;
  use LayoutBuilderSectionTrait;

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex_layout_builder', 'layout_builder', 'node'];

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
   * The column counts that get a theme setting, and the ones that do not.
   *
   * @var list<int>
   */
  private const COLUMN_COUNTS = [2, 3, 4];

  /**
   * All three fields render, in the one tab the subscriber writes to.
   *
   * `addField()` returns FALSE silently when the tab is missing, so this is
   * the only check that catches a broken coupling.
   */
  public function testAllThreeCollapseFieldsRenderInTheGlobalLayoutTab(): void {
    $this->loginAsThemeAdmin();

    $assert = $this->assertSession();
    $assert->statusCodeEquals(200);

    foreach (self::COLUMN_COUNTS as $columns) {
      $assert->fieldExists($this->settingKey($columns));
    }
  }

  /**
   * The subscriber writes into the tab the enum names, and no other.
   *
   * `ApexFormLocation::GLOBAL_LAYOUT_DIMENSIONS` is the whole contract with
   * the form builder in `apex_theme_settings`; the field must be inside that
   * tab's container, not merely on the page.
   */
  public function testTheFieldsLandInsideTheLayoutDimensionsTab(): void {
    $this->loginAsThemeAdmin();

    // The pane has an explicit id; derive the selector from the helper that
    // builds it.
    $selector = ApexFormLocation::paneId('global', 'layout_dimensions');

    $tab = $this->getSession()->getPage()->find(
      'css',
      '[data-drupal-selector="' . $selector . '"]',
    );
    $this->assertNotNull(
      $tab,
      sprintf(
        '%s does not render; the subscriber has nothing to write into.',
        ApexFormLocation::GLOBAL_LAYOUT_DIMENSIONS->value,
      ),
    );

    foreach (self::COLUMN_COUNTS as $columns) {
      $this->assertNotNull(
        $tab->find('css', '[name="' . $this->settingKey($columns) . '"]'),
        sprintf('The %d-column field landed outside its tab.', $columns),
      );
    }
  }

  /**
   * Only columnar layouts get a setting; 1-column and card never do.
   *
   * The negative half: `isColumnarLayout()` decides from the layout's icon
   * map whether a collapse breakpoint means anything.
   */
  public function testNoSettingExistsForTheLayoutsThatCannotCollapse(): void {
    $this->loginAsThemeAdmin();

    $assert = $this->assertSession();
    foreach (['1col', 'card', 'card_horizontal'] as $suffix) {
      $assert->fieldNotExists(
        'layout_builder__' . $suffix . '_collapse_breakpoint',
      );
    }
  }

  /**
   * Each field declares the bounds and the fallback the plugin enforces.
   *
   * The numbers the form shows must be the ones `clampBreakpoint()` applies.
   */
  public function testEachFieldDeclaresTheBoundsThePluginClamps(): void {
    $this->loginAsThemeAdmin();

    $min = $this->layoutBaseConstant('BREAKPOINT_MIN');
    $max = $this->layoutBaseConstant('BREAKPOINT_MAX');
    $default = $this->layoutBaseConstant('DEFAULT_BREAKPOINT');

    foreach (self::COLUMN_COUNTS as $columns) {
      $key = $this->settingKey($columns);
      $field = $this->getSession()->getPage()->find(
        'css',
        '[name="' . $key . '"]',
      );
      $this->assertNotNull($field, sprintf('%s did not render.', $key));
      $this->assertSame((string) $min, $field->getAttribute('min'));
      $this->assertSame((string) $max, $field->getAttribute('max'));
      $this->assertSame(
        (string) $default,
        $field->getValue(),
        sprintf('%s does not fall back to the plugin default.', $key),
      );
    }
  }

  /**
   * Every copy of the bounds and the default still agrees.
   */
  public function testEveryCopyOfTheBoundsStillAgrees(): void {
    $this->loginAsThemeAdmin();

    $min = $this->layoutBaseConstant('BREAKPOINT_MIN');
    $max = $this->layoutBaseConstant('BREAKPOINT_MAX');

    // Copy two: the schema's Range on the per-section setting.
    $range = $this->sectionRange('collapse_breakpoint');
    $this->assertSame($min, $range['min']);
    $this->assertSame($max, $range['max']);

    // Copy three: the subscriber's literal #min / #max, as rendered.
    $field = $this->getSession()->getPage()->find(
      'css',
      '[name="' . $this->settingKey(2) . '"]',
    );
    $this->assertNotNull($field);
    $this->assertSame((string) $min, $field->getAttribute('min'));
    $this->assertSame((string) $max, $field->getAttribute('max'));

    // And the spacing bound, declared on the plugin and in three schema keys.
    $spacingMax = $this->layoutBaseConstant('SPACING_MAX');
    foreach (['padding_inline', 'padding_block', 'gap'] as $key) {
      $this->assertSame($spacingMax, $this->sectionRange($key)['max']);
      $this->assertSame(0, $this->sectionRange($key)['min']);
    }
  }

  /**
   * The keys are now bounded in the schema as well as in the form.
   *
   * Without a schema `Range`, nothing rejects an out-of-domain value where it
   * enters config. `ApexLayoutBuilderDefaultsTest` compares the layers
   * directly; this keeps the form and schema agreeing on a real request.
   *
   * @see \Drupal\apex_layout_builder\ApexLayoutBuilderDefaults
   */
  public function testTheThemeSettingsDeclareBoundsInBothTheFormAndTheSchema(): void {
    $this->loginAsThemeAdmin();

    $min = $this->layoutBaseConstant('BREAKPOINT_MIN');
    $max = $this->layoutBaseConstant('BREAKPOINT_MAX');
    $default = $this->layoutBaseConstant('DEFAULT_BREAKPOINT');

    foreach ($this->themeSettingsSchema() as $key => $definition) {
      $this->assertSame('integer', $definition['type']);

      $range = $definition['constraints']['Range'] ?? NULL;
      $this->assertIsArray(
        $range,
        sprintf('%s constrains its Range at the config boundary.', $key),
      );
      $this->assertSame($min, $range['min'], $key);
      $this->assertSame($max, $range['max'], $key);

      $this->assertSame(
        $default,
        $definition['default_value'] ?? NULL,
        sprintf('%s declares the shared default.', $key),
      );

      $this->assertSession()->fieldExists($key);
    }
  }

  /**
   * The feature provider names exactly the settings the form renders.
   *
   * `getSettingsKeys()` feeds the uninstall path and the settings
   * coordinator, so a missed key outlives the module.
   */
  public function testTheFeatureProviderNamesExactlyTheRenderedSettings(): void {
    $this->loginAsThemeAdmin();

    $declared = (new ApexLayoutBuilderFeatureProvider())->getSettingsKeys();
    sort($declared);

    $rendered = array_map(
      fn (int $columns): string => $this->settingKey($columns),
      self::COLUMN_COUNTS,
    );
    sort($rendered);

    $this->assertSame($rendered, $declared);
    $this->assertSame(
      array_values($declared),
      array_keys($this->themeSettingsSchema()),
      'The feature provider and the schema name different settings.',
    );
  }

  /**
   * A saved value reaches theme config under its own top-level key.
   *
   * The accordion is not `#tree`d, so core's theme settings submit writes
   * the flat values; this module ships no submit handler.
   */
  public function testASavedValueReachesThemeConfig(): void {
    $this->loginAsThemeAdmin();

    $this->submitForm([
      $this->settingKey(2) => 700,
      $this->settingKey(3) => 900,
      $this->settingKey(4) => 1200,
    ], 'Save configuration');

    $this->assertSession()->statusMessageContains(
      'The configuration options have been saved',
    );
    $this->assertSame(700, $this->themeSetting($this->settingKey(2)));
    $this->assertSame(900, $this->themeSetting($this->settingKey(3)));
    $this->assertSame(1200, $this->themeSetting($this->settingKey(4)));
  }

  /**
   * A value outside the bounds is refused by the form.
   *
   * Core enforces `#min`/`#max` on a `number` element server-side.
   */
  public function testAValueOutsideTheBoundsIsRefused(): void {
    $this->loginAsThemeAdmin();

    $this->submitForm([
      $this->settingKey(2) => $this->layoutBaseConstant('BREAKPOINT_MAX') + 1,
    ], 'Save configuration');

    $this->assertSession()->statusMessageNotContains(
      'The configuration options have been saved',
    );
    $this->assertNull(
      $this->themeSetting($this->settingKey(2)),
      'An out-of-range breakpoint was stored.',
    );
  }

  /**
   * A new section is seeded with the breakpoint configured for its own width.
   *
   * Asserted per column count because `getColumnCount()` derives the key from
   * the layout's icon map.
   */
  public function testTheConfiguredDefaultReachesANewSectionUnderTheApexTheme(): void {
    // A distinct value per column count exposes a wrong key.
    $config = $this->config('apex_theme.settings');
    foreach (self::COLUMN_COUNTS as $columns) {
      $config->set($this->settingKey($columns), $this->probeValue($columns));
    }
    $config->save();

    $this->enableLayoutOverrides();
    $node = $this->createLayoutNode();
    $this->loginAsLayoutAdmin();

    foreach (self::COLUMN_COUNTS as $columns) {
      $this->assertSame(
        (string) $this->probeValue($columns),
        $this->newSectionBreakpoint($node->id(), 'apex_' . $columns . 'col'),
        sprintf('A new %d-column section ignored its setting.', $columns),
      );
    }
  }

  /**
   * The same seeding survives a separate admin theme.
   *
   * `layout_builder.configure_section` is `_admin_route: TRUE`, so the form
   * renders under `system.theme:admin` while the setting lives on the
   * default theme. Same as the test above plus an admin theme.
   */
  public function testTheConfiguredDefaultReachesANewSectionUnderASeparateAdminTheme(): void {
    $this->container->get('theme_installer')->install(['claro']);
    $this->config('system.theme')->set('admin', 'claro')->save();
    $this->config('apex_theme.settings')
      ->set($this->settingKey(2), 700)
      ->save();
    $this->rebuildAll();

    $this->enableLayoutOverrides();
    $node = $this->createLayoutNode();
    $this->loginAsLayoutAdmin();

    $this->assertSame(
      '700',
      $this->newSectionBreakpoint($node->id(), 'apex_2col'),
      'The configured default did not survive a separate admin theme.',
    );
  }

  /**
   * A layout that cannot collapse gets no breakpoint field to seed.
   *
   * `buildConfigurationForm()` builds the gap and breakpoint pair only for
   * columnar layouts; the branch reads the plugin definition, not the ID.
   */
  public function testAStackedLayoutOffersNoBreakpointOrGapField(): void {
    $this->enableLayoutOverrides();
    $node = $this->createLayoutNode();
    $this->loginAsLayoutAdmin();

    $this->drupalGet($this->configureSectionPath($node->id(), 'apex_1col'));

    $assert = $this->assertSession();
    $assert->statusCodeEquals(200);
    $assert->fieldExists('layout_settings[padding_inline]');
    $assert->fieldNotExists('layout_settings[gap]');
    $assert->fieldNotExists('layout_settings[collapse_breakpoint]');
  }

  /**
   * An extra CSS class with unsafe characters is refused by validation.
   *
   * The first of two guards; the second is the per-class filter in `build()`
   * (LayoutBuilderRenderTest), needed because config import skips this one.
   */
  public function testAnUnsafeExtraClassIsRefusedByTheSectionForm(): void {
    $this->enableLayoutOverrides();
    $node = $this->createLayoutNode();
    $this->loginAsLayoutAdmin();

    $this->drupalGet($this->configureSectionPath($node->id(), 'apex_1col'));
    $this->submitForm(
      ['layout_settings[extra_class]' => 'ok "><script>'],
      'Add section',
    );

    $this->assertSession()->statusMessageContains(
      'Extra CSS classes may only contain letters, numbers, hyphens, underscores, and spaces.',
    );
  }

  /**
   * Reads the `collapse_breakpoint` a brand-new section of a layout is given.
   *
   * @param string|int|null $nid
   *   The node whose overrides are being configured.
   * @param string $pluginId
   *   The APEX layout plugin ID.
   *
   * @return string
   *   The value the form renders, as a string.
   */
  private function newSectionBreakpoint(string|int|null $nid, string $pluginId): string {
    $this->drupalGet($this->configureSectionPath($nid, $pluginId));
    $this->assertSession()->statusCodeEquals(200);

    $field = $this->getSession()->getPage()->find(
      'css',
      '[name="layout_settings[collapse_breakpoint]"]',
    );
    $this->assertNotNull(
      $field,
      sprintf('%s renders no breakpoint field.', $pluginId),
    );

    return (string) $field->getValue();
  }

  /**
   * A distinct in-range breakpoint per column count.
   *
   * @param int $columns
   *   The column count.
   *
   * @return int
   *   A value inside BREAKPOINT_MIN..BREAKPOINT_MAX, unique per count.
   */
  private function probeValue(int $columns): int {
    return 600 + ($columns * 100);
  }

  /**
   * The setting name for a column count.
   *
   * @param int $columns
   *   The column count.
   *
   * @return string
   *   The `layout_builder__*` setting key.
   */
  private function settingKey(int $columns): string {
    return 'layout_builder__' . $columns . 'col_collapse_breakpoint';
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
   * @param string $key
   *   The setting name.
   *
   * @return mixed
   *   The stored value, or NULL when the key was never written.
   */
  private function themeSetting(string $key): mixed {
    return $this->config('apex_theme.settings')->get($key);
  }

  /**
   * An over-long stored class no longer blocks every later save of the form.
   *
   * Drupal enforces `#maxlength` server-side (`FormValidator.php:339`), so a
   * longer stored value (reachable by config import) would make every later
   * save fail on a field the administrator never edited. The schema owns the
   * bound and `apex.form.schema_bound_resolver` clamps `#default_value`.
   */
  public function testAnOverlongStoredClassNoLongerBlocksALaterSave(): void {
    $this->enableLayoutOverrides();
    $this->createLayoutNode();
    $this->setLayoutSections([
      [
        'plugin' => 'apex_2col',
        'settings' => [
          'extra_class' => str_repeat('x', 200),
          'padding_inline' => 10,
        ],
      ],
    ]);
    $this->loginAsLayoutAdmin();

    // Same route as adding a section with the plugin_id omitted
    // (layout_builder.routing.yml:31). Storage is `defaults`, not
    // `overrides`: setLayoutSections() writes the DEFAULT view display.
    $this->drupalGet(
      'layout_builder/configure/section/defaults/node.apex_lb_fixture.default/0',
    );
    $assert = $this->assertSession();
    $assert->statusCodeEquals(200);

    // The form opens on a value it can save, not on the stored 200.
    $field = $this->getSession()->getPage()->findField('layout_settings[extra_class]');
    $this->assertNotNull($field, 'The extra_class field renders.');
    $this->assertSame(
      128,
      mb_strlen((string) $field->getValue()),
      'The stored value is clamped to the schema bound on the way in.',
    );

    // A save of a different field succeeds.
    $this->submitForm(['layout_settings[padding_inline]' => '20'], 'Update');
    $assert->elementNotExists('css', '.messages--error');
  }

  /**
   * The three numeric keys still round-trip untouched.
   *
   * The control for the clamp: a resolver that mangled values would break
   * these too.
   */
  public function testTheNumericSiblingsAreUnaffectedByTheStringClamp(): void {
    $this->enableLayoutOverrides();
    $this->createLayoutNode();
    $this->setLayoutSections([
      [
        'plugin' => 'apex_2col',
        'settings' => [
          'extra_class' => 'promo',
          'padding_inline' => 24,
          'padding_block' => 12,
          'gap' => 8,
        ],
      ],
    ]);
    $this->loginAsLayoutAdmin();

    $this->drupalGet(
      'layout_builder/configure/section/defaults/node.apex_lb_fixture.default/0',
    );

    $assert = $this->assertSession();
    $assert->fieldValueEquals('layout_settings[extra_class]', 'promo');
    $assert->fieldValueEquals('layout_settings[padding_inline]', '24');
    $assert->fieldValueEquals('layout_settings[padding_block]', '12');
    $assert->fieldValueEquals('layout_settings[gap]', '8');
  }

}
