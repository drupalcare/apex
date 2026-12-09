<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_layout_builder\Unit\Plugin\Layout;

use Drupal\apex\Service\Css\ApexInlineCssInjectorInterface;
use Drupal\apex_layout_builder\Plugin\Layout\ApexFourColumnLayout;
use Drupal\apex_layout_builder\Plugin\Layout\ApexLayoutBase;
use Drupal\apex_layout_builder\Plugin\Layout\ApexThreeColumnLayout;
use Drupal\apex_layout_builder\Plugin\Layout\ApexTwoColumnLayout;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\ImmutableConfig;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Core\Layout\LayoutDefinition;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the APEX Layout Builder column layouts' build() output.
 *
 * Pins the grid-column fr mapping per width key, the scoped padding/gap
 * custom properties, the per-breakpoint collapse class + injected media
 * query (including px->rem and clamping), and the extra-class allowlist.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(ApexTwoColumnLayout::class)]
#[CoversClass(ApexThreeColumnLayout::class)]
#[CoversClass(ApexFourColumnLayout::class)]
#[CoversClass(ApexLayoutBase::class)]
#[Group('apex_layout_builder')]
final class ApexColumnLayoutTest extends UnitTestCase {

  /**
   * The most recent CSS string passed to the inline injector.
   */
  private string $injectedCss = '';

  /**
   * Two-column width keys map to minmax() fr grid columns.
   */
  public function testTwoColumnWidthMapping(): void {
    $build = $this->makeTwoCol(['column_widths' => '2-1'])
      ->build($this->regions());

    $this->assertSame(
      '--apex-layout-builder-columns:minmax(0,2fr) minmax(0,1fr)',
      $build['#attributes']['style'],
    );
  }

  /**
   * Three-column width keys map to three minmax() fr grid columns.
   */
  public function testThreeColumnWidthMapping(): void {
    $build = $this->make(
      ApexThreeColumnLayout::class,
      ['column_widths' => '1-2-1'],
      [['a', 'b', 'c']],
    )->build($this->regions());

    $this->assertSame(
      '--apex-layout-builder-columns:minmax(0,1fr) minmax(0,2fr) minmax(0,1fr)',
      $build['#attributes']['style'],
    );
  }

  /**
   * Four-column width keys map to four minmax() fr grid columns.
   */
  public function testFourColumnWidthMapping(): void {
    $build = $this->make(
      ApexFourColumnLayout::class,
      ['column_widths' => '2-3-3-2'],
      [['a', 'b', 'c', 'd']],
    )->build($this->regions());

    $this->assertSame(
      '--apex-layout-builder-columns:minmax(0,2fr) minmax(0,3fr) '
      . 'minmax(0,3fr) minmax(0,2fr)',
      $build['#attributes']['style'],
    );
  }

  /**
   * With no configured width the two-column default is 50/50 (1-1).
   */
  public function testDefaultWidthIsEvenSplit(): void {
    $build = $this->makeTwoCol([])->build($this->regions());

    $this->assertSame(
      '--apex-layout-builder-columns:minmax(0,1fr) minmax(0,1fr)',
      $build['#attributes']['style'],
    );
    // The default breakpoint (992px) drives the collapse class + query.
    $this->assertContains(
      'apex-layout-builder-collapse--992',
      $build['#attributes']['class'],
    );
    $this->assertStringContainsString('@media(min-width:62rem)', $this->injectedCss);
  }

  /**
   * Padding, gap, breakpoint, and width compose into one style + media query.
   */
  public function testPaddingGapAndBreakpointComposition(): void {
    $build = $this->makeTwoCol([
      'column_widths' => '1-1',
      'padding_inline' => 24,
      'padding_block' => 12,
      'gap' => 8,
      'collapse_breakpoint' => 768,
    ])->build($this->regions());

    $this->assertSame(
      '--apex-layout-builder-padding-inline:24px'
      . ';--apex-layout-builder-padding-block:12px'
      . ';--apex-layout-builder-gap:8px'
      . ';--apex-layout-builder-columns:minmax(0,1fr) minmax(0,1fr)',
      $build['#attributes']['style'],
    );
    $this->assertContains(
      'apex-layout-builder-collapse--768',
      $build['#attributes']['class'],
    );
    $this->assertSame(
      '@media(min-width:48rem){'
      . '.apex-page .apex-layout-builder.apex-layout-builder-collapse--768{'
      . 'grid-template-columns:var(--apex-layout-builder-columns,1fr)'
      . '}}',
      $this->injectedCss,
    );
  }

