<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_layout\Unit\Service\Layout;

use Drupal\apex\Service\Width\ResolvedWidth;
use Drupal\apex\Service\Width\ResolvedWidthProviderInterface;
use Drupal\apex_layout\Service\Layout\LayoutCssGenerator;
use Drupal\apex_layout\Service\Layout\LayoutCssGeneratorInterface;
use Drupal\apex_layout\Service\Layout\LayoutOptionsProviderInterface;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Locks the query contract of the layout CSS generator.
 *
 * 1. Every rule targets .apex-*__inner, which is the element carrying the
 *    apex-container query context. An element cannot query the container it
 *    is, so these rules must be viewport @media; an `@container` here would
 *    silently kill every multi-column layout.
 * 2. The thresholds are width-aware. The inner is min(100%, site-width), so a
 *    resolved width below a region's breakpoint means the grid-activation
 *    block is omitted and the collapsed rules have no query. Two opt-outs
 *    keep the plain @media: an uncapped width (0) and a full-width region.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(LayoutCssGenerator::class)]
#[Group('apex_layout')]
final class LayoutCssGeneratorTest extends UnitTestCase {

  /**
   * The theme name used across the assertions.
   */
  private const THEME = 'apex_theme';

  /**
   * A site width comfortably above the default 992px breakpoint.
   */
  private const WIDE_PX = 1400.0;

  /**
   * A site width below the default 992px breakpoint.
   */
  private const NARROW_PX = 900.0;

  /**
   * Builds a generator whose settings provider returns the given map.
   *
   * @param array<string, mixed> $settings
   *   Setting key => value. Unlisted keys resolve to NULL (unset default).
   * @param \Drupal\apex\Service\Width\ResolvedWidth|null $width
   *   The resolved site width, or NULL for a wide uncollapsed default.
   *
   * @return \Drupal\apex_layout\Service\Layout\LayoutCssGenerator
   *   The generator under test.
   */
  private function generator(
    array $settings = [],
    ?ResolvedWidth $width = NULL,
  ): LayoutCssGenerator {
    $provider = $this->createMock(ThemeSettingsProvider::class);
    $provider->method('getSetting')
      ->willReturnCallback(
        static fn (string $key): mixed => $settings[$key] ?? NULL,
      );

    $widthProvider = $this->createMock(ResolvedWidthProviderInterface::class);
    $widthProvider->method('getResolvedWidth')
      ->willReturn($width ?? new ResolvedWidth(self::WIDE_PX));

    return new LayoutCssGenerator($provider, $widthProvider);
  }

  /**
   * A non-default mobile order, whatever the shipped default happens to be.
   *
   * @return string
   *   A mobile order value that triggers the reorder block.
   */
  private function nonDefaultMobileOrder(): string {
    return LayoutOptionsProviderInterface::DEFAULT_MOBILE_ORDER === 'left-right-main'
      ? 'right-left-main'
      : 'left-right-main';
  }

  /**
   * Grid-activation rules use the viewport, never a container self-query.
   */
  public function testCollapseCssUsesMediaQuery(): void {
    $css = $this->generator()->buildCollapseCss(self::THEME);

    $this->assertStringContainsString('@media(min-width:', $css);
    $this->assertStringNotContainsString('@container', $css);
  }

  /**
   * With collapse order off, no collapse grid is emitted.
   */
  public function testCollapseOrderOffEmitsNoGrid(): void {
    $css = $this->generator()->buildCollapseCss(self::THEME);

    $this->assertStringNotContainsString('apex-layout__collapse-order', $css);
  }

  /**
   * The collapse grid stops at each region's own breakpoint, never main's.
   *
   * It used to run to a static 87.5rem, hiding the owner's split on
   * 992-1400px screens above the default 992px breakpoint.
   */
  public function testCollapseOrderEndsAtEachRegionBreakpoint(): void {
    $css = $this->generator([
      'layout__collapse_on' => TRUE,
      'layout__footer_collapse_breakpoint' => 1400,
    ])->buildCollapseCss(self::THEME);

    // 992px default: 62rem less the max-width offset.
    $default = '@media(min-width:36rem) and (max-width:61.99875rem){';
    foreach (['top', 'bottom'] as $region) {
      $this->assertStringContainsString(
        $default . '#apex-page.apex-layout__collapse-order .apex-active-3 .apex-' . $region . '__inner{',
        $css,
        "The $region collapse grid does not end at its breakpoint.",
      );
    }
    $this->assertStringContainsString(
      '@media(min-width:36rem) and (max-width:87.49875rem){#apex-page.apex-layout__collapse-order .apex-active-3 .apex-footer__inner{',
      $css,
    );
    $this->assertStringContainsString('.apex-active-4 .apex-bottom__inner{', $css);
    $this->assertStringNotContainsString('.apex-active-4 .apex-top__inner', $css);
    $this->assertStringNotContainsString('.apex-main__inner{display:grid', $css);
    $this->assertStringNotContainsString('87.4988rem){#apex-page', $css);
  }

  /**
   * A region the site width can never widen past keeps the grid from 36rem up.
   */
  public function testAlwaysCollapsedRegionKeepsCollapseGridUnbounded(): void {
    $css = $this->generator(
      ['layout__collapse_on' => TRUE],
      new ResolvedWidth(self::NARROW_PX),
    )->buildCollapseCss(self::THEME);

    $this->assertStringContainsString(
      '@media(min-width:36rem){#apex-page.apex-layout__collapse-order .apex-active-3 .apex-top__inner{',
      $css,
    );
    $this->assertStringNotContainsString('max-width:61.99875rem){#apex-page', $css);
  }

