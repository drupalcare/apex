<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_table\Unit\Service\Table;

use Drupal\apex\Service\Security\CssColorSanitizerInterface;
use Drupal\apex_table\Service\Table\TableStyleBuilder;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the table CSS-class composition and per-context resolution.
 *
 * Covers everything the color-sanitization test does not: the base +
 * context class list, the style/padding modifiers, the global-vs-override
 * effective-setting resolution, the views "never overrides" rule, and the
 * responsive-wrapper decision.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(TableStyleBuilder::class)]
#[Group('apex_table')]
final class TableStyleBuilderTest extends UnitTestCase {

  /**
   * A views table with no styling gets the base + views class only.
   */
  public function testViewsClassesDefault(): void {
    $builder = $this->builder([]);

    $this->assertSame(
      ['apex-table', 'apex-table-views'],
      $builder->buildClasses('apex_theme', 'views'),
    );
  }

  /**
   * Global style and padding modifiers are appended for views.
   */
  public function testViewsClassesWithStyleAndPadding(): void {
    $builder = $this->builder([
      'table__style_value' => 'striped',
      'table__padding_value' => 'compact',
    ]);

    $this->assertSame(
      ['apex-table', 'apex-table-views', 'apex-table--striped', 'apex-table--compact'],
      $builder->buildClasses('apex_theme', 'views'),
    );
  }

  /**
   * A system table without an override inherits the global style.
   */
  public function testSystemClassesInheritGlobalWithoutOverride(): void {
    $builder = $this->builder([
      'table__system_override_on' => FALSE,
      'table__style_value' => 'bordered',
    ]);

    $this->assertSame(
      ['apex-table', 'apex-table-system', 'apex-table--bordered'],
      $builder->buildClasses('apex_theme', 'system'),
    );
  }

  /**
   * An enabled system override uses the context-specific style value.
   */
  public function testSystemClassesUseOverrideStyle(): void {
    $builder = $this->builder([
      'table__system_override_on' => TRUE,
      'table__system_style_value' => 'striped',
      'table__style_value' => 'bordered',
    ]);

    $this->assertSame(
      ['apex-table', 'apex-table-system', 'apex-table--striped'],
      $builder->buildClasses('apex_theme', 'system'),
    );
  }

  /**
   * A content table omits the .apex-table base class.
   */
  public function testContentClassesOmitBase(): void {
    $builder = $this->builder([
      'table__style_value' => 'hover',
    ]);

    $this->assertSame(
      ['apex-table-content', 'apex-table--hover'],
      $builder->buildClasses('apex_theme', 'content'),
    );
  }

  /**
   * Views context never reports an override, even if the flag is set.
   */
  public function testViewsNeverOverrides(): void {
    $builder = $this->builder(['table__views_override_on' => TRUE]);

    $this->assertFalse($builder->isOverrideEnabled('apex_theme', 'views'));
  }

  /**
   * A set system override flag reports enabled.
   */
  public function testSystemOverrideEnabled(): void {
    $builder = $this->builder(['table__system_override_on' => TRUE]);

    $this->assertTrue($builder->isOverrideEnabled('apex_theme', 'system'));
  }

  /**
   * Responsive defaults to TRUE when unset.
   */
  public function testResponsiveDefaultsTrue(): void {
    $this->assertTrue($this->builder([])->isResponsive('apex_theme'));
  }

  /**
   * A global responsive-off setting disables the wrapper.
   */
  public function testResponsiveGlobalOff(): void {
    $builder = $this->builder(['table__responsive_on' => FALSE]);

    $this->assertFalse($builder->isResponsive('apex_theme'));
  }

  /**
   * With a system override, the system-specific responsive flag wins.
   */
  public function testResponsiveSystemOverrideOff(): void {
    $builder = $this->builder([
      'table__system_override_on' => TRUE,
      'table__system_responsive_on' => FALSE,
      'table__responsive_on' => TRUE,
    ]);

    $this->assertFalse($builder->isResponsive('apex_theme', 'system'));
  }

