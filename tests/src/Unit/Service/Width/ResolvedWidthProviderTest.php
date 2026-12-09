<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit\Service\Width;

use Drupal\apex\Service\Width\ResolvedWidth;
use Drupal\apex\Service\Width\ResolvedWidthProvider;
use Drupal\Core\Cache\Context\CacheContextsManager;
use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the parent's global-only resolved width provider.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(ResolvedWidthProvider::class)]
#[Group('apex')]
final class ResolvedWidthProviderTest extends UnitTestCase {

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    // The provider adds the theme cache context, which is validated against
    // the context manager, a container service.
    $cacheContexts = $this->createMock(CacheContextsManager::class);
    $cacheContexts->method('assertValidTokens')->willReturn(TRUE);
    $container = new ContainerBuilder();
    $container->set('cache_contexts_manager', $cacheContexts);
    \Drupal::setContainer($container);
  }

  /**
   * The saved global width is what the provider answers with.
   */
  public function testReadsTheGlobalThemeSetting(): void {
    $width = $this->provider([
      'width__global_value' => 1600,
      'width__global_unit' => 'px',
    ])->getResolvedWidth('apex_theme');

    $this->assertSame(1600.0, $width->value);
    $this->assertSame('px', $width->unit);
    $this->assertSame(ResolvedWidth::SOURCE_GLOBAL, $width->source);
    $this->assertSame('1600px', $width->toCssLength());
  }

  /**
   * A rem width survives as rem and converts once, in the value object.
   */
  public function testKeepsTheAuthoredUnit(): void {
    $width = $this->provider([
      'width__global_value' => 80,
      'width__global_unit' => 'rem',
    ])->getResolvedWidth('apex_theme');

    $this->assertSame('80rem', $width->toCssLength());
    $this->assertSame(1280.0, $width->toPx());
  }

  /**
   * Nothing configured still yields a usable width, never NULL.
   */
  public function testFallsBackWhenTheSettingIsAbsent(): void {
    $width = $this->provider([])->getResolvedWidth('apex_theme');

    $this->assertSame(ResolvedWidth::DEFAULT_VALUE, $width->value);
    $this->assertSame(ResolvedWidth::DEFAULT_UNIT, $width->unit);
  }

  /**
   * A stored 0 is "no cap" and reaches CSS as such.
   */
  public function testZeroMeansUncapped(): void {
    $width = $this->provider([
      'width__global_value' => 0,
      'width__global_unit' => 'px',
    ])->getResolvedWidth('apex_theme');

    $this->assertTrue($width->isUncapped());
    $this->assertSame('none', $width->toCssLength());
  }

  /**
   * The width is read from the theme the caller names.
   *
   * Inverted 2026-10-07: this pinned the DEFAULT theme, which gave a page
   * rendered in another theme the default theme's width while every other
   * setting on that page came from the rendered theme. Readers that render
   * in the admin theme but need the front-end width pass the default theme.
   */
  public function testReadsTheNamedTheme(): void {
    $provider = $this->providerFor([
      'apex_theme' => ['width__global_value' => 1400],
      'apex_corporate' => ['width__global_value' => 1000],
    ]);

    $this->assertSame(1000.0, $provider->getResolvedWidth('apex_corporate')->value);
    // Control: the other theme's value is different.
    $this->assertSame(1400.0, $provider->getResolvedWidth('apex_theme')->value);
  }

  /**
   * The answer is tagged with the named theme's settings and varies by theme.
   *
   * No `config:system.theme` tag any more: which theme is the default no
   * longer decides the answer.
   */
  public function testCarriesTheNamedThemesCacheability(): void {
    $width = $this->provider(['width__global_value' => 1400])
      ->getResolvedWidth('apex_theme');

    $this->assertSame(['config:apex_theme.settings'], $width->getCacheTags());
    $this->assertSame(['theme'], $width->getCacheContexts());
  }

  /**
   * Builds a provider over one theme's settings.
   *
   * @param array<string, mixed> $settings
   *   The apex_theme settings values to stub.
   *
   * @return \Drupal\apex\Service\Width\ResolvedWidthProvider
   *   The provider under test.
   */
  private function provider(array $settings): ResolvedWidthProvider {
    return $this->providerFor(['apex_theme' => $settings]);
  }

  /**
   * Builds a provider over several themes' settings.
   *
   * @param array<string, array<string, mixed>> $themes
   *   Theme name => that theme's stored settings.
   *
   * @return \Drupal\apex\Service\Width\ResolvedWidthProvider
   *   The provider under test.
   */
  private function providerFor(array $themes): ResolvedWidthProvider {
    $settings = $this->createMock(ThemeSettingsProvider::class);
    $settings->method('getSetting')->willReturnCallback(
      static fn (string $key, ?string $theme = NULL): mixed => $themes[$theme ?? ''][$key] ?? NULL,
    );

    return new ResolvedWidthProvider($settings);
  }

}
