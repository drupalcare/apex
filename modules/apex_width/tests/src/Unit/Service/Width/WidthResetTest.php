<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_width\Unit\Service\Width;

use Drupal\apex_width\Service\Width\WidthCalculator;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Entity\Query\QueryInterface;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the bulk reset paths behind the two "enable custom widths" toggles.
 *
 * The two toggles deliberately behave differently, and these tests lock that
 * asymmetry in place:
 *
 * - Per-content-type widths are CONFIG (apex_type_width, one per bundle,
 *   present in a config export). Turning the toggle off resets them, which is
 *   recoverable, so deleteAllBundleWidths() is called straight from the
 *   theme-settings submit handler.
 * - Per-node widths are CONTENT (apex_node_width, one row per node, absent
 *   from a config export). They are never cleared as a side effect: the toggle
 *   locks while countNodeWidths() is non-zero, and deleteAllNodeWidths() runs
 *   only from an explicit confirm form. It chunks its deletes because the row
 *   count is unbounded.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(WidthCalculator::class)]
#[Group('apex_width')]
final class WidthResetTest extends UnitTestCase {

  /**
   * Every stored bundle width is deleted and the count is reported back.
   */
  public function testDeleteAllBundleWidthsDeletesEveryEntity(): void {
    $entities = [
      'article' => $this->createMock(EntityInterface::class),
      'page' => $this->createMock(EntityInterface::class),
    ];

    $storage = $this->createMock(EntityStorageInterface::class);
    $storage->method('loadMultiple')->willReturn($entities);
    $storage->expects($this->once())->method('delete')->with($entities);

    $calculator = $this->calculator(typeWidthStorage: $storage);

    $this->assertSame(2, $calculator->deleteAllBundleWidths());
  }

  /**
   * With nothing stored, no delete is issued and the count is zero.
   */
  public function testDeleteAllBundleWidthsIsANoOpWhenEmpty(): void {
    $storage = $this->createMock(EntityStorageInterface::class);
    $storage->method('loadMultiple')->willReturn([]);
    $storage->expects($this->never())->method('delete');

    $calculator = $this->calculator(typeWidthStorage: $storage);

    $this->assertSame(0, $calculator->deleteAllBundleWidths());
  }

  /**
   * The per-node count is what locks the toggle, so it must be exact.
   */
  public function testCountNodeWidthsReturnsTheQueryCount(): void {
    $calculator = $this->calculator(
      nodeWidthStorage: $this->nodeWidthStorage(3, [])
    );

    $this->assertSame(3, $calculator->countNodeWidths());
  }

  /**
   * A site where no node overrides the width reports zero, not a false lock.
   */
  public function testCountNodeWidthsReturnsZeroWhenNoneStored(): void {
    $calculator = $this->calculator(
      nodeWidthStorage: $this->nodeWidthStorage(0, [])
    );

    $this->assertSame(0, $calculator->countNodeWidths());
  }

  /**
   * Node widths are deleted in bounded chunks, never all loaded at once.
   */
  public function testDeleteAllNodeWidthsChunksItsDeletes(): void {
    // 120 rows against the chunk size of 50 means 3 passes: 50, 50, 20.
    $ids = range(1, 120);
    $storage = $this->nodeWidthStorage(120, $ids);

    $loadedSizes = [];
    $storage->method('loadMultiple')->willReturnCallback(
      static function (?array $chunk) use (&$loadedSizes): array {
        $loadedSizes[] = count($chunk ?? []);
        return array_fill_keys($chunk ?? [], NULL);
      }
    );
    $storage->expects($this->exactly(3))->method('delete');

    $calculator = $this->calculator(nodeWidthStorage: $storage);

    $this->assertSame(120, $calculator->deleteAllNodeWidths());
    $this->assertSame([50, 50, 20], $loadedSizes);
  }

  /**
   * Clearing an already-empty store touches nothing.
   */
  public function testDeleteAllNodeWidthsIsANoOpWhenEmpty(): void {
    $storage = $this->nodeWidthStorage(0, []);
    $storage->expects($this->never())->method('delete');

    $calculator = $this->calculator(nodeWidthStorage: $storage);

    $this->assertSame(0, $calculator->deleteAllNodeWidths());
  }

  /**
   * Builds a node-width storage mock whose query answers with fixed results.
   *
   * @param int $count
   *   What the counting query resolves to.
   * @param list<int> $ids
   *   What the id-listing query resolves to.
   *
   * @return \Drupal\Core\Entity\EntityStorageInterface&\PHPUnit\Framework\MockObject\MockObject
   *   The storage mock.
   */
  private function nodeWidthStorage(int $count, array $ids): EntityStorageInterface {
    $query = $this->createMock(QueryInterface::class);
    $query->method('sort')->willReturnSelf();
    $query->method('accessCheck')->willReturnSelf();

    // Only the counting query calls count(), so it tells the two chains apart.
    $isCount = FALSE;
    $query->method('count')->willReturnCallback(
      static function () use ($query, &$isCount): QueryInterface {
        $isCount = TRUE;
        return $query;
      }
    );
    $query->method('execute')->willReturnCallback(
      static function () use (&$isCount, $count, $ids): array|int {
        return $isCount ? $count : $ids;
      }
    );

    $storage = $this->createMock(EntityStorageInterface::class);
    $storage->method('getQuery')->willReturn($query);

    return $storage;
  }

  /**
   * Builds a calculator wired to the given storages.
   *
   * @param \Drupal\Core\Entity\EntityStorageInterface|null $typeWidthStorage
   *   Storage answering for apex_type_width.
   * @param \Drupal\Core\Entity\EntityStorageInterface|null $nodeWidthStorage
   *   Storage answering for apex_node_width.
   *
   * @return \Drupal\apex_width\Service\Width\WidthCalculator
   *   The calculator under test.
   */
  private function calculator(
    ?EntityStorageInterface $typeWidthStorage = NULL,
    ?EntityStorageInterface $nodeWidthStorage = NULL,
  ): WidthCalculator {
    $typeWidthStorage ??= $this->createMock(EntityStorageInterface::class);
    $nodeWidthStorage ??= $this->createMock(EntityStorageInterface::class);

    $entityTypeManager = $this->createMock(EntityTypeManagerInterface::class);
    $entityTypeManager->method('getStorage')->willReturnCallback(
      static fn(string $id): EntityStorageInterface => match ($id) {
        'apex_type_width' => $typeWidthStorage,
        default => $nodeWidthStorage,
      },
    );

    return new WidthCalculator(
      $entityTypeManager,
      $this->createMock(ThemeSettingsProvider::class),
    );
  }

}
