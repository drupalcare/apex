<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Kernel;

use Drupal\apex\Service\RegionBlockStatusServiceInterface;
use Drupal\block\Entity\Block;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests RegionBlockStatusService against a real entity type manager.
 *
 * Covers the optional block module (no `block` entity type is a supported
 * state) and the cache contract of regionHasVisibleBlocks(): an empty region
 * must carry the block list tag, or placing the first block cannot invalidate
 * a caller's cached "region is empty" answer.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex')]
#[RunTestsInSeparateProcesses]
final class RegionBlockStatusServiceTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   *
   * `block` is enabled per test, because its absence is one of the cases.
   *
   * @var list<string>
   */
  protected static $modules = ['system', 'user', 'apex'];

  /**
   * Without the block module a region is empty and nothing throws.
   */
  public function testWithoutBlockModuleRegionIsEmpty(): void {
    $this->assertFalse($this->container->get('entity_type.manager')->hasDefinition('block'));

    $service = $this->statusService();

    $this->assertSame(
      RegionBlockStatusServiceInterface::STATUS_EMPTY,
      $service->getRegionStatus('content', 'stark'),
    );
    $this->assertFalse($service->regionHasVisibleBlocks('content', new CacheableMetadata(), 'stark'));
  }

  /**
   * Control: with the block module a placed, enabled block is found.
   */
  public function testPlacedBlockIsEnabled(): void {
    $this->placeBlock('apex_status_content', 'content');

    $this->assertSame(
      RegionBlockStatusServiceInterface::STATUS_ENABLED,
      $this->statusService()->getRegionStatus('content', 'stark'),
    );
  }

  /**
   * An empty region's visibility answer carries the block list cache tag.
   *
   * The tag is what invalidates the answer when a block is placed.
   */
  public function testEmptyRegionResultCarriesBlockListTag(): void {
    $this->enableBlock();

    $metadata = new CacheableMetadata();
    $this->assertFalse(
      $this->statusService()->regionHasVisibleBlocks('sidebar_first', $metadata, 'stark'),
    );

    $this->assertContains('config:block_list', $metadata->getCacheTags());
  }

  /**
   * Enables block and stark, and places one enabled block in a region.
   *
   * @param string $id
   *   The block entity id.
   * @param string $region
   *   The region of the stark theme.
   */
  private function placeBlock(string $id, string $region): void {
    $this->enableBlock();
    Block::create([
      'id' => $id,
      'theme' => 'stark',
      'region' => $region,
      'plugin' => 'system_powered_by_block',
      'status' => TRUE,
      'weight' => 0,
      'settings' => [
        'id' => 'system_powered_by_block',
        'label' => 'Powered by',
        'label_display' => '0',
        'provider' => 'system',
      ],
      'visibility' => [],
    ])->save();
  }

  /**
   * Enables the block module and the stark theme the blocks belong to.
   */
  private function enableBlock(): void {
    $this->enableModules(['block']);
    $this->container->get('theme_installer')->install(['stark']);
  }

  /**
   * Gets a fresh service from the current container.
   */
  private function statusService(): RegionBlockStatusServiceInterface {
    return $this->container->get('apex.region_block_status');
  }

}
