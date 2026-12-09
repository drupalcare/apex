<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_responsive_image\Unit\Service\Builder;

use Drupal\apex_responsive_image\Service\Builder\ResponsiveSizesBuilder;
use Drupal\apex_responsive_image\Service\Calculator\SlotWidthCalculatorInterface;
use Drupal\apex_responsive_image\Service\Context\RegionContextTrackerInterface;
use Drupal\apex_responsive_image\Service\Resolver\LayoutContextResolverInterface;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the sizes-attribute formatting from calculated slot widths.
 *
 * Covers the empty-region fallback, the empty/single/multiple breakpoint
 * formatting (px → rem media conditions, trailing-zero trimming, default
 * appended last), and the tracker fallback when no populated regions are
 * passed. The slot-width maths itself lives in SlotWidthCalculator (tested
 * separately) and is mocked here.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(ResponsiveSizesBuilder::class)]
#[Group('apex_responsive_image')]
final class ResponsiveSizesBuilderTest extends UnitTestCase {

  /**
   * An empty region short-circuits to the 100vw fallback.
   */
  public function testEmptyRegionReturnsFallback(): void {
    $builder = new ResponsiveSizesBuilder(
      $this->createMock(RegionContextTrackerInterface::class),
      $this->createMock(LayoutContextResolverInterface::class),
      $this->createMock(SlotWidthCalculatorInterface::class),
    );

    $this->assertSame('100vw', $builder->buildSizesAttribute(''));
  }

  /**
   * No calculated breakpoints fall back to 100vw.
   */
  public function testNoBreakpointsReturnsFallback(): void {
    $this->assertSame(
      '100vw',
      $this->sizes('content', ['content'], []),
    );
  }

  /**
   * A single breakpoint returns just its slot width (no media condition).
   */
  public function testSingleBreakpointReturnsSlotWidth(): void {
    $this->assertSame(
      '50vw',
      $this->sizes('content', ['content'], [
        ['min_viewport' => 0, 'slot_width' => '50vw'],
      ]),
    );
  }

  /**
   * Multiple breakpoints render as media conditions with the default last.
   */
  public function testMultipleBreakpointsRenderMediaConditions(): void {
    // 1024px / 16 = 64rem.
    $result = $this->sizes('main', ['main'], [
      ['min_viewport' => 0, 'slot_width' => '100vw'],
      ['min_viewport' => 1024, 'slot_width' => '640px'],
    ]);

    $this->assertSame('(min-width: 64rem) 640px, 100vw', $result);
  }

  /**
   * Fractional rem breakpoints trim trailing zeros and keep ascending order.
   */
  public function testFractionalRemBreakpoints(): void {
    // 600/16 = 37.5rem, 1200/16 = 75rem.
    $result = $this->sizes('main', ['main'], [
      ['min_viewport' => 0, 'slot_width' => '100vw'],
      ['min_viewport' => 600, 'slot_width' => '300px'],
      ['min_viewport' => 1200, 'slot_width' => '600px'],
    ]);

    $this->assertSame(
      '(min-width: 37.5rem) 300px, (min-width: 75rem) 600px, 100vw',
      $result,
    );
  }

  /**
   * With no regions passed, the tracker's populated regions are used.
   */
  public function testTrackerFallbackSuppliesPopulatedRegions(): void {
    $tracker = $this->createMock(RegionContextTrackerInterface::class);
    $tracker->method('getPopulatedRegions')->willReturn(['main']);

    $resolver = $this->createMock(LayoutContextResolverInterface::class);
    // The resolver must receive the tracker-supplied regions verbatim.
    $resolver->expects($this->once())
      ->method('resolve')
      ->with('main', ['main'])
      ->willReturn($this->context());

    $calculator = $this->createMock(SlotWidthCalculatorInterface::class);
    $calculator->method('calculateSlotWidths')->willReturn([
      ['min_viewport' => 0, 'slot_width' => '25vw'],
    ]);

    $builder = new ResponsiveSizesBuilder($tracker, $resolver, $calculator);

    $this->assertSame('25vw', $builder->buildSizesAttribute('main'));
  }

  /**
   * The caller's cacheability object reaches the resolver unchanged.
   *
   * That is how the resolved site width's cache tags end up on the markup
   * carrying the sizes attribute.
   */
  public function testCacheabilityIsPassedToTheResolver(): void {
    $cacheability = new CacheableMetadata();

    $resolver = $this->createMock(LayoutContextResolverInterface::class);
    $resolver->expects($this->once())
      ->method('resolve')
      ->with('main', ['main'], $this->identicalTo($cacheability))
      ->willReturn($this->context());

    $calculator = $this->createMock(SlotWidthCalculatorInterface::class);
    $calculator->method('calculateSlotWidths')->willReturn([
      ['min_viewport' => 0, 'slot_width' => '100vw'],
    ]);

    $builder = new ResponsiveSizesBuilder(
      $this->createMock(RegionContextTrackerInterface::class),
      $resolver,
      $calculator,
    );

    $builder->buildSizesAttribute('main', ['main'], $cacheability);
  }

  /**
   * Runs buildSizesAttribute() with a mocked resolver/calculator chain.
   *
   * @param string $region
   *   The region name.
   * @param array<int, string> $populated
   *   The populated-regions argument.
   * @param array<array{min_viewport: int, slot_width: string}> $breakpoints
   *   The breakpoints the calculator returns.
   *
   * @return string
   *   The formatted sizes attribute.
   */
  private function sizes(string $region, array $populated, array $breakpoints): string {
    $resolver = $this->createMock(LayoutContextResolverInterface::class);
    $resolver->method('resolve')->willReturn($this->context());

    $calculator = $this->createMock(SlotWidthCalculatorInterface::class);
    $calculator->method('calculateSlotWidths')->willReturn($breakpoints);

    $builder = new ResponsiveSizesBuilder(
      $this->createMock(RegionContextTrackerInterface::class),
      $resolver,
      $calculator,
    );

    return $builder->buildSizesAttribute($region, $populated);
  }

  /**
   * Provides a dummy layout context (values are irrelevant to formatting).
   *
   * @return array<string, mixed>
   *   A context array with every key the builder reads.
   */
  private function context(): array {
    return [
      'type' => 'full',
      'site_width_px' => 1400,
      'padding_inline' => 16,
      'container_gap' => 24,
      'fractions' => [1],
      'slot_index' => 0,
      'collapse_breakpoint' => 768,
      'fullwidth_on' => FALSE,
      'padding_off_on' => FALSE,
      'gap_off_on' => FALSE,
    ];
  }

}
