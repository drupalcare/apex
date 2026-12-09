<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_block\Unit;

use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex_block\Service\BlockTitleVisibility\BlockTitleVisibilityMigrator;
use Drupal\apex_block\Service\BlockTitleVisibility\BlockTitleVisibilityMigratorInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Pins the two directions of the `label_display` <-> visibility contract.
 *
 * The forward direction (mode -> label_display) is a constant map and the
 * reverse (label_display -> mode) is visibilityFromLabelDisplay(). Both used
 * to be written out more than once: the reverse mapping existed in three
 * places and the three disagreed on NULL, so the block form offered a mode the
 * page had never rendered. These tests fail if either drifts.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_block')]
final class LabelDisplayMappingTest extends UnitTestCase {

  /**
   * Builds a migrator with every dependency mocked.
   *
   * VisibilityFromLabelDisplay() is pure — it reads none of them — so a bare
   * mock is enough and keeps this a Unit test.
   *
   * @return \Drupal\apex_block\Service\BlockTitleVisibility\BlockTitleVisibilityMigrator
   *   The migrator under test.
   */
  private function migrator(): BlockTitleVisibilityMigrator {
    return new BlockTitleVisibilityMigrator(
      $this->createMock(EntityTypeManagerInterface::class),
      $this->createMock(ConfigFactoryInterface::class),
      $this->createMock(ThemeDetectionServiceInterface::class),
    );
  }

  /**
   * Every shape core produces resolves to the documented mode.
   *
   * @return list<array{mixed, string}>
   *   Pairs of a `label_display` value and the expected visibility mode.
   */
  public static function labelDisplayCases(): array {
    return [
      // The stored string core writes when the title is displayed.
      ['visible', BlockTitleVisibilityMigratorInterface::VISIBILITY_VISIBLE],
      // The boolean a block form's '#default_value' carries.
      [TRUE, BlockTitleVisibilityMigratorInterface::VISIBILITY_VISIBLE],
      ['1', BlockTitleVisibilityMigratorInterface::VISIBILITY_VISIBLE],
      // The stored string core writes when it is not displayed.
      ['0', BlockTitleVisibilityMigratorInterface::VISIBILITY_HIDDEN],
      [FALSE, BlockTitleVisibilityMigratorInterface::VISIBILITY_HIDDEN],
      // NULL is the non-destructive reading, and the one the render path has
      // always produced. It is what the pre-2026-08-13 bug left behind.
      [NULL, BlockTitleVisibilityMigratorInterface::VISIBILITY_HIDDEN],
      // A mode stored by this module round-trips.
      [
        BlockTitleVisibilityMigratorInterface::VISIBILITY_HIDDEN,
        BlockTitleVisibilityMigratorInterface::VISIBILITY_HIDDEN,
      ],
      // Anything unrecognized errs towards showing the title.
      ['nonsense', BlockTitleVisibilityMigratorInterface::VISIBILITY_VISIBLE],
    ];
  }

  /**
   * The reverse mapping resolves every shape core produces.
   *
   * @param mixed $labelDisplay
   *   The core `label_display` value.
   * @param string $expected
   *   The expected visibility mode.
   */
  #[DataProvider('labelDisplayCases')]
  public function testVisibilityFromLabelDisplay(mixed $labelDisplay, string $expected): void {
    $this->assertSame($expected, $this->migrator()->visibilityFromLabelDisplay($labelDisplay));
  }

  /**
   * Every visibility mode has a `label_display` answer.
   *
   * SyncLabelDisplayValidate() returns early on a mode that is not a key of
   * the map, which would silently leave core's value NULL again — the exact
   * failure this whole contract exists to stop. So a mode may never be added
   * without adding its mapping.
   */
  public function testEveryVisibilityModeIsMapped(): void {
    $modes = [
      BlockTitleVisibilityMigratorInterface::VISIBILITY_VISIBLE,
      BlockTitleVisibilityMigratorInterface::VISIBILITY_HIDDEN,
      BlockTitleVisibilityMigratorInterface::VISIBILITY_NONE,
    ];

    foreach ($modes as $mode) {
      $this->assertArrayHasKey(
        $mode,
        BlockTitleVisibilityMigratorInterface::LABEL_DISPLAY_BY_VISIBILITY,
        "visibility mode '{$mode}' has no label_display mapping",
      );
    }

    $this->assertCount(
      count($modes),
      BlockTitleVisibilityMigratorInterface::LABEL_DISPLAY_BY_VISIBILITY,
      'the map carries a mode that is not a VISIBILITY_* constant',
    );
  }

  /**
   * Round-tripping a mode through both maps never loses "is it rendered?".
   *
   * 'visually_hidden' and 'none' both mean "not displayed" to core, so they
   * collapse to the same `label_display`; what must hold is that a mode which
   * core calls visible comes back visible, and one core calls hidden does not
   * come back visible.
   */
  public function testRoundTripPreservesWhetherCoreCallsItVisible(): void {
    $migrator = $this->migrator();

    foreach (BlockTitleVisibilityMigratorInterface::LABEL_DISPLAY_BY_VISIBILITY as $mode => $labelDisplay) {
      $back = $migrator->visibilityFromLabelDisplay($labelDisplay);
      $wasVisible = $mode === BlockTitleVisibilityMigratorInterface::VISIBILITY_VISIBLE;
      $isVisible = $back === BlockTitleVisibilityMigratorInterface::VISIBILITY_VISIBLE;

      $this->assertSame($wasVisible, $isVisible, "mode '{$mode}' changed visibility on round trip");
    }
  }

}