  /**
   * Mobile-order reordering uses the viewport, never a container self-query.
   */
  public function testMobileOrderCssUsesMediaQuery(): void {
    $css = $this->generator(
      ['layout__mobile_order' => $this->nonDefaultMobileOrder()],
    )->buildCollapseCss(self::THEME);

    $this->assertStringContainsString('@media(max-width:', $css);
    $this->assertStringNotContainsString('@container', $css);
  }

  /**
   * Header responsive collapse uses the viewport, never a self-query.
   */
  public function testHeaderResponsiveCssUsesMediaQuery(): void {
    $css = $this->generator(['style__header_layout' => 'default-center'])
      ->buildHeaderResponsiveCss(self::THEME);

    $this->assertStringContainsString('@media(max-width:', $css);
    $this->assertStringNotContainsString('@container', $css);
  }

  /**
   * A site width below the breakpoint never activates that region's columns.
   */
  public function testNarrowSiteWidthDropsGridActivation(): void {
    $css = $this->generator([], new ResolvedWidth(self::NARROW_PX))
      ->buildCollapseCss(self::THEME);

    $this->assertSame('', $css);
  }

  /**
   * Only the regions whose breakpoint the width misses lose their columns.
   */
  public function testNarrowSiteWidthIsPerRegion(): void {
    // Main sits above the 900px width, top sits below it.
    $css = $this->generator(
      [
        'layout__main_collapse_breakpoint' => 1200,
        'layout__top_collapse_breakpoint' => 768,
      ],
      new ResolvedWidth(self::NARROW_PX),
    )->buildCollapseCss(self::THEME);

    $this->assertStringNotContainsString('.apex-main__inner.apex-grid{', $css);
    $this->assertStringContainsString('.apex-top__inner.apex-grid{', $css);
  }

  /**
   * A rem site width converts before it is compared to the px threshold.
   */
  public function testRemSiteWidthConvertsBeforeComparison(): void {
    // 40rem = 640px, below the default 992px breakpoint.
    $css = $this->generator(
      [],
      new ResolvedWidth(40.0, ResolvedWidth::UNIT_REM),
    )->buildCollapseCss(self::THEME);

    $this->assertSame('', $css);
  }

  /**
   * An uncapped site width leaves the inner viewport-wide: plain @media.
   */
  public function testUncappedSiteWidthKeepsViewportQuery(): void {
    $css = $this->generator([], new ResolvedWidth(0.0))
      ->buildCollapseCss(self::THEME);

    $this->assertStringContainsString('@media(min-width:', $css);
    $this->assertStringContainsString('.apex-main__inner.apex-grid{', $css);
  }

  /**
   * A full-width region drops the cap, so its collapse stays viewport-driven.
   */
  public function testFullWidthRegionKeepsViewportQuery(): void {
    $css = $this->generator(
      ['width__main_container_fullwidth_on' => TRUE],
      new ResolvedWidth(self::NARROW_PX),
    )->buildCollapseCss(self::THEME);

    $this->assertStringContainsString('.apex-main__inner.apex-grid{', $css);
    $this->assertStringContainsString('@media(min-width:', $css);
    // The other regions are capped and stay collapsed.
    $this->assertStringNotContainsString('.apex-top__inner.apex-grid{', $css);
  }

  /**
   * Mobile order is unconditional when main can never leave the collapse.
   */
  public function testNarrowSiteWidthEmitsMobileOrderUnconditionally(): void {
    $css = $this->generator(
      ['layout__mobile_order' => $this->nonDefaultMobileOrder()],
      new ResolvedWidth(self::NARROW_PX),
    )->buildCollapseCss(self::THEME);

    $this->assertStringContainsString(
      '.apex-main__inner .apex-main__slot--sidebar-1{grid-area:first}',
      $css,
    );
    $this->assertStringNotContainsString('@media', $css);
  }

  /**
   * Header stacking is unconditional when the header inner is always narrow.
   */
  public function testNarrowSiteWidthEmitsHeaderStackingUnconditionally(): void {
    $css = $this->generator(
      ['style__header_layout' => 'default-stacked'],
      new ResolvedWidth(self::NARROW_PX),
    )->buildHeaderResponsiveCss(self::THEME);

    $this->assertStringContainsString(
      '.apex-header__inner.apex-header--layout-default-stacked{',
      $css,
    );
    $this->assertStringNotContainsString('@media', $css);
  }

  /**
   * A full-width header keeps its viewport query however narrow the site is.
   */
  public function testFullWidthHeaderKeepsViewportQuery(): void {
    $css = $this->generator(
      [
        'style__header_layout' => 'default-center',
        'width__header_fullwidth_on' => TRUE,
      ],
      new ResolvedWidth(self::NARROW_PX),
    )->buildHeaderResponsiveCss(self::THEME);

    $this->assertStringContainsString('@media(max-width:', $css);
  }

  /**
   * A width exactly at the breakpoint still activates the columns.
   *
   * Grid activation is min-width, so the boundary belongs to multi-column;
   * an off-by-one here would collapse a site width that exactly matches its
   * own breakpoint.
   */
  public function testWidthExactlyAtBreakpointStaysMultiColumn(): void {
    $breakpoint = LayoutCssGeneratorInterface::DEFAULT_BREAKPOINT;
    $css = $this->generator([], new ResolvedWidth((float) $breakpoint))
      ->buildCollapseCss(self::THEME);

    $this->assertStringContainsString('.apex-main__inner.apex-grid{', $css);
  }

}
