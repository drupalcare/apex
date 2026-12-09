<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_menu_badge\Unit;

use Drupal\apex_menu_badge\AutoBadgeService;
use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Cache\Cache;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\ImmutableConfig;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Url;
use Drupal\node\NodeInterface;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the automatic badge age-to-badge decision logic.
 *
 * Covers the "recently updated" vs "new" vs "nothing" decision, the
 * configurable day thresholds, the same-request tolerance guard, and the
 * URL routing gate (external / non-node routes yield no auto badge).
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(AutoBadgeService::class)]
#[Group('apex_menu_badge')]
final class AutoBadgeServiceTest extends UnitTestCase {

  /**
   * Fixed request time used as "now" for every threshold calculation.
   */
  private const NOW = 1000000000;

  /**
   * One day in seconds.
   */
  private const DAY = 86400;

  /**
   * A node changed long after creation and recently returns the updated badge.
   */
  public function testRecentlyUpdatedNodeReturnsUpdatedBadge(): void {
    // Created 100 days ago, changed 1 day ago: diff >> 60s tolerance and the
    // change is within the default 3-day updated window.
    $service = $this->service(
      created: self::NOW - 100 * self::DAY,
      changed: self::NOW - 1 * self::DAY,
      days: [],
    );

    $this->assertSame(
      [
        'type' => 'updated',
        'text' => 'Updated',
        'style' => 'default',
        'css_class' => 'apex-menu__badge apex-menu__badge--updated apex-menu__badge--style-default apex-menu__badge--auto',
        'auto' => TRUE,
      ],
      $service->getAutoBadgeForNode(42, new CacheableMetadata()),
    );
  }

  /**
   * A freshly created node (unchanged) returns the new badge.
   */
  public function testNewNodeReturnsNewBadge(): void {
    // Created 2 days ago, never changed (diff 0 < 60s tolerance): not
    // "updated" but inside the default 7-day new window.
    $created = self::NOW - 2 * self::DAY;
    $service = $this->service(
      created: $created,
      changed: $created,
      days: [],
    );

    $this->assertSame(
      [
        'type' => 'new',
        'text' => 'New',
        'style' => 'default',
        'css_class' => 'apex-menu__badge apex-menu__badge--new apex-menu__badge--style-default apex-menu__badge--auto',
        'auto' => TRUE,
      ],
      $service->getAutoBadgeForNode(42, new CacheableMetadata()),
    );
  }

  /**
   * A node that is both new and recently updated shows "New".
   *
   * The settings form promises the "Updated" badge only "if not already
   * showing New".
   */
  public function testNewWinsOverUpdated(): void {
    // Created 3 days ago (inside the 7-day new window), edited 1 day ago
    // (inside the 3-day updated window).
    $service = $this->service(
      created: self::NOW - 3 * self::DAY,
      changed: self::NOW - 1 * self::DAY,
      days: [],
    );

    $this->assertSame('new', $service->getAutoBadgeForNode(42, new CacheableMetadata())['type'] ?? NULL);
  }

  /**
   * Old, unchanged content yields no automatic badge.
   */
  public function testOldNodeReturnsNull(): void {
    $created = self::NOW - 100 * self::DAY;
    $service = $this->service(
      created: $created,
      changed: $created,
      days: [],
    );

    $this->assertNull($service->getAutoBadgeForNode(42, new CacheableMetadata()));
  }

  /**
   * A wider new_content_days window promotes older content to "new".
   */
  public function testConfiguredNewWindowExtendsThreshold(): void {
    // 10 days old: outside the default 7-day window (would be NULL) but
    // inside a configured 30-day window.
    $created = self::NOW - 10 * self::DAY;
    $service = $this->service(
      created: $created,
      changed: $created,
      days: ['new_content_days' => 30],
    );

    $badge = $service->getAutoBadgeForNode(42, new CacheableMetadata());
    $this->assertIsArray($badge);
    $this->assertSame('new', $badge['type']);
  }

  /**
   * A missing node (storage returns NULL) yields no badge.
   */
  public function testMissingNodeReturnsNull(): void {
    $storage = $this->createMock(EntityStorageInterface::class);
    $storage->method('load')->willReturn(NULL);
    $service = $this->serviceWithStorage($storage, self::NOW, []);

    $this->assertNull($service->getAutoBadgeForNode(999, new CacheableMetadata()));
  }

