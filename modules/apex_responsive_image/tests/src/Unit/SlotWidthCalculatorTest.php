<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_responsive_image\Unit;

use PHPUnit\Framework\Attributes\Group;
use Drupal\apex_responsive_image\Service\Calculator\SlotWidthCalculator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests the SlotWidthCalculator service.
 *
 * @group apex_responsive_image
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(SlotWidthCalculator::class)]
#[Group('apex_responsive_image')]
final class SlotWidthCalculatorTest extends TestCase {

  /**
   * The calculator under test.
   *
   * @var \Drupal\apex_responsive_image\Service\Calculator\SlotWidthCalculator
   */
  private SlotWidthCalculator $calculator;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->calculator = new SlotWidthCalculator();
  }

  /**
   * Tests single region returns viewport-relative default and fixed at max.
   */
  public function testSingleRegion(): void {
    $result = $this->calculator->calculateSlotWidths(
      type: 'single',
      siteWidthPx: 1400,
      paddingInline: 16,
      containerGap: 24,
      fractions: [1],
      slotIndex: 0,
      collapseBreakpoint: 0,
      fullwidthOn: FALSE,
      paddingOffOn: FALSE,
      gapOffOn: FALSE,
    );

    self::assertCount(2, $result);

    // Default (mobile): viewport minus padding.
    self::assertSame(0, $result[0]['min_viewport']);
    self::assertSame('calc(100vw - 32px)', $result[0]['slot_width']);

    // At max container: 1400 - (2 x 16) = 1368.
    self::assertSame(1400, $result[1]['min_viewport']);
    self::assertSame('1368px', $result[1]['slot_width']);
  }

  /**
   * Tests single region with fullwidth enabled.
   */
  public function testSingleRegionFullwidth(): void {
    $result = $this->calculator->calculateSlotWidths(
      type: 'single',
      siteWidthPx: 1400,
      paddingInline: 16,
      containerGap: 24,
      fractions: [1],
      slotIndex: 0,
      collapseBreakpoint: 0,
      fullwidthOn: TRUE,
      paddingOffOn: FALSE,
      gapOffOn: FALSE,
    );

    self::assertCount(1, $result);
    self::assertSame('100vw', $result[0]['slot_width']);
  }

  /**
   * Tests single region with padding disabled.
   */
  public function testSingleRegionPaddingOff(): void {
    $result = $this->calculator->calculateSlotWidths(
      type: 'single',
      siteWidthPx: 1400,
      paddingInline: 16,
      containerGap: 24,
      fractions: [1],
      slotIndex: 0,
      collapseBreakpoint: 0,
      fullwidthOn: FALSE,
      paddingOffOn: TRUE,
      gapOffOn: FALSE,
    );

    self::assertCount(2, $result);

    // Padding off: viewport-relative is 100vw (no subtraction).
    self::assertSame('100vw', $result[0]['slot_width']);

    // At max container: full site width.
    self::assertSame(1400, $result[1]['min_viewport']);
    self::assertSame('1400px', $result[1]['slot_width']);
  }

  /**
   * Tests three-column grouped region (1-2-1 grid).
   */
  public function testThreeColumnGrouped(): void {
    // sidebar_first (slot 0) in 1-2-1 grid.
    $result = $this->calculator->calculateSlotWidths(
      type: 'grouped',
      siteWidthPx: 1400,
      paddingInline: 16,
      containerGap: 16,
      fractions: [1, 2, 1],
      slotIndex: 0,
      collapseBreakpoint: 992,
      fullwidthOn: FALSE,
      paddingOffOn: FALSE,
      gapOffOn: FALSE,
    );

    self::assertCount(2, $result);

    // Stacked (mobile): viewport minus padding.
    self::assertSame(0, $result[0]['min_viewport']);
    self::assertSame('calc(100vw - 32px)', $result[0]['slot_width']);

    // Multi-column: available = 1368, gaps = 2x16 = 32, usable = 1336.
    // Fraction 1/4 = 334.
    self::assertSame(992, $result[1]['min_viewport']);
    self::assertSame('334px', $result[1]['slot_width']);
  }

  /**
   * Tests content slot in three-column grouped region (1-2-1 grid).
   */
  public function testThreeColumnContentSlot(): void {
    $result = $this->calculator->calculateSlotWidths(
      type: 'grouped',
      siteWidthPx: 1400,
      paddingInline: 16,
      containerGap: 16,
      fractions: [1, 2, 1],
      slotIndex: 1,
      collapseBreakpoint: 992,
      fullwidthOn: FALSE,
      paddingOffOn: FALSE,
      gapOffOn: FALSE,
    );

    // Multi-column: usable = 1336, fraction 2/4 = 668.
    self::assertSame('668px', $result[1]['slot_width']);
  }

  /**
   * Tests grouped region with gap disabled.
   */
  public function testGroupedGapOff(): void {
    $result = $this->calculator->calculateSlotWidths(
      type: 'grouped',
      siteWidthPx: 1400,
      paddingInline: 16,
      containerGap: 16,
      fractions: [1, 2, 1],
      slotIndex: 0,
      collapseBreakpoint: 992,
      fullwidthOn: FALSE,
      paddingOffOn: FALSE,
      gapOffOn: TRUE,
    );

    // No gap subtracted: available = 1368, fraction 1/4 = 342.
    self::assertSame('342px', $result[1]['slot_width']);
  }

  /**
   * Tests two-column grouped region (3-1 grid).
   */
  public function testTwoColumnGrouped(): void {
    $result = $this->calculator->calculateSlotWidths(
      type: 'grouped',
      siteWidthPx: 1400,
      paddingInline: 16,
      containerGap: 16,
      fractions: [3, 1],
      slotIndex: 0,
      collapseBreakpoint: 992,
      fullwidthOn: FALSE,
      paddingOffOn: FALSE,
      gapOffOn: FALSE,
    );

    // Available = 1368, gaps = 1x16 = 16, usable = 1352.
    // Fraction 3/4 = 1014.
    self::assertSame('1014px', $result[1]['slot_width']);
  }

  /**
   * Tests equal four-column grouped region.
   */
  public function testFourColumnEqual(): void {
    $result = $this->calculator->calculateSlotWidths(
      type: 'grouped',
      siteWidthPx: 1400,
      paddingInline: 16,
      containerGap: 16,
      fractions: [1, 1, 1, 1],
      slotIndex: 2,
      collapseBreakpoint: 768,
      fullwidthOn: FALSE,
      paddingOffOn: FALSE,
      gapOffOn: FALSE,
    );

    // Available = 1368, gaps = 3x16 = 48, usable = 1320.
    // Fraction 1/4 = 330.
    self::assertSame('330px', $result[1]['slot_width']);
    self::assertSame(768, $result[1]['min_viewport']);
  }

  /**
   * Tests per-content-type width override.
   */
  public function testContentTypeWidthOverride(): void {
    // Article content type has 1200px width.
    $result = $this->calculator->calculateSlotWidths(
      type: 'grouped',
      siteWidthPx: 1200,
      paddingInline: 16,
      containerGap: 16,
      fractions: [1, 2, 1],
      slotIndex: 1,
      collapseBreakpoint: 992,
      fullwidthOn: FALSE,
      paddingOffOn: FALSE,
      gapOffOn: FALSE,
    );

    // Available = 1200 - 32 = 1168, gaps = 32, usable = 1136.
    // Fraction 2/4 = 568.
    self::assertSame('568px', $result[1]['slot_width']);
  }

  /**
   * Tests single sibling grouped region (only one slot populated).
   */
  public function testSingleSiblingGrouped(): void {
    $result = $this->calculator->calculateSlotWidths(
      type: 'grouped',
      siteWidthPx: 1400,
      paddingInline: 16,
      containerGap: 16,
      fractions: [1],
      slotIndex: 0,
      collapseBreakpoint: 768,
      fullwidthOn: FALSE,
      paddingOffOn: FALSE,
      gapOffOn: FALSE,
    );

    // Single sibling: viewport-relative default, fixed at max container.
    self::assertCount(2, $result);
    self::assertSame('calc(100vw - 32px)', $result[0]['slot_width']);
    self::assertSame(1400, $result[1]['min_viewport']);
    self::assertSame('1368px', $result[1]['slot_width']);
  }

  /**
   * An uncapped single region never switches to a fixed px width.
   *
   * A site width of 0 means full fluid: the container is 100% of the viewport
   * at every size, so there is no site-width breakpoint to switch at. The
   * fixed branch would have emitted '-32px' from a site width of 0.
   */
  public function testUncappedSingleRegion(): void {
    $result = $this->calculator->calculateSlotWidths(
      type: 'single',
      siteWidthPx: 0,
      paddingInline: 16,
      containerGap: 24,
      fractions: [1],
      slotIndex: 0,
      collapseBreakpoint: 0,
      fullwidthOn: FALSE,
      paddingOffOn: FALSE,
      gapOffOn: FALSE,
    );

    self::assertCount(1, $result);
    self::assertSame(0, $result[0]['min_viewport']);
    self::assertSame('calc(100vw - 32px)', $result[0]['slot_width']);
  }

  /**
   * An uncapped single region with padding off is plain 100vw.
   */
  public function testUncappedSingleRegionPaddingOff(): void {
    $result = $this->calculator->calculateSlotWidths(
      type: 'single',
      siteWidthPx: 0,
      paddingInline: 16,
      containerGap: 24,
      fractions: [1],
      slotIndex: 0,
      collapseBreakpoint: 0,
      fullwidthOn: FALSE,
      paddingOffOn: TRUE,
      gapOffOn: FALSE,
    );

    self::assertCount(1, $result);
    self::assertSame('100vw', $result[0]['slot_width']);
  }

  /**
   * An uncapped multi-column slot takes its share of the viewport.
   */
  public function testUncappedGroupedRegion(): void {
    // sidebar_first (slot 0) in a 1-2-1 grid.
    $result = $this->calculator->calculateSlotWidths(
      type: 'grouped',
      siteWidthPx: 0,
      paddingInline: 16,
      containerGap: 16,
      fractions: [1, 2, 1],
      slotIndex: 0,
      collapseBreakpoint: 992,
      fullwidthOn: FALSE,
      paddingOffOn: FALSE,
      gapOffOn: FALSE,
    );

    self::assertCount(2, $result);

    // Stacked: only the padding comes off, as in the capped case.
    self::assertSame(0, $result[0]['min_viewport']);
    self::assertSame('calc(100vw - 32px)', $result[0]['slot_width']);

    // Multi-column: padding 32 + gaps (2 x 16) = 48 off, then 1/4 of it.
    self::assertSame(992, $result[1]['min_viewport']);
    self::assertSame('calc((100vw - 64px) * 0.25)', $result[1]['slot_width']);
  }

  /**
   * An uncapped multi-column slot with padding and gap off drops the calc.
   */
  public function testUncappedGroupedRegionNoDeductions(): void {
    $result = $this->calculator->calculateSlotWidths(
      type: 'grouped',
      siteWidthPx: 0,
      paddingInline: 16,
      containerGap: 16,
      fractions: [1, 2, 1],
      slotIndex: 1,
      collapseBreakpoint: 992,
      fullwidthOn: FALSE,
      paddingOffOn: TRUE,
      gapOffOn: TRUE,
    );

    self::assertSame('100vw', $result[0]['slot_width']);
    self::assertSame('calc(100vw * 0.5)', $result[1]['slot_width']);
  }

  /**
   * An uncapped repeating fraction is rounded, not emitted at full precision.
   */
  public function testUncappedGroupedRegionRoundsTheShare(): void {
    $result = $this->calculator->calculateSlotWidths(
      type: 'grouped',
      siteWidthPx: 0,
      paddingInline: 16,
      containerGap: 16,
      fractions: [2, 1],
      slotIndex: 0,
      collapseBreakpoint: 768,
      fullwidthOn: FALSE,
      paddingOffOn: FALSE,
      gapOffOn: FALSE,
    );

    // Padding 32 + one 16px gap = 48 off, then 2/3 of it.
    self::assertSame('calc((100vw - 48px) * 0.6667)', $result[1]['slot_width']);
  }

  /**
   * Full width still wins over an uncapped site width.
   */
  public function testUncappedFullwidthStaysOneEntry(): void {
    $result = $this->calculator->calculateSlotWidths(
      type: 'grouped',
      siteWidthPx: 0,
      paddingInline: 16,
      containerGap: 16,
      fractions: [1, 1],
      slotIndex: 0,
      collapseBreakpoint: 768,
      fullwidthOn: TRUE,
      paddingOffOn: FALSE,
      gapOffOn: FALSE,
    );

    self::assertCount(1, $result);
    self::assertSame('100vw', $result[0]['slot_width']);
  }

}
