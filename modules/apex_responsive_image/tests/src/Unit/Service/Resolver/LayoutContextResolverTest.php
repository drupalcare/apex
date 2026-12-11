<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_responsive_image\Unit\Service\Resolver;

use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex\Service\Width\ResolvedWidth;
use Drupal\apex\Service\Width\ResolvedWidthProviderInterface;
use Drupal\apex_layout\Service\Layout\LayoutCalculatorInterface;
use Drupal\apex_responsive_image\Service\Resolver\LayoutContextResolver;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Cache\Context\CacheContextsManager;
use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests that the sizes attribute is driven by the resolved site width.
 *
 * The width comes from the parent's ResolvedWidthProviderInterface (so
 * apex_width can be uninstalled), is converted through the one owner of the
 * root font size, and its cacheability bubbles to the caller; otherwise a
 * per-node override would leave a stale sizes attribute on a cached page.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(LayoutContextResolver::class)]
#[Group('apex_responsive_image')]
final class LayoutContextResolverTest extends UnitTestCase {

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    // Merging cache contexts validates them against the container.
    $cacheContexts = $this->createMock(CacheContextsManager::class);
    $cacheContexts->method('assertValidTokens')->willReturn(TRUE);
    $container = new ContainerBuilder();
    $container->set('cache_contexts_manager', $cacheContexts);
    \Drupal::setContainer($container);
  }

  /**
   * The site width is whatever the provider resolved, in px.
   */
  public function testSiteWidthComesFromTheProvider(): void {
    $context = $this->resolver(new ResolvedWidth(1200.0))
      ->resolve('header', ['header']);

    $this->assertSame(1200.0, $context['site_width_px']);
  }

  /**
   * A rem width converts through the single owner of the root font size.
   */
  public function testRemWidthConvertsToPx(): void {
    $context = $this->resolver(
      new ResolvedWidth(87.5, ResolvedWidth::UNIT_REM),
    )->resolve('header', ['header']);

    $this->assertSame(1400.0, $context['site_width_px']);
  }

  /**
   * An uncapped width reaches the calculator as 0.0, not as a made-up cap.
   *
   * The calculator reads 0 as "no site-width breakpoint exists" and keeps
   * every slot width viewport-relative.
   */
  public function testUncappedWidthIsPassedThroughAsZero(): void {
    $context = $this->resolver(new ResolvedWidth(0.0))
      ->resolve('header', ['header']);

    $this->assertSame(0.0, $context['site_width_px']);
  }

  /**
   * The resolved width's cacheability bubbles into the caller's metadata.
   */
  public function testWidthCacheabilityBubbles(): void {
    $widthCacheability = (new CacheableMetadata())
      ->addCacheTags(['apex_node_width_list'])
      ->addCacheContexts(['route']);
    $width = new ResolvedWidth(
      900.0,
      ResolvedWidth::UNIT_PX,
      ResolvedWidth::SOURCE_NODE,
      $widthCacheability,
    );

    $collected = new CacheableMetadata();
    $this->resolver($width)->resolve('header', ['header'], $collected);

    $this->assertContains('apex_node_width_list', $collected->getCacheTags());
    $this->assertContains('route', $collected->getCacheContexts());
  }

  /**
   * An unknown region still resolves — and still bubbles the width.
   *
   * The fallback path returns single-region defaults before any region
   * lookup, so it is the easiest place to accidentally skip the bubbling.
   */
  public function testUnknownRegionStillBubblesTheWidth(): void {
    $width = new ResolvedWidth(
      1000.0,
      ResolvedWidth::UNIT_PX,
      ResolvedWidth::SOURCE_TYPE,
      (new CacheableMetadata())->addCacheTags(['config:apex_type_width_list']),
    );

    $collected = new CacheableMetadata();
    $context = $this->resolver($width)->resolve('no_such_region', [], $collected);

    $this->assertSame(1000.0, $context['site_width_px']);
    $this->assertContains(
      'config:apex_type_width_list',
      $collected->getCacheTags(),
    );
  }

  /**
   * The width is resolved once per resolve() call, not per read.
   */
  public function testWidthIsResolvedOnce(): void {
    $provider = $this->createMock(ResolvedWidthProviderInterface::class);
    $provider->expects($this->once())
      ->method('getResolvedWidth')
      // The rendered theme, which the resolver reads its other settings from.
      ->with('apex_theme')
      ->willReturn(new ResolvedWidth(1400.0));

    $this->resolver(NULL, $provider)->resolve('no_such_region', []);
  }

  /**
   * A stored collapse breakpoint is clamped into 320-1400 before it is used.
   *
   * The other cases mock `ThemeSettingsProvider` to return NULL and take the
   * early `DEFAULT_BREAKPOINTS` branch, so the
   * `max(320, min(1400, …))` in `getCollapseBreakpoint()` was otherwise never
   * reached. `layout__*_collapse_breakpoint` is user-entered, so an
   * out-of-range value is an ordinary typo that reaches the `sizes` attribute.
   * The in-range row is the control: a clamp returning a constant would fail
   * it.
   */
  #[DataProvider('collapseBreakpointProvider')]
  public function testAStoredCollapseBreakpointIsClamped(
    string $stored,
    int $expected,
  ): void {
    $settings = $this->createMock(ThemeSettingsProvider::class);
    $settings->method('getSetting')->willReturn($stored);

    // A container child, not 'header': 'header' is type 'single' and returns
    // early with collapse_breakpoint 0 without consulting the setting.
    $context = $this->resolver(new ResolvedWidth(1200.0), NULL, $settings)
      ->resolve('top_first', ['top_first']);

    $this->assertSame($expected, $context['collapse_breakpoint']);
  }

  /**
   * An unset padding-off setting falls back to apex_width's own default.
   *
   * The primary navigation ships with its padding off; an image sized as if it
   * had padding would ask for the wrong width. A stored FALSE still wins.
   */
  public function testUnsetPaddingOffUsesTheWidthDefault(): void {
    $unset = $this->createMock(ThemeSettingsProvider::class);
    $unset->method('getSetting')->willReturn(NULL);
    $resolver = $this->resolver(NULL, NULL, $unset);
    $this->assertTrue($resolver->resolve('nav_primary', ['nav_primary'])['padding_off_on']);
    $this->assertFalse($resolver->resolve('header', ['header'])['padding_off_on']);

    $off = $this->createMock(ThemeSettingsProvider::class);
    $off->method('getSetting')->willReturn(FALSE);
    $this->assertFalse($this->resolver(NULL, NULL, $off)
      ->resolve('nav_primary', ['nav_primary'])['padding_off_on']);
  }

  /**
   * Only the side (inline) padding switch changes an image's width.
   *
   * Top and bottom padding do not narrow the slot, so switching only the
   * block padding off must leave the sizes as if padding were on.
   */
  public function testOnlyTheInlinePaddingSwitchReachesTheImage(): void {
    $only = function (string $wanted): ThemeSettingsProvider {
      $settings = $this->createMock(ThemeSettingsProvider::class);
      $settings->method('getSetting')
        ->willReturnCallback(static fn(string $key): bool => $key === $wanted);
      return $settings;
    };

    $this->assertTrue($this->resolver(NULL, NULL, $only('width__header_padding_inline_off_on'))
      ->resolve('header', ['header'])['padding_off_on']);
    $this->assertFalse($this->resolver(NULL, NULL, $only('width__header_padding_block_off_on'))
      ->resolve('header', ['header'])['padding_off_on']);
    $this->assertTrue($this->resolver(NULL, NULL, $only('width__top_container_padding_inline_off_on'))
      ->resolve('top_first', ['top_first'])['padding_off_on']);
    $this->assertFalse($this->resolver(NULL, NULL, $only('width__top_container_padding_block_off_on'))
      ->resolve('top_first', ['top_first'])['padding_off_on']);
  }

  /**
   * Stored breakpoint => the value the resolver hands on.
   *
   * @return array<string, array{string, int}>
   *   Test cases.
   */
  public static function collapseBreakpointProvider(): array {
    return [
      'far above the ceiling' => ['99999', 1400],
      'just above the ceiling' => ['1401', 1400],
      'far below the floor' => ['10', 320],
      'just below the floor' => ['319', 320],
      // Control: an in-range value passes through untouched.
      'in range is untouched' => ['992', 992],
    ];
  }

  /**
   * Builds the resolver with everything but the width provider stubbed out.
   *
   * @param \Drupal\apex\Service\Width\ResolvedWidth|null $width
   *   The width the provider answers with; ignored when $provider is given.
   * @param \Drupal\apex\Service\Width\ResolvedWidthProviderInterface|null $provider
   *   An explicit provider mock, for tests asserting on the call itself.
   * @param \Drupal\Core\Extension\ThemeSettingsProvider|null $settings
   *   The settings provider to inject, or NULL for the test default.
   *
   * @return \Drupal\apex_responsive_image\Service\Resolver\LayoutContextResolver
   *   The resolver under test.
   */
  private function resolver(
    ?ResolvedWidth $width = NULL,
    ?ResolvedWidthProviderInterface $provider = NULL,
    ?ThemeSettingsProvider $settings = NULL,
  ): LayoutContextResolver {
    if ($provider === NULL) {
      $provider = $this->createMock(ResolvedWidthProviderInterface::class);
      $provider->method('getResolvedWidth')
        ->willReturn($width ?? new ResolvedWidth(ResolvedWidth::DEFAULT_VALUE));
    }

    $themeDetection = $this->createMock(ThemeDetectionServiceInterface::class);
    $themeDetection->method('getActiveThemeName')->willReturn('apex_theme');

    return new LayoutContextResolver(
      $this->createMock(LayoutCalculatorInterface::class),
      $provider,
      $themeDetection,
      $this->createMock(RouteMatchInterface::class),
      $settings ?? $this->createMock(ThemeSettingsProvider::class),
    );
  }

}