  /**
   * An external URL never resolves to an automatic badge.
   */
  public function testExternalUrlReturnsNull(): void {
    $url = $this->createMock(Url::class);
    $url->method('isExternal')->willReturn(TRUE);
    $service = $this->serviceWithStorage(
      $this->createMock(EntityStorageInterface::class),
      self::NOW,
      [],
    );

    $this->assertNull($service->getAutoBadgeForUrl($url, new CacheableMetadata()));
  }

  /**
   * A non-node internal route yields no automatic badge.
   */
  public function testNonNodeRouteReturnsNull(): void {
    $url = $this->createMock(Url::class);
    $url->method('isExternal')->willReturn(FALSE);
    $url->method('getRouteName')->willReturn('entity.user.canonical');
    $url->method('getRouteParameters')->willReturn(['user' => 7]);
    $service = $this->serviceWithStorage(
      $this->createMock(EntityStorageInterface::class),
      self::NOW,
      [],
    );

    $this->assertNull($service->getAutoBadgeForUrl($url, new CacheableMetadata()));
  }

  /**
   * A node canonical URL delegates to the node-age decision.
   */
  public function testNodeRouteDelegatesToNodeBadge(): void {
    $created = self::NOW - 2 * self::DAY;
    $node = $this->createMock(NodeInterface::class);
    $node->method('getCreatedTime')->willReturn($created);
    $node->method('getChangedTime')->willReturn($created);
    $node->method('getCacheTags')->willReturn(['node:5']);
    $storage = $this->createMock(EntityStorageInterface::class);
    $storage->method('load')->with(5)->willReturn($node);

    $service = $this->serviceWithStorage($storage, self::NOW, []);

    $url = $this->createMock(Url::class);
    $url->method('isExternal')->willReturn(FALSE);
    $url->method('getRouteName')->willReturn('entity.node.canonical');
    $url->method('getRouteParameters')->willReturn(['node' => 5]);

    $badge = $service->getAutoBadgeForUrl($url, new CacheableMetadata());
    $this->assertIsArray($badge);
    $this->assertSame('new', $badge['type']);
  }

  /**
   * A "New" badge bounds the max-age to the last second it still shows.
   *
   * Created 2 days ago with the default 7-day window: the window closes at
   * NOW + 5 days, and core serves an entry through its expire second, so the
   * last correct second is one before that.
   */
  public function testNewBadgeBoundsMaxAgeToLastSecondOfWindow(): void {
    $created = self::NOW - 2 * self::DAY;
    $cacheability = new CacheableMetadata();
    $this->service($created, $created, [])->getAutoBadgeForNode(42, $cacheability);

    $this->assertSame(5 * self::DAY - 1, $cacheability->getCacheMaxAge());
    $this->assertContains('node:42', $cacheability->getCacheTags());
  }

  /**
   * The window boundary: open through its last second, closed from the next.
   */
  public function testNewWindowBoundaryIsExact(): void {
    // Last open second: 1 s younger than the 7-day edge, max-age 0.
    $created = self::NOW - 7 * self::DAY + 1;
    $open = new CacheableMetadata();
    $badge = $this->service($created, $created, [])->getAutoBadgeForNode(42, $open);
    $this->assertSame('new', $badge['type'] ?? NULL);
    $this->assertSame(0, $open->getCacheMaxAge());

    // Exactly 7 days: closed, nothing time-dependent is left to bound.
    $created = self::NOW - 7 * self::DAY;
    $closed = new CacheableMetadata();
    $this->assertNull($this->service($created, $created, [])->getAutoBadgeForNode(42, $closed));
    $this->assertSame(Cache::PERMANENT, $closed->getCacheMaxAge());
  }

  /**
   * An "Updated" badge bounds the max-age the same way, from the change time.
   */
  public function testUpdatedBadgeBoundsMaxAge(): void {
    // Changed 1 day ago, default 3-day window: closes at NOW + 2 days.
    $cacheability = new CacheableMetadata();
    $this->service(self::NOW - 100 * self::DAY, self::NOW - self::DAY, [])
      ->getAutoBadgeForNode(42, $cacheability);

    $this->assertSame(2 * self::DAY - 1, $cacheability->getCacheMaxAge());
  }