  /**
   * An out-of-range breakpoint is clamped to the 1400px ceiling (87.5rem).
   */
  public function testBreakpointClampedToMaximum(): void {
    $build = $this->makeTwoCol([
      'column_widths' => '1-1',
      'collapse_breakpoint' => 5000,
    ])->build($this->regions());

    $this->assertContains(
      'apex-layout-builder-collapse--1400',
      $build['#attributes']['class'],
    );
    $this->assertStringContainsString('@media(min-width:87.5rem)', $this->injectedCss);
  }

  /**
   * Only allowlist-safe extra classes reach the section attributes.
   */
  public function testExtraClassSanitization(): void {
    $build = $this->makeTwoCol([
      'column_widths' => '1-1',
      'extra_class' => 'foo bar!! baz',
    ])->build($this->regions());

    $this->assertSame(
      ['foo', 'baz', 'apex-layout-builder-collapse--992'],
      $build['#attributes']['class'],
    );
  }

  /**
   * Only regions defined by the layout pass through, in definition order.
   */
  public function testDefinedRegionsPassThrough(): void {
    $layout = $this->make(
      ApexTwoColumnLayout::class,
      ['column_widths' => '1-1'],
      [['first', 'second']],
      ['first', 'second'],
    );

    $build = $layout->build([
      'second' => ['#markup' => 'B'],
      'first' => ['#markup' => 'A'],
      'ignored' => ['#markup' => 'X'],
    ]);

    $this->assertSame(['#markup' => 'A'], $build['first']);
    $this->assertSame(['#markup' => 'B'], $build['second']);
    $this->assertArrayNotHasKey('ignored', $build);
  }

  /**
   * The standard two-region set used by most build assertions.
   *
   * @return array<string, array<string, string>>
   *   Region name => render array.
   */
  private function regions(): array {
    return [
      'first' => ['#markup' => 'A'],
      'second' => ['#markup' => 'B'],
    ];
  }

  /**
   * Builds a configured two-column layout with a 2-region definition.
   *
   * @param array<string, mixed> $configuration
   *   The section configuration to apply.
   *
   * @return \Drupal\apex_layout_builder\Plugin\Layout\ApexTwoColumnLayout
   *   The plugin under test.
   */
  private function makeTwoCol(array $configuration): ApexTwoColumnLayout {
    return $this->make(
      ApexTwoColumnLayout::class,
      $configuration,
      [['first', 'second']],
    );
  }

  /**
   * Builds a layout plugin over a mocked definition and captured injector.
   *
   * @param class-string<\Drupal\apex_layout_builder\Plugin\Layout\ApexLayoutBase> $class
   *   The layout plugin class to instantiate.
   * @param array<string, mixed> $configuration
   *   The section configuration to apply.
   * @param array<int, array<int, string>> $iconMap
   *   The layout definition icon map (rows of region names).
   * @param array<int, string> $regionNames
   *   The region names the definition exposes.
   *
   * @return \Drupal\apex_layout_builder\Plugin\Layout\ApexLayoutBase
   *   The plugin under test.
   */
  private function make(
    string $class,
    array $configuration,
    array $iconMap,
    array $regionNames = ['first', 'second'],
  ): ApexLayoutBase {
    $definition = $this->createMock(LayoutDefinition::class);
    $definition->method('getIconMap')->willReturn($iconMap);
    $definition->method('getRegionNames')->willReturn($regionNames);
    $definition->method('getThemeHook')->willReturn('layout');
    $definition->method('getLibrary')->willReturn(NULL);

    $injector = $this->createMock(ApexInlineCssInjectorInterface::class);
    $injector->method('inject')->willReturnCallback(
      function (array &$attachments, string $css): void {
        $this->injectedCss = $css;
      },
    );

    // The site's default theme, where getDefaultBreakpoint() reads its
    // setting (see ApexLayoutBase::getDefaultBreakpoint()).
    $systemTheme = $this->createMock(ImmutableConfig::class);
    $systemTheme->method('get')->with('default')->willReturn('apex_theme');
    $configFactory = $this->createMock(ConfigFactoryInterface::class);
    $configFactory->method('get')->with('system.theme')
      ->willReturn($systemTheme);

    $settings = $this->createMock(ThemeSettingsProvider::class);
    $settings->method('getSetting')->willReturn(NULL);

    return new $class(
      $configuration,
      'apex_column_layout',
      $definition,
      $injector,
      $configFactory,
      $settings,
    );
  }

}