  /**
   * An override stored as '' falls through to global, for every context.
   *
   * A `??` chain does not fall through on '', and the other fixtures model an
   * unset key as NULL. A fresh save stores neither (the dropper removes the
   * key), but older exports or hand-written config can carry '', and
   * `resolveSetting()` must treat the two identically.
   */
  public function testAnOverrideStoredAsAnEmptyStringFallsThroughToGlobal(): void {
    $builder = $this->builder([
      'table__system_override_on' => TRUE,
      'table__content_override_on' => TRUE,
      'table__system_style_value' => '',
      'table__system_padding_value' => '',
      'table__content_style_value' => '',
      'table__content_padding_value' => '',
      'table__style_value' => 'separated',
      'table__padding_value' => 'spacious',
    ]);

    $this->assertSame('separated', $builder->resolveSetting('apex_theme', 'system', 'style_value', 'default'));
    $this->assertSame('spacious', $builder->resolveSetting('apex_theme', 'system', 'padding_value', 'default'));
    $this->assertSame('separated', $builder->resolveSetting('apex_theme', 'content', 'style_value', 'default'));
    $this->assertSame('spacious', $builder->resolveSetting('apex_theme', 'content', 'padding_value', 'default'));

    // And the classes that carry it agree, because they read the same rule.
    $this->assertSame(
      ['apex-table', 'apex-table-system', 'apex-table--separated', 'apex-table--spacious'],
      $builder->buildClasses('apex_theme', 'system'),
    );
  }

  /**
   * A color left empty under an override inherits the global color.
   *
   * The override tabs promise values are copied from global, so an unfilled
   * context color must render as the global one.
   */
  public function testAnEmptyOverrideColorInheritsTheGlobalColor(): void {
    $css = $this->builder([
      'table__system_override_on' => TRUE,
      'table__system_bg_odd' => '#ff0000',
      'table__system_bg_even' => '',
      'table__bg_even' => '#405060',
    ], TRUE)->buildCssVariables('apex_theme', 'system');

    $this->assertStringContainsString('--apex-table-bg-odd: #ff0000', $css);
    $this->assertStringContainsString('--apex-table-bg-even: #405060', $css);
  }

  /**
   * Content colors are scoped so they can actually reach content tables.
   *
   * A content table's class sits on the field wrapper <div>, not the
   * <table>, so a variable block written against .apex-table cannot reach it.
   */
  public function testContentColorsAreScopedToASelectorContentTablesMatch(): void {
    $css = $this->builder([
      'table__bg_odd' => '#102030',
      'table__bg_even' => '#405060',
      'table__header_bg' => '#607080',
    ], TRUE)->buildCssVariables('apex_theme', 'content');

    $this->assertStringStartsWith('.apex-page .apex-table-content:is(.field, .apex-table-content--editor) table{', $css);
    $this->assertStringNotContainsString('.apex-page .apex-table{', $css);
    // Inherited from global with no content override in sight.
    $this->assertStringContainsString('--apex-table-bg-odd: #102030', $css);
    // A CKEditor table can use a header row, styled by
    // apex-table-global.css:277-281.
    $this->assertStringContainsString('--apex-table-header-bg: #607080', $css);
  }

  /**
   * Builds the service around a theme-settings map.
   *
   * @param array<string, mixed> $settings
   *   The theme-settings key => value map.
   * @param bool $passThroughColors
   *   TRUE to make the color sanitizer accept values unchanged, which is
   *   what the color assertions need; the default mock rejects everything.
   *
   * @return \Drupal\apex_table\Service\Table\TableStyleBuilder
   *   The service under test.
   */
  private function builder(array $settings, bool $passThroughColors = FALSE): TableStyleBuilder {
    $provider = $this->createMock(ThemeSettingsProvider::class);
    $provider->method('getSetting')->willReturnCallback(
      static fn(string $key, ?string $theme = NULL): mixed
        => $settings[$key] ?? NULL,
    );

    $sanitizer = $this->createMock(CssColorSanitizerInterface::class);
    if ($passThroughColors) {
      $sanitizer->method('sanitize')->willReturnCallback(
        static fn(string $value): ?string => $value,
      );
    }

    return new TableStyleBuilder($provider, $sanitizer);
  }

}
