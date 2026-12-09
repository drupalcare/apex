<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit\Service;

use Drupal\apex\Service\RegionBlockStatusService;
use Drupal\apex\Service\RegionBlockStatusServiceInterface;
use Drupal\apex\Service\RegionsProviderInterface;
use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ThemeHandlerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Tests how RegionBlockStatusService treats a missing or failing block store.
 *
 * The block module is optional (`apex` depends only on `system`), so "no block
 * entity type" is a supported state that means "no blocks". A storage failure
 * is not: it must reach the caller instead of reading as an empty region.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(RegionBlockStatusService::class)]
#[Group('apex')]
final class RegionBlockStatusServiceTest extends TestCase {

  /**
   * A storage failure is not swallowed into "region empty".
   */
  public function testStorageErrorIsNotSwallowed(): void {
    $entityTypeManager = $this->createMock(EntityTypeManagerInterface::class);
    $entityTypeManager->method('hasDefinition')->with('block')->willReturn(TRUE);
    $entityTypeManager->method('getStorage')
      ->with('block')
      ->willThrowException(new \RuntimeException('database is gone'));

    $this->expectException(\RuntimeException::class);
    $this->expectExceptionMessage('database is gone');

    $this->createService($entityTypeManager)->getRegionStatus('content', 'apex_theme');
  }

  /**
   * A failed load is not remembered as "no blocks": the next call fails too.
   */
  public function testFailedLoadIsNotCachedAsEmpty(): void {
    $entityTypeManager = $this->createMock(EntityTypeManagerInterface::class);
    $entityTypeManager->method('hasDefinition')->with('block')->willReturn(TRUE);
    $entityTypeManager->expects($this->exactly(2))
      ->method('getStorage')
      ->with('block')
      ->willThrowException(new \RuntimeException('database is gone'));

    $service = $this->createService($entityTypeManager);

    foreach ([1, 2] as $attempt) {
      $message = NULL;
      try {
        $service->getRegionStatus('content', 'apex_theme');
      }
      catch (\RuntimeException $e) {
        $message = $e->getMessage();
      }
      $this->assertSame('database is gone', $message, "Call {$attempt} did not rethrow.");
    }
  }

  /**
   * Without a block entity type the region is empty and storage is not asked.
   */
  public function testNoBlockEntityTypeMeansEmpty(): void {
    $entityTypeManager = $this->createMock(EntityTypeManagerInterface::class);
    $entityTypeManager->method('hasDefinition')->with('block')->willReturn(FALSE);
    $entityTypeManager->expects($this->never())->method('getStorage');

    $service = $this->createService($entityTypeManager);

    $this->assertSame(
      RegionBlockStatusServiceInterface::STATUS_EMPTY,
      $service->getRegionStatus('content', 'apex_theme'),
    );
    $this->assertFalse($service->regionHasBlocks('content', 'apex_theme'));
  }

  /**
   * Builds the service with inert collaborators.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager double under test.
   */
  private function createService(EntityTypeManagerInterface $entityTypeManager): RegionBlockStatusService {
    return new RegionBlockStatusService(
      $entityTypeManager,
      $this->createMock(ThemeDetectionServiceInterface::class),
      $this->createMock(RegionsProviderInterface::class),
      $this->createMock(ThemeHandlerInterface::class),
    );
  }

}