  /**
   * When "New" wins, only its window bounds the max-age.
   */
  public function testNewWinningUsesTheNewWindowOnly(): void {
    // New window closes at NOW + 4 days; the updated one at NOW + 2 days, but
    // "New" is what shows, and it is re-evaluated when New closes.
    $cacheability = new CacheableMetadata();
    $this->service(self::NOW - 3 * self::DAY, self::NOW - self::DAY, [])
      ->getAutoBadgeForNode(42, $cacheability);

    $this->assertSame(4 * self::DAY - 1, $cacheability->getCacheMaxAge());
  }

  /**
   * Old content, or a node not actually edited, adds no time bound.
   */
  public function testNoOpenWindowLeavesMaxAgePermanent(): void {
    $created = self::NOW - 100 * self::DAY;
    $old = new CacheableMetadata();
    $this->service($created, $created, [])->getAutoBadgeForNode(42, $old);
    $this->assertSame(Cache::PERMANENT, $old->getCacheMaxAge());
    $this->assertContains('node:42', $old->getCacheTags());
  }

  /**
   * The loaded node's own cache tags are collected.
   */
  public function testNodeCacheTagsAreCollected(): void {
    $created = self::NOW - 100 * self::DAY;
    $node = $this->createMock(NodeInterface::class);
    $node->method('getCreatedTime')->willReturn($created);
    $node->method('getChangedTime')->willReturn($created);
    $node->method('getCacheTags')->willReturn(['node:42', 'node_view']);
    $storage = $this->createMock(EntityStorageInterface::class);
    $storage->method('load')->willReturn($node);

    $cacheability = new CacheableMetadata();
    $this->serviceWithStorage($storage, self::NOW, [])->getAutoBadgeForNode(42, $cacheability);

    $this->assertContains('node_view', $cacheability->getCacheTags());
  }

  /**
   * A missing node still reports its tag, so creating it rebuilds the menu.
   */
  public function testMissingNodeStillReportsItsTag(): void {
    $storage = $this->createMock(EntityStorageInterface::class);
    $storage->method('load')->willReturn(NULL);
    $cacheability = new CacheableMetadata();
    $this->serviceWithStorage($storage, self::NOW, [])->getAutoBadgeForNode(999, $cacheability);

    $this->assertSame(['node:999'], $cacheability->getCacheTags());
  }

  /**
   * Builds the service around a node with the given created/changed times.
   *
   * @param int $created
   *   The node creation timestamp.
   * @param int $changed
   *   The node changed timestamp.
   * @param array<string, int> $days
   *   Config overrides for new_content_days / updated_content_days.
   *
   * @return \Drupal\apex_menu_badge\AutoBadgeService
   *   The service under test.
   */
  private function service(int $created, int $changed, array $days): AutoBadgeService {
    $node = $this->createMock(NodeInterface::class);
    $node->method('getCreatedTime')->willReturn($created);
    $node->method('getChangedTime')->willReturn($changed);
    $node->method('getCacheTags')->willReturn(['node:42']);
    $storage = $this->createMock(EntityStorageInterface::class);
    $storage->method('load')->willReturn($node);

    return $this->serviceWithStorage($storage, self::NOW, $days);
  }

  /**
   * Builds the service with an explicit node storage and request time.
   *
   * @param \Drupal\Core\Entity\EntityStorageInterface $storage
   *   The mocked node storage.
   * @param int $requestTime
   *   The value returned by the time service.
   * @param array<string, int> $days
   *   Config overrides for new_content_days / updated_content_days.
   *
   * @return \Drupal\apex_menu_badge\AutoBadgeService
   *   The service under test.
   */
  private function serviceWithStorage(
    EntityStorageInterface $storage,
    int $requestTime,
    array $days,
  ): AutoBadgeService {
    $entityTypeManager = $this->createMock(EntityTypeManagerInterface::class);
    $entityTypeManager->method('getStorage')->with('node')->willReturn($storage);

    $time = $this->createMock(TimeInterface::class);
    $time->method('getRequestTime')->willReturn($requestTime);

    $config = $this->createMock(ImmutableConfig::class);
    $config->method('get')->willReturnCallback(
      static fn(string $key): mixed => $days[$key] ?? NULL,
    );
    $configFactory = $this->createMock(ConfigFactoryInterface::class);
    $configFactory->method('get')
      ->with('apex_menu_badge.settings')
      ->willReturn($config);

    $service = new AutoBadgeService($entityTypeManager, $time, $configFactory);
    $service->setStringTranslation($this->getStringTranslationStub());

    return $service;
  }

}
