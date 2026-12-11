<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_table\Functional;

use Drupal\Tests\apex\Functional\ApexThemeBrowserTestBase;
use Drupal\Tests\apex\Traits\LadderParseOrderTrait;
use Drupal\Tests\apex_table\Traits\ApexTableFixtureTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The render half: what this module adds to a table somebody else rendered.
 *
 * `apex_table` owns no markup, block or route. It decorates core's
 * `#type => table`, the Views table style output, and a raw `<table>` in a
 * text field, contributing a class list, one lazily attached stylesheet and
 * one inline custom-property block per context.
 *
 * System and Views classes land on the `<table>`; content classes land on the
 * field wrapper `<div>` (no preprocess hook exists for a CKEditor table), so
 * `buildClasses()` omits the shared `apex-table` base class for content and
 * the CSS uses `.apex-table-content:is(.field, .apex-table-content--editor)
 * table` (TableStyleBuilderInterface::CONTENT_SCOPE; the editor half is the
 * field widget's wrapper).
 *
 * Views tables never override (`isOverrideEnabled()` is FALSE), making them
 * the control case in every override test. Nothing is seeded: `apex_theme`'s
 * `config/install` carries no `table__*` key, so tests assert against the
 * `TableStyleBuilder` fallbacks.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_table')]
#[RunTestsInSeparateProcesses]
final class TableRenderTest extends ApexThemeBrowserTestBase {

  use ApexTableFixtureTrait;
  use LadderParseOrderTrait;

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = [
    'apex_table',
    'block',
    'node',
    'views',
    'filter',
    'text',
  ];

  /**
   * A system table carries the base class and its own context class.
   *
   * The role collection is core's entity list builder, so the classes must
   * arrive through `hook_preprocess_table`.
   */
  public function testASystemTableCarriesTheBaseAndSystemClasses(): void {
    $this->loginAsTableAdmin();
    $this->drupalGet(self::SYSTEM_TABLE_PATH);

    $classes = $this->classesOf('table.apex-table');
    $this->assertContains('apex-table', $classes);
    $this->assertContains('apex-table-system', $classes);
    $this->assertNotContains('apex-table-views', $classes);
    $this->assertNotContains('apex-table-content', $classes);
  }

  /**
   * A Views table carries the base class and the Views context class.
   */
  public function testAViewsTableCarriesTheBaseAndViewsClasses(): void {
    $this->loginAsTableAdmin();
    $this->drupalGet(self::VIEWS_TABLE_PATH);

    $classes = $this->classesOf('table.apex-table');
    $this->assertContains('apex-table', $classes);
    $this->assertContains('apex-table-views', $classes);
    $this->assertNotContains('apex-table-system', $classes);
  }

  /**
   * A content table is classed on its field wrapper, without the base class.
   *
   * The wrapper is a `<div>`, so `apex-table` would apply base table rules to
   * it; the inner `<table>` stays unclassed and is reached by descendant
   * selectors.
   */
  public function testAContentTableIsClassedOnItsWrapperWithoutTheBaseClass(): void {
    $node = $this->contentTableNode();
    $this->drupalGet($node->toUrl());

    $classes = $this->classesOf('.apex-table-content');
    $this->assertContains('apex-table-content', $classes);
    $this->assertContains('field', $classes);
    $this->assertNotContains('apex-table', $classes);

    $this->assertSame(
      [],
      $this->classesOf('.apex-table-content table'),
      'The content table itself must stay unclassed.',
    );
    $this->assertSession()->elementExists('css', '.apex-table-content table td');
  }

  /**
   * A text field with no table in it is left alone.
   *
   * `preprocessField()` runs on every text field, so this guard keeps the cost
   * off pages with no table. Asserts no class and no stylesheet.
   */
  public function testATextFieldWithoutATableIsUntouched(): void {
    $node = $this->contentTableNode(withTable: FALSE);
    $this->drupalGet($node->toUrl());

    $this->assertSame([], $this->classesOf('.apex-table-content'));
    $this->assertSame([], $this->tableStylesheets());
  }

  /**
   * The decision is made on the stored value, not on the rendered output.
   *
   * `fieldContainsTable()` reads the raw value (formatter-independent, so a
   * teaser still gets the class). The trade-off: a format that strips or
   * escapes tables yields a classed wrapper with no table.
   */
  public function testTheContentDecisionReadsTheStoredValueNotTheOutput(): void {
    $node = $this->drupalCreateNode([
      'type' => $this->contentTableNode()->bundle(),
      'body' => [
        'value' => '<table><tr><td>Escaped</td></tr></table>',
        'format' => 'plain_text',
      ],
    ]);
    $this->drupalGet($node->toUrl());

    $this->assertContains('apex-table-content', $this->classesOf('.apex-table-content'));
    $this->assertSession()->elementNotExists('css', '.apex-table-content table');
  }

  /**
   * The style and padding modifiers follow the global settings.
   *
   * One assertion per context: the modifier is composed once in
   * `buildClasses()` and merged onto two elements by two hooks.
   */
  public function testTheStyleAndPaddingModifiersFollowTheGlobalSettings(): void {
    $this->setTableSettings([
      ['table__style_value', 'bordered'],
      ['table__padding_value', 'spacious'],
    ]);
    $this->loginAsTableAdmin();

    $this->drupalGet(self::SYSTEM_TABLE_PATH);
    $classes = $this->classesOf('table.apex-table');
    $this->assertContains('apex-table--bordered', $classes);
    $this->assertContains('apex-table--spacious', $classes);

    $this->drupalGet(self::VIEWS_TABLE_PATH);
    $classes = $this->classesOf('table.apex-table');
    $this->assertContains('apex-table--bordered', $classes);
    $this->assertContains('apex-table--spacious', $classes);
  }

  /**
   * The word 'default' is a value that emits no class.
   *
   * The CSS carries no `apex-table--default` rule, so emitting one would
   * double every base rule.
   */
  public function testTheDefaultStyleAndPaddingEmitNoModifierClass(): void {
    $this->setTableSettings([
      ['table__style_value', 'default'],
      ['table__padding_value', 'default'],
    ]);
    $this->loginAsTableAdmin();
    $this->drupalGet(self::SYSTEM_TABLE_PATH);

    $this->assertSame(
      ['apex-table', 'apex-table-system'],
      array_values(array_filter(
        $this->classesOf('table.apex-table'),
        static fn (string $class): bool => str_starts_with($class, 'apex-table'),
      )),
    );
  }

  /**
   * The global stylesheet is attached only on a page that has a table.
   *
   * Libraries attach from the preprocess hooks, not `page_attachments`, so a
   * page with no table pays nothing. Both directions are asserted.
   */
  public function testTheGlobalStylesheetIsAttachedOnlyWhereATableIs(): void {
    $node = $this->contentTableNode(withTable: FALSE);
    $this->drupalGet($node->toUrl());
    $this->assertSame([], $this->tableStylesheets());

    $this->loginAsTableAdmin();
    $this->drupalGet(self::SYSTEM_TABLE_PATH);
    $this->assertContains('apex-table-global.css', $this->tableStylesheets());
  }

  /**
   * The system override stylesheet follows its own checkbox.
   *
   * The second stylesheet carries the same rules at a higher weight.
   */
  public function testTheSystemOverrideStylesheetFollowsItsCheckbox(): void {
    $this->loginAsTableAdmin();
    $this->drupalGet(self::SYSTEM_TABLE_PATH);
    $this->assertNotContains('apex-table-system.css', $this->tableStylesheets());

    $this->setTableSettings([['table__system_override_on', TRUE]]);
    $this->drupalGet(self::SYSTEM_TABLE_PATH);
    $stylesheets = $this->tableStylesheets();
    $this->assertContains('apex-table-global.css', $stylesheets);
    $this->assertContains('apex-table-system.css', $stylesheets);
  }

  /**
   * The content override stylesheet follows its own checkbox.
   */
  public function testTheContentOverrideStylesheetFollowsItsCheckbox(): void {
    $node = $this->contentTableNode();
    $this->drupalGet($node->toUrl());
    $this->assertNotContains('apex-table-content.css', $this->tableStylesheets());

    $this->setTableSettings([['table__content_override_on', TRUE]]);
    $this->drupalGet($node->toUrl());
    $this->assertContains('apex-table-content.css', $this->tableStylesheets());
  }

  /**
   * An override changes its own context and leaves the others on global.
   *
   * The Views table is the control: `isOverrideEnabled()` refuses it, so it
   * always gets the global settings; this catches an override leaking into
   * every context.
   */
  public function testAnOverrideChangesOnlyItsOwnContext(): void {
    $this->setTableSettings([
      ['table__style_value', 'bordered'],
      ['table__system_override_on', TRUE],
      ['table__system_style_value', 'minimal'],
    ]);
    $this->loginAsTableAdmin();

    $this->drupalGet(self::SYSTEM_TABLE_PATH);
    $classes = $this->classesOf('table.apex-table');
    $this->assertContains('apex-table--minimal', $classes);
    $this->assertNotContains('apex-table--bordered', $classes);

    $this->drupalGet(self::VIEWS_TABLE_PATH);
    $classes = $this->classesOf('table.apex-table');
    $this->assertContains('apex-table--bordered', $classes);
    $this->assertNotContains('apex-table--minimal', $classes);
  }

  /**
   * An override with an empty value falls back to global, key by key.
   *
   * The resolver treats the empty string as "not set for this context", so a
   * site builder can override the style and leave the padding alone. The
   * schema lists `''` as legal for the override selects only.
   */
  public function testAnEmptyOverrideValueFallsBackToGlobalPerKey(): void {
    $this->setTableSettings([
      ['table__style_value', 'bordered'],
      ['table__padding_value', 'compact'],
      ['table__system_override_on', TRUE],
      ['table__system_style_value', 'minimal'],
      ['table__system_padding_value', ''],
    ]);
    $this->loginAsTableAdmin();
    $this->drupalGet(self::SYSTEM_TABLE_PATH);

    $classes = $this->classesOf('table.apex-table');
    $this->assertContains('apex-table--minimal', $classes);
    $this->assertContains('apex-table--compact', $classes);
  }

  /**
   * The colors reach the page as custom properties scoped to the context.
   *
   * Every context writes the same four property names, so only the
   * `.apex-page .apex-table-system` prefix keeps a system color off a Views
   * table.
   */
  public function testTheColorsReachThePageScopedToTheirContext(): void {
    $this->setTableSettings([
      ['table__bg_odd', '#112233'],
      ['table__header_bg', '#445566'],
      ['table__system_override_on', TRUE],
      ['table__system_bg_odd', '#778899'],
    ]);
    $this->loginAsTableAdmin();
    $this->drupalGet(self::SYSTEM_TABLE_PATH);

    // One block per rendered context with its resolved colors: the override
    // supplies bg_odd and header_bg is inherited from global.
    $this->assertStringContainsString(
      '.apex-page .apex-table-system{--apex-table-bg-odd: #778899; '
      . '--apex-table-header-bg: #445566}',
      $this->tableCss('system'),
    );
    $this->assertSame('', $this->tableCss('views'));
  }

  /**
   * A content page carries the global colors on the content selector.
   *
   * With no content override, the global colors must reach a CKEditor table,
   * so they are emitted against the content selector, not `.apex-page
   * .apex-table` (which content tables never carry,
   * TableStyleBuilder::buildClasses()).
   */
  public function testGlobalColorsReachAContentTableWithNoOverride(): void {
    $node = $this->contentTableNode();
    $this->setTableSettings([
      ['table__bg_odd', '#112233'],
      ['table__bg_even', '#445566'],
    ]);
    $this->drupalGet($node->toUrl());

    $css = $this->tableCss('content');
    $this->assertStringContainsString('.apex-page .apex-table-content:is(.field, .apex-table-content--editor) table{', $css);
    $this->assertStringContainsString('--apex-table-bg-odd: #112233', $css);
    $this->assertStringContainsString('--apex-table-bg-even: #445566', $css);
  }

  /**
   * The content context gets a header color.
   *
   * A CKEditor table can use a header row, and the stylesheet styles its
   * `<th>` with `var(--apex-table-header-bg)` (apex-table-global.css:277-281).
   * The setting is the global `table__header_bg`; the content override grid
   * has no header key, so resolveSetting() falls through via CONTEXT_INHERIT.
   * The three override colors are the control: they must all still arrive.
   */
  public function testTheContentContextGetsTheGlobalHeaderColor(): void {
    $node = $this->contentTableNode();
    $this->setTableSettings([
      ['table__header_bg', '#404040'],
      ['table__content_override_on', TRUE],
      ['table__content_bg_odd', '#101010'],
      ['table__content_bg_even', '#202020'],
      ['table__content_bg_hover', '#303030'],
    ]);
    $this->drupalGet($node->toUrl());

    $css = $this->tableCss('content');
    $this->assertStringContainsString('--apex-table-bg-odd: #101010', $css);
    $this->assertStringContainsString('--apex-table-bg-even: #202020', $css);
    $this->assertStringContainsString('--apex-table-bg-hover: #303030', $css);
    $this->assertStringContainsString('--apex-table-header-bg: #404040', $css);
    $this->assertStringContainsString(
      '.apex-page .apex-table-content:is(.field, .apex-table-content--editor) table{',
      $css,
    );
  }

  /**
   * A hostile color is dropped and the other declarations survive.
   *
   * Trust boundary: the values are concatenated into a CSS declaration list
   * and config import is an unguarded route to them. `CssColorSanitizer`
   * drops the declaration, not the whole block.
   */
  public function testAHostileColorIsDroppedAndTheRestSurvive(): void {
    $this->setTableSettings([
      ['table__bg_odd', '#123456}body{display:none'],
      ['table__bg_even', '#abcdef'],
    ]);
    $this->loginAsTableAdmin();
    $this->drupalGet(self::SYSTEM_TABLE_PATH);

    $css = $this->tableCss('system');
    $this->assertStringNotContainsString('display:none', $css);
    $this->assertStringNotContainsString('--apex-table-bg-odd', $css);
    $this->assertStringContainsString('--apex-table-bg-even: #abcdef', $css);
  }

  /**
   * No colors means no style tag at all.
   *
   * `buildCssVariables()` returns '' and `ApexInlineCssInjector::inject()`
   * returns early, so a stock install has zero inline CSS; the stylesheet's
   * fallbacks paint the table.
   */
  public function testAStockInstallEmitsNoInlineStyleTagAtAll(): void {
    $this->loginAsTableAdmin();
    $this->drupalGet(self::SYSTEM_TABLE_PATH);

    $this->assertSame('', $this->tableCss('global'));
    $this->assertSame('', $this->tableCss('system'));
    $this->assertContains('apex-table-global.css', $this->tableStylesheets());
  }

  /**
   * The page declares the layer ladder ahead of this module's inline block.
   *
   * `html_head` renders before the CSS `<link>` tags, so an inline
   * `@layer apex.components{…}` parsed alone would fix the wrong nested order.
   * The ladder lives in its own `<style data-apex-layers="ladder">` at weight
   * -1000, and the ordering is asserted by document position.
   */
  public function testThePageDeclaresTheLadderBeforeThisModulesInlineBlock(): void {
    $this->setTableSettings([['table__bg_odd', '#111111']]);
    $this->loginAsTableAdmin();
    $this->drupalGet(self::SYSTEM_TABLE_PATH);

    $this->assertLadderDeclaredOnce();

    $this->assertStringContainsString('@layer apex.components{', $this->tableCss('system'));

    // The ladder must be parsed first.
    $this->assertLadderPrecedes('data-apex-table="system"');
  }

  /**
   * The responsive wrapper on a system table follows the setting.
   *
   * `apex_table_responsive`, the module's one template-facing variable, is
   * read by `apex_theme`'s `table.html.twig` and turned into
   * `apex-table__wrapper--scroll`. Both directions are pinned.
   */
  public function testTheResponsiveWrapperOnASystemTableFollowsTheSetting(): void {
    $this->loginAsTableAdmin();
    $this->drupalGet(self::SYSTEM_TABLE_PATH);
    $this->assertContains(
      'apex-table__wrapper--scroll',
      $this->classesOf('.apex-table__wrapper'),
      'Responsive scroll is on when the setting is unset.',
    );

    $this->setTableSettings([['table__responsive_on', FALSE]]);
    $this->drupalGet(self::SYSTEM_TABLE_PATH);
    $this->assertNotContains(
      'apex-table__wrapper--scroll',
      $this->classesOf('.apex-table__wrapper'),
    );
  }

  /**
   * The system override can turn responsive scroll off for system tables only.
   *
   * `isResponsive()` reads the override key only while the override checkbox
   * is on, so a half-filled override tab cannot silently disable scrolling.
   */
  public function testTheSystemOverrideOwnsItsOwnResponsiveSetting(): void {
    $this->setTableSettings([
      ['table__responsive_on', TRUE],
      ['table__system_override_on', TRUE],
      ['table__system_responsive_on', FALSE],
    ]);
    $this->loginAsTableAdmin();
    $this->drupalGet(self::SYSTEM_TABLE_PATH);

    $this->assertNotContains(
      'apex-table__wrapper--scroll',
      $this->classesOf('.apex-table__wrapper'),
    );

    $this->setTableSettings([['table__system_override_on', FALSE]]);
    $this->drupalGet(self::SYSTEM_TABLE_PATH);
    $this->assertContains(
      'apex-table__wrapper--scroll',
      $this->classesOf('.apex-table__wrapper'),
    );
  }

  /**
   * The responsive setting reaches a Views table.
   *
   * The writer is `preprocessViewsViewTable()` (`ApexTableHooks.php`) and the
   * reader is `views-view-table.html.twig:42`. The two states are the
   * control: OFF must not carry the class and ON must, so a hook that
   * hard-coded either answer fails one of them.
   */
  public function testTheResponsiveSettingReachesAViewsTable(): void {
    $this->setTableSettings([['table__responsive_on', FALSE]]);
    $this->loginAsTableAdmin();
    $this->drupalGet(self::VIEWS_TABLE_PATH);

    $wrapper = $this->classesOf('.apex-table__wrapper');
    $this->assertNotSame([], $wrapper, 'The Views table has an APEX wrapper.');
    $this->assertNotContains(
      'apex-table__wrapper--scroll',
      $wrapper,
      'With the setting off, a Views table must not scroll.',
    );

    $this->setTableSettings([['table__responsive_on', TRUE]]);
    $this->drupalGet(self::VIEWS_TABLE_PATH);
    $this->assertContains(
      'apex-table__wrapper--scroll',
      $this->classesOf('.apex-table__wrapper'),
      'Turning the setting on must now reach the Views table.',
    );
  }

  /**
   * The module stands down under a non-APEX theme.
   *
   * Hooks open with `ThemeDetectionService::isApexTheme()`. Without it,
   * classes, stylesheet and inline block would load under Claro or Stark as
   * dead weight (every selector is prefixed `.apex-page`), and
   * `apex_table/global` would pull in `apex_theme`'s `variables-regions`.
   * The `.apex-page` assertion proves Stark is really active, so the absences
   * below are the guard working.
   */
  public function testTheModuleStandsDownUnderANonApexTheme(): void {
    $this->config('system.theme')->set('default', 'stark')->save();
    $this->rebuildAll();

    $this->loginAsTableAdmin();
    $this->drupalGet(self::SYSTEM_TABLE_PATH);

    // Control: Stark emits no `.apex-page`.
    $this->assertSame(
      [],
      $this->classesOf('.apex-page'),
      'Stark emits no .apex-page. If it does, this test is not measuring '
      . 'a non-APEX theme at all.',
    );

    // The page really rendered a table.
    $this->assertSession()->elementExists('css', 'table');

    self::assertNotContains(
      'apex-table-system',
      $this->classesOf('table'),
      'The module must not class a table under a non-APEX theme.',
    );
    self::assertNotContains(
      'apex-table-global.css',
      $this->tableStylesheets(),
      'The module must not attach its stylesheet under a non-APEX theme; '
      . 'every selector in it is prefixed .apex-page and can never match.',
    );
  }

  /**
   * Saving the settings alone invalidates the page.
   *
   * `attachTableLibraries()` adds the `config:<theme>.settings` tag and the
   * `theme` context. No cache rebuild, deliberately: it would pass without
   * the tag.
   */
  public function testSavingTheSettingsAloneInvalidatesThePage(): void {
    $this->loginAsTableAdmin();
    $this->drupalGet(self::SYSTEM_TABLE_PATH);
    $this->assertNotContains(
      'apex-table--bordered',
      $this->classesOf('table.apex-table'),
    );

    $this->setTableSettings([['table__style_value', 'bordered']], rebuild: FALSE);
    $this->drupalGet(self::SYSTEM_TABLE_PATH);

    $this->assertContains(
      'apex-table--bordered',
      $this->classesOf('table.apex-table'),
    );
  }

}
