<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_layout\Unit\Schema;

use Drupal\apex\Service\Breakpoint\SiteBreakpointServiceInterface;
use Drupal\apex_layout\ApexLayoutDefaults;
use Drupal\apex_layout\Service\Layout\LayoutCssGeneratorInterface;
use Drupal\apex_layout\Service\Layout\LayoutOptionsProvider;
use Drupal\apex_layout\Service\Layout\LayoutOptionsProviderInterface;
use Drupal\Tests\UnitTestCase;
use Drupal\Tests\apex_layout\Traits\LayoutSchemaTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Guards against default-value drift between schema and canonical owners.
 *
 * The layout defaults live on interface constants (the runtime source of
 * truth applied when a setting is unset). This test decodes the config
 * schema and asserts each `default_value` matches the owning constant, so a
 * future edit to one place without the other fails CI. It also pins the
 * breakpoint constant ladder (default / range) that both the CSS generator
 * and the settings form derive from.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(LayoutOptionsProviderInterface::class)]
#[CoversClass(LayoutCssGeneratorInterface::class)]
#[CoversClass(ApexLayoutDefaults::class)]
#[Group('apex_layout')]
final class SchemaDefaultsDriftTest extends UnitTestCase {

  use LayoutSchemaTrait;

  /**
   * Maps each schema setting key to its canonical owner constant value.
   *
   * @return array<string, array{0: string, 1: string}>
   *   Test cases keyed by setting name: [schema key, expected default].
   */
  public static function schemaDefaultProvider(): array {
    return [
      'top_2col' => [
        'layout__top_2col',
        LayoutOptionsProviderInterface::DEFAULT_TWO_COLUMNS,
      ],
      'top_3col' => [
        'layout__top_3col',
        LayoutOptionsProviderInterface::DEFAULT_THREE_COLUMNS,
      ],
      'main_2col' => [
        'layout__main_2col',
        LayoutOptionsProviderInterface::MAIN_TWO_COLUMNS_AUTO,
      ],
      'main_3col' => [
        'layout__main_3col',
        LayoutOptionsProviderInterface::DEFAULT_THREE_COLUMNS_MAIN,
      ],
      'bottom_2col' => [
        'layout__bottom_2col',
        LayoutOptionsProviderInterface::DEFAULT_TWO_COLUMNS,
      ],
      'bottom_3col' => [
        'layout__bottom_3col',
        LayoutOptionsProviderInterface::DEFAULT_THREE_COLUMNS,
      ],
      'bottom_4col' => [
        'layout__bottom_4col',
        LayoutOptionsProviderInterface::DEFAULT_FOUR_COLUMNS,
      ],
      'footer_2col' => [
        'layout__footer_2col',
        LayoutOptionsProviderInterface::DEFAULT_TWO_COLUMNS,
      ],
      'footer_3col' => [
        'layout__footer_3col',
        LayoutOptionsProviderInterface::DEFAULT_THREE_COLUMNS,
      ],
      'mobile_order' => [
        'layout__mobile_order',
        LayoutOptionsProviderInterface::DEFAULT_MOBILE_ORDER,
      ],
    ];
  }

  /**
   * Asserts a schema default matches the canonical owner constant.
   *
   * @param string $key
   *   The schema mapping key.
   * @param string $expected
   *   The canonical default from the owning interface constant.
   */
  #[DataProvider('schemaDefaultProvider')]
  public function testSchemaDefaultMatchesOwner(string $key, string $expected): void {
    $mapping = $this->layoutSchema();
    $this->assertArrayHasKey($key, $mapping, "Schema is missing key {$key}.");
    $this->assertArrayHasKey('default_value', $mapping[$key], "Schema key {$key} has no default_value.");
    $this->assertSame($expected, $mapping[$key]['default_value'], "Default drift for {$key}.");
  }

  /**
   * Every gated setting's reset default matches the schema default_value.
   *
   * The reset submit handler restores these when a toggle goes off, so a
   * schema edit that moved a default without moving the constant would leave
   * the reset writing a value the schema no longer calls the default.
   */
  public function testGatedDefaultsMatchSchema(): void {
    $mapping = $this->layoutSchema();

    foreach (ApexLayoutDefaults::gatedSettings() as $toggle => $gated) {
      $this->assertArrayHasKey($toggle, $mapping, "Schema is missing toggle {$toggle}.");

      foreach ($gated as $setting => $default) {
        // Scalar gate required on every keyed traversal.
        if (!is_string($setting)) {
          continue;
        }
        $this->assertArrayHasKey($setting, $mapping, "Schema is missing key {$setting}.");
        $this->assertArrayHasKey(
          'default_value',
          $mapping[$setting],
          "Schema key {$setting} has no default_value.",
        );
        $this->assertSame(
          $default,
          $mapping[$setting]['default_value'],
          "Reset default drift for {$setting}.",
        );
      }
    }
  }

  /**
   * The per-content-type toggles are declared in the schema under one name.
   *
   * ApexLayoutDefaults::perTypeToggleKey() is the single owner of that key
   * format; the reset handler, the form and LayoutCalculator all read it.
   */
  public function testPerTypeToggleKeysAreInSchema(): void {
    $mapping = $this->layoutSchema();

    foreach (LayoutOptionsProviderInterface::CONTAINER_REGIONS as $region) {
      $key = ApexLayoutDefaults::perTypeToggleKey($region);
      $this->assertArrayHasKey($key, $mapping, "Schema is missing key {$key}.");
      $this->assertSame(
        ApexLayoutDefaults::PER_TYPE_ON,
        $mapping[$key]['default_value'] ?? NULL,
        "Default drift for {$key}.",
      );
    }
  }

