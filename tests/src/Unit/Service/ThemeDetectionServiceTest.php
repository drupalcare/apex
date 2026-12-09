<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit\Service;

use Drupal\apex\Service\ThemeDetectionService;
use Drupal\Core\Cache\CacheBackendInterface;
use Drupal\Core\Extension\Extension;
use Drupal\Core\Extension\ThemeHandlerInterface;
use Drupal\Core\Theme\ActiveTheme;
use Drupal\Core\Theme\ThemeManagerInterface;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests for ThemeDetectionService.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(ThemeDetectionService::class)]
#[Group('apex')]
class ThemeDetectionServiceTest extends UnitTestCase {

  /**
   * The theme manager mock.
   *
   * @var \Drupal\Core\Theme\ThemeManagerInterface|\PHPUnit\Framework\MockObject\MockObject
   */
  protected $themeManager;

  /**
   * The theme handler mock.
   *
   * @var \Drupal\Core\Extension\ThemeHandlerInterface|\PHPUnit\Framework\MockObject\MockObject
   */
  protected $themeHandler;

  /**
   * The cache backend mock.
   *
   * @var \Drupal\Core\Cache\CacheBackendInterface|\PHPUnit\Framework\MockObject\MockObject
   */
  protected $cache;

  /**
   * The theme detection service.
   *
   * @var \Drupal\apex\Service\ThemeDetectionService
   */
  protected ThemeDetectionService $themeDetection;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->themeManager = $this->createMock(ThemeManagerInterface::class);
    $this->themeHandler = $this->createMock(ThemeHandlerInterface::class);
    $this->cache = $this->createMock(CacheBackendInterface::class);