  /**
   * The service's form default and the reset's default are one implementation.
   *
   * A per-content-type override is restored to the value the form offers, so
   * the two must not be able to disagree.
   */
  public function testServiceDefaultLayoutDelegatesToOwner(): void {
    $provider = new LayoutOptionsProvider(
      $this->getStringTranslationStub(),
    );

    foreach (LayoutOptionsProviderInterface::CONTAINER_REGIONS as $region) {
      foreach ([1, 2, 3, 4] as $columnCount) {
        $this->assertSame(
          ApexLayoutDefaults::layoutFor($region, $columnCount),
          $provider->getDefaultLayout($region, $columnCount),
          "Default layout drift for {$region} at {$columnCount} columns.",
        );
      }
    }
  }

  /**
   * A per-content-type override key is recognized; a global one is not.
   *
   * The reset handler tells the two apart by shape, so this pins the boundary
   * that keeps the ungated site-wide layout selects out of the reset.
   */
  public function testPerTypeOverrideKeyRecognition(): void {
    $this->assertSame(
      2,
      ApexLayoutDefaults::perTypeOverrideColumnCount('main', 'layout__main_2col_article'),
    );
    $this->assertSame(
      4,
      ApexLayoutDefaults::perTypeOverrideColumnCount('bottom', 'layout__bottom_4col_page'),
    );
    $this->assertNull(
      ApexLayoutDefaults::perTypeOverrideColumnCount('main', 'layout__main_2col'),
    );
    $this->assertNull(
      ApexLayoutDefaults::perTypeOverrideColumnCount('main', 'layout__main_collapse_breakpoint'),
    );
    $this->assertNull(
      ApexLayoutDefaults::perTypeOverrideColumnCount('main', 'layout__footer_2col_article'),
    );
  }

  /**
   * The per-region breakpoint defaults all derive from one scalar owner.
   */
  public function testBreakpointDefaultsResolveToOwner(): void {
    foreach (LayoutCssGeneratorInterface::DEFAULT_BREAKPOINTS as $region => $px) {
      $this->assertSame(
        LayoutCssGeneratorInterface::DEFAULT_BREAKPOINT,
        $px,
        "Breakpoint default drift for region {$region}.",
      );
    }
  }

  /**
   * This module's breakpoint bounds are the parent's, not a copy.
   *
   * Asserts identity with the owner rather than a literal, so it goes red the
   * day someone re-declares a value here. The parent's own value is pinned by
   * `BreakpointBoundsHaveOneOwnerTest::testTheOwnerDeclaresTheDomain()`.
   */
  public function testBreakpointRangeBoundsDeriveFromTheParent(): void {
    $this->assertSame(
      SiteBreakpointServiceInterface::MIN_BREAKPOINT,
      LayoutCssGeneratorInterface::MIN_BREAKPOINT,
      'apex_layout must derive the collapse-breakpoint floor, not restate it.',
    );
    $this->assertSame(
      SiteBreakpointServiceInterface::MAX_BREAKPOINT,
      LayoutCssGeneratorInterface::MAX_BREAKPOINT,
      'apex_layout must derive the collapse-breakpoint ceiling.',
    );
  }

  /**
   * Every setting this module declares also declares a default.
   *
   * An undeclared `default_value` is not neutral: config validates an
   * out-of-range import, the form renders the clamped value, and posting it
   * back cannot restore what was imported. This covers the whole roster in the
   * Unit tier; `LayoutSettingsFormTest` only covers the breakpoints.
   */
  public function testEverySettingDeclaresADefault(): void {
    $all = $this->layoutSchema();
    $missing = $this->layoutSchemaKeysWithoutDefault();

    // Control: an empty $missing and a broken reader look the same otherwise.
    $this->assertNotEmpty($all, 'The schema declares settings to check.');
    $this->assertCount(
      count($all),
      $this->layoutSchemaDefaults(),
      'Every setting must declare a default_value. Missing: '
      . implode(', ', $missing) . '. An undeclared default lets an imported '
      . 'out-of-range value validate, render clamped, and become impossible '
      . 'to post back through the form that shows it.',
    );
  }

  /**
   * The schema states the same breakpoint bounds and default as the owner.
   *
   * The form's `#min`/`#max` and LayoutCssGenerator::clampBreakpoint() read
   * the constants directly; YAML cannot, so the schema restates the literals
   * and this pin fails when the two drift.
   */
  public function testBreakpointSchemaPinsTheOwningConstants(): void {
    $mapping = $this->layoutSchema();
    $ranges = $this->layoutSchemaRanges();

    foreach (array_keys(LayoutCssGeneratorInterface::DEFAULT_BREAKPOINTS) as $region) {
      $key = "layout__{$region}_collapse_breakpoint";

      $this->assertArrayHasKey($key, $mapping, "Schema is missing key {$key}.");
      $this->assertSame(
        LayoutCssGeneratorInterface::DEFAULT_BREAKPOINT,
        $mapping[$key]['default_value'] ?? NULL,
        "Default drift for {$key}.",
      );
      $this->assertArrayHasKey(
        $key,
        $ranges,
        "Schema key {$key} declares no Range.",
      );
      $this->assertSame(
        [
          'min' => LayoutCssGeneratorInterface::MIN_BREAKPOINT,
          'max' => LayoutCssGeneratorInterface::MAX_BREAKPOINT,
        ],
        $ranges[$key],
        "Range drift for {$key}.",
      );
    }
  }

}