    $this->themeDetection = new ThemeDetectionService(
      $this->themeManager,
      $this->themeHandler,
      $this->cache
    );
  }

  /**
   * Test isApexTheme() when active theme IS APEX.
   */
  public function testIsApexThemeWhenActiveApex(): void {
    // Mock active theme as 'apex_theme'.
    $activeTheme = $this->createMock(ActiveTheme::class);
    $activeTheme->method('getName')->willReturn('apex_theme');

    $this->themeManager->method('getActiveTheme')->willReturn($activeTheme);

    // Mock theme info for 'apex_theme' (no base themes)
    $themeInfo = $this->createMock(Extension::class);
    $themeInfo->base_themes = [];

    $this->themeHandler->method('getTheme')->with('apex_theme')->willReturn($themeInfo);

    // Mock cache (no cached data initially)
    $this->cache->method('get')->willReturn(FALSE);
    $this->cache->expects($this->once())->method('set');

    // Test.
    $this->assertTrue($this->themeDetection->isApexTheme());
    $this->assertEquals(0, $this->themeDetection->getApexThemeDepth());
    $this->assertEquals(['apex_theme'], $this->themeDetection->getThemeHierarchy());
  }

  /**
   * Test isApexTheme() when active theme is a direct child of APEX.
   */
  public function testIsApexThemeWhenDirectChild(): void {
    // Mock active theme as 'my_theme' (child of apex_theme)
    $activeTheme = $this->createMock(ActiveTheme::class);
    $activeTheme->method('getName')->willReturn('my_theme');

    $this->themeManager->method('getActiveTheme')->willReturn($activeTheme);

    // Mock theme info for 'my_theme' with 'apex_theme' as base.
    $themeInfo = $this->createMock(Extension::class);
    $themeInfo->base_themes = ['apex_theme' => 'APEX Theme'];

    $this->themeHandler->method('getTheme')->with('my_theme')->willReturn($themeInfo);

    // Mock cache.
    $this->cache->method('get')->willReturn(FALSE);
    $this->cache->expects($this->once())->method('set');

    // Test.
    $this->assertTrue($this->themeDetection->isApexTheme());
    $this->assertEquals(1, $this->themeDetection->getApexThemeDepth());
    $this->assertEquals(['my_theme', 'apex_theme'], $this->themeDetection->getThemeHierarchy());
  }

  /**
   * Test isApexTheme() when active theme is a grandchild of APEX.
   */
  public function testIsApexThemeWhenGrandchild(): void {
    // Mock active theme as 'my_subtheme' (grandchild of apex_theme)
    $activeTheme = $this->createMock(ActiveTheme::class);
    $activeTheme->method('getName')->willReturn('my_subtheme');

    $this->themeManager->method('getActiveTheme')->willReturn($activeTheme);

    // Mock theme info with hierarchy: my_subtheme -> my_theme -> apex_theme.
    $themeInfo = $this->createMock(Extension::class);
    $themeInfo->base_themes = [
      'my_theme' => 'My Theme',
      'apex_theme' => 'APEX Theme',
    ];

    $this->themeHandler->method('getTheme')->with('my_subtheme')->willReturn($themeInfo);

    // Mock cache.
    $this->cache->method('get')->willReturn(FALSE);
    $this->cache->expects($this->once())->method('set');

    // Test.
    $this->assertTrue($this->themeDetection->isApexTheme());
    $this->assertEquals(2, $this->themeDetection->getApexThemeDepth());
    $this->assertEquals(['my_subtheme', 'my_theme', 'apex_theme'], $this->themeDetection->getThemeHierarchy());
  }

  /**
   * Test isApexTheme() when active theme is NOT APEX-based.
   */
  public function testIsApexThemeWhenNotApex(): void {
    // Mock active theme as 'bartik' (not apex-based)
    $activeTheme = $this->createMock(ActiveTheme::class);
    $activeTheme->method('getName')->willReturn('bartik');

    $this->themeManager->method('getActiveTheme')->willReturn($activeTheme);

    // Mock theme info for 'bartik' (no apex_theme in hierarchy)
    $themeInfo = $this->createMock(Extension::class);
    $themeInfo->base_themes = ['classy' => 'Classy'];

    $this->themeHandler->method('getTheme')->with('bartik')->willReturn($themeInfo);

    // Mock cache.
    $this->cache->method('get')->willReturn(FALSE);
    $this->cache->expects($this->once())->method('set');

    // Test.
    $this->assertFalse($this->themeDetection->isApexTheme());
    $this->assertNull($this->themeDetection->getApexThemeDepth());
    $this->assertEquals(['bartik', 'classy'], $this->themeDetection->getThemeHierarchy());
  }

  /**
   * Test isApexBasedTheme() for checking specific themes.
   */
  public function testIsApexBasedTheme(): void {
    // Mock active theme (doesn't matter for this test)
    $activeTheme = $this->createMock(ActiveTheme::class);
    $activeTheme->method('getName')->willReturn('current_theme');
    $this->themeManager->method('getActiveTheme')->willReturn($activeTheme);

    // Mock theme info for 'custom_theme' based on apex_theme.
    $apexBasedTheme = $this->createMock(Extension::class);
    $apexBasedTheme->base_themes = ['apex_theme' => 'APEX Theme'];

    // Mock theme info for 'other_theme' NOT based on apex_theme.
    $nonApexTheme = $this->createMock(Extension::class);
    $nonApexTheme->base_themes = ['stable' => 'Stable'];

    $this->themeHandler->method('getTheme')->willReturnCallback(
      function ($themeName) use ($apexBasedTheme, $nonApexTheme) {
        return match ($themeName) {
          'custom_theme' => $apexBasedTheme,
          'other_theme' => $nonApexTheme,
          default => NULL,
        };
      }
    );

    // Test.
    $this->assertTrue($this->themeDetection->isApexBasedTheme('custom_theme'));
    $this->assertFalse($this->themeDetection->isApexBasedTheme('other_theme'));
  }

  /**
   * Test cache functionality.
   */
  public function testCacheFunctionality(): void {
    // Mock active theme.
    $activeTheme = $this->createMock(ActiveTheme::class);
    $activeTheme->method('getName')->willReturn('apex_theme');
    $this->themeManager->method('getActiveTheme')->willReturn($activeTheme);

    // First call: cache miss.
    $cacheItem = new \stdClass();
    $cacheItem->data = [
      'is_apex' => TRUE,
      'hierarchy' => ['apex_theme'],
      'depth' => 0,
    ];

    $this->cache->expects($this->exactly(2))
      ->method('get')
      ->willReturnOnConsecutiveCalls(FALSE, $cacheItem);

    $themeInfo = $this->createMock(Extension::class);
    $themeInfo->base_themes = [];
    $this->themeHandler->method('getTheme')->willReturn($themeInfo);

    // First call should set cache.
    $this->cache->expects($this->once())->method('set');
    $this->assertTrue($this->themeDetection->isApexTheme());

    // Clear cache.
    $this->cache->expects($this->once())->method('delete');
    $this->themeDetection->clearCache();

    // Second call should get from cache.
    $this->assertTrue($this->themeDetection->isApexTheme());
  }

  /**
   * The in-request memo must follow the active theme (Plan H, H19 S4).
   *
   * Core's ThemeSettingsForm switches the active theme mid-request, so the
   * answer for the first theme must not be served for the second.
   */
  public function testMemoFollowsActiveThemeSwitch(): void {
    $current = 'apex_theme';
    $activeTheme = $this->createMock(ActiveTheme::class);
    $activeTheme->method('getName')->willReturnCallback(
      static function () use (&$current): string {
        return $current;
      }
    );
    $this->themeManager->method('getActiveTheme')->willReturn($activeTheme);

    $apex = $this->createMock(Extension::class);
    $apex->base_themes = [];
    $stark = $this->createMock(Extension::class);
    $stark->base_themes = ['stable9' => 'Stable 9'];
    $this->themeHandler->method('getTheme')->willReturnCallback(
      static fn (string $name) => $name === 'apex_theme' ? $apex : $stark
    );
    $this->cache->method('get')->willReturn(FALSE);

    $this->assertTrue($this->themeDetection->isApexTheme());
    $this->assertSame(0, $this->themeDetection->getApexThemeDepth());
    $this->assertSame(['apex_theme'], $this->themeDetection->getThemeHierarchy());

    $current = 'stark';
    $this->assertFalse($this->themeDetection->isApexTheme());
    $this->assertNull($this->themeDetection->getApexThemeDepth());
    $this->assertSame(['stark', 'stable9'], $this->themeDetection->getThemeHierarchy());

    $current = 'apex_theme';
    $this->assertTrue($this->themeDetection->isApexTheme());
    $this->assertSame(['apex_theme'], $this->themeDetection->getThemeHierarchy());
  }

  /**
   * Test getApexBaseThemeName().
   */
  public function testGetApexBaseThemeName(): void {
    // Setup for APEX-based theme.
    $activeTheme = $this->createMock(ActiveTheme::class);
    $activeTheme->method('getName')->willReturn('my_theme');
    $this->themeManager->method('getActiveTheme')->willReturn($activeTheme);

    $themeInfo = $this->createMock(Extension::class);
    $themeInfo->base_themes = ['apex_theme' => 'APEX Theme'];
    $this->themeHandler->method('getTheme')->willReturn($themeInfo);

    $this->cache->method('get')->willReturn(FALSE);

    // Test.
    $this->assertEquals('apex_theme', $this->themeDetection->getApexBaseThemeName());
  }

}
