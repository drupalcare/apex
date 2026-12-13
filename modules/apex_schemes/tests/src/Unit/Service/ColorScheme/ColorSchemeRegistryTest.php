<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_schemes\Unit\Service\ColorScheme;

use PHPUnit\Framework\Attributes\Group;
use Drupal\apex_schemes\GroundSet;
use Drupal\apex_schemes\SchemeMode;
use Drupal\apex_schemes\Service\ColorScheme\ColorSchemeProviderInterface;
use Drupal\apex_schemes\Service\ColorScheme\ColorSchemeRegistry;
use Drupal\Core\Cache\CacheBackendInterface;
use Drupal\Core\Logger\LoggerChannelInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests the color scheme registry provider discovery.
 *
 * Verifies that the registry correctly collects schemes from
 * tagged providers, that providers from different modules
 * (e.g. apex_schemes YAML and apex_ai_gateway custom) appear in the
 * registry without the registry knowing about specific modules.
 *
 * @group apex_schemes
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(ColorSchemeRegistry::class)]
#[Group('apex_schemes')]
class ColorSchemeRegistryTest extends TestCase {

  /**
   * Creates a mock scheme provider.
   *
   * @param array<string, array> $schemes
   *   The schemes this provider returns.
   *
   * @return \Drupal\apex_schemes\Service\ColorScheme\ColorSchemeProviderInterface
   *   The mock provider.
   */
  private function createProvider(
    array $schemes,
  ): ColorSchemeProviderInterface {
    $provider = $this->createMock(
      ColorSchemeProviderInterface::class,
    );
    $provider->method('getSchemes')->willReturn($schemes);
    return $provider;
  }

  /**
   * Creates a registry with given providers.
   *
   * @param \Drupal\apex_schemes\Service\ColorScheme\ColorSchemeProviderInterface[] $providers
   *   The scheme providers.
   *
   * @return \Drupal\apex_schemes\Service\ColorScheme\ColorSchemeRegistry
   *   The registry instance.
   */
  private function createRegistry(
    array $providers,
  ): ColorSchemeRegistry {
    $cache = $this->createMock(CacheBackendInterface::class);
    $cache->method('get')->willReturn(FALSE);
    $logger = $this->createMock(LoggerChannelInterface::class);

    return new ColorSchemeRegistry($providers, $cache, $logger);
  }

  /**
   * Tests that providers are discovered and schemes aggregated.
   */
  public function testProviderDiscovery(): void {
    $yamlProvider = $this->createProvider([
      'ocean-blue' => [
        'id' => 'ocean-blue',
        'label' => 'Ocean Blue',
        'category' => 'ocean-themes',
        'css_uri' => '/css/ocean-blue.css',
        'type' => 'predefined',
      ],
    ]);

    $customProvider = $this->createProvider([
      'my-custom' => [
        'id' => 'my-custom',
        'label' => 'My Custom Scheme',
        'category' => 'custom',
        'css_uri' => '/css/custom-my-custom.css',
        'type' => 'custom',
      ],
    ]);

    $registry = $this->createRegistry([
      $yamlProvider,
      $customProvider,
    ]);

    $all = $registry->getAllSchemesByCategory();

    self::assertArrayHasKey('ocean-themes', $all);
    self::assertArrayHasKey('custom', $all);
    self::assertArrayHasKey('ocean-blue', $all['ocean-themes']);
    self::assertArrayHasKey('my-custom', $all['custom']);
  }

  /**
   * Tests that custom category sorts last.
   */
  public function testCustomCategorySortsLast(): void {
    $registry = $this->createRegistry([
      $this->createProvider([
        'zen-garden' => [
          'id' => 'zen-garden',
          'label' => 'Zen Garden',
          'category' => 'zen',
          'type' => 'predefined',
        ],
        'amber-glow' => [
          'id' => 'amber-glow',
          'label' => 'Amber Glow',
          'category' => 'amber',
          'type' => 'predefined',
        ],
      ]),
      $this->createProvider([
        'my-scheme' => [
          'id' => 'my-scheme',
          'label' => 'My Scheme',
          'category' => 'custom',
          'type' => 'custom',
        ],
      ]),
    ]);

    $categories = $registry->getCategories();
    $last = end($categories);
    self::assertSame('custom', $last);

    // Predefined should be sorted alphabetically.
    $nonCustom = array_filter(
      $categories,
      static fn($c): bool => $c !== 'custom',
    );
    $sorted = $nonCustom;
    sort($sorted);
    self::assertSame($sorted, array_values($nonCustom));
  }

  /**
   * Tests that a failing provider does not break the registry.
   */
  public function testFailingProviderIsSkipped(): void {
    $goodProvider = $this->createProvider([
      'good-scheme' => [
        'id' => 'good-scheme',
        'label' => 'Good',
        'category' => 'good',
        'type' => 'predefined',
      ],
    ]);

    $badProvider = $this->createMock(
      ColorSchemeProviderInterface::class,
    );
    $badProvider->method('getSchemes')
      ->willThrowException(new \RuntimeException('Provider error'));

    $registry = $this->createRegistry([
      $badProvider,
      $goodProvider,
    ]);

    $all = $registry->getAllSchemesByCategory();
    self::assertArrayHasKey('good', $all);
    self::assertCount(1, $all);
  }

  /**
   * Tests getScheme finds predefined schemes.
   */
  public function testGetSchemePredefined(): void {
    $registry = $this->createRegistry([
      $this->createProvider([
        'midnight' => [
          'id' => 'midnight',
          'label' => 'Midnight',
          'category' => 'dark',
          'css_uri' => '/css/midnight.css',
          'type' => 'predefined',
        ],
      ]),
    ]);

    $scheme = $registry->getScheme('midnight');
    self::assertNotNull($scheme);
    self::assertSame('Midnight', $scheme['label']);
  }

  /**
   * Tests getScheme finds custom schemes by prefix.
   */
  public function testGetSchemeCustomPrefix(): void {
    $registry = $this->createRegistry([
      $this->createProvider([
        'ai-generated' => [
          'id' => 'ai-generated',
          'label' => 'AI Generated',
          'category' => 'custom',
          'type' => 'custom',
        ],
      ]),
    ]);

    $scheme = $registry->getScheme('custom:ai-generated');
    self::assertNotNull($scheme);
    self::assertSame('AI Generated', $scheme['label']);
  }

  /**
   * Tests getScheme returns NULL for missing schemes.
   */
  public function testGetSchemeMissing(): void {
    $registry = $this->createRegistry([]);
    self::assertNull($registry->getScheme('nonexistent'));
  }

  /**
   * Tests getLibraryName for predefined and custom.
   *
   * Inverted for scheme rules step (c): a predefined scheme is one stylesheet
   * per page mode and ground set, so its library name carries both, and the
   * bare name a site-wide library_info_alter() used to rewrite no longer
   * resolves to anything.
   */
  public function testLibraryNames(): void {
    $registry = $this->createRegistry([
      $this->createProvider([
        'ocean' => [
          'id' => 'ocean',
          'label' => 'Ocean',
          'category' => 'blue',
          'type' => 'predefined',
        ],
      ]),
      $this->createProvider([
        'my-ai' => [
          'id' => 'my-ai',
          'label' => 'My AI scheme',
          'category' => 'custom',
          'type' => 'custom',
        ],
      ]),
    ]);

    self::assertSame(
      'apex_schemes/ocean--dark--saturated',
      $registry->getLibraryName('ocean', SchemeMode::Dark, GroundSet::Saturated),
    );
    // The bare predefined name names no stylesheet any more.
    self::assertNull($registry->getLibraryName('ocean', NULL, NULL));
    self::assertNull($registry->getLibraryName('ocean', SchemeMode::Dark, NULL));
    // A custom scheme owns its answers: whatever is passed, one library.
    self::assertSame(
      'apex_schemes/custom--my-ai',
      $registry->getLibraryName('custom:my-ai', NULL, NULL),
    );
    self::assertSame(
      'apex_schemes/custom--my-ai',
      $registry->getLibraryName('custom:my-ai', SchemeMode::Dark, GroundSet::Tinted),
    );

    // schemes__active stores the bare id (the picker writes 'my-ai', not
    // 'custom:my-ai'); branching on the prefix would return the unregistered
    // 'apex_schemes/my-ai' (hook_library_info_build() names custom libraries
    // 'custom--<id>'), and Drupal silently drops an unknown library.
    self::assertSame(
      'apex_schemes/custom--my-ai',
      $registry->getLibraryName('my-ai', NULL, NULL),
    );

    self::assertNull($registry->getLibraryName('nonexistent', SchemeMode::Light, GroundSet::Neutral));

    // A prefixed id for a scheme that does not exist resolves to nothing.
    self::assertNull($registry->getLibraryName('custom:deleted', NULL, NULL));
  }

  /**
   * Tests clearCache propagates to all providers.
   */
  public function testClearCachePropagates(): void {
    $provider1 = $this->createMock(
      ColorSchemeProviderInterface::class,
    );
    $provider1->method('getSchemes')->willReturn([]);
    $provider1->expects(self::once())->method('clearCache');

    $provider2 = $this->createMock(
      ColorSchemeProviderInterface::class,
    );
    $provider2->method('getSchemes')->willReturn([]);
    $provider2->expects(self::once())->method('clearCache');

    $registry = $this->createRegistry([
      $provider1,
      $provider2,
    ]);

    $registry->clearCache();
  }

  /**
   * Tests multiple providers in same category are merged.
   */
  public function testMultipleProvidersInSameCategory(): void {
    $provider1 = $this->createProvider([
      'scheme-a' => [
        'id' => 'scheme-a',
        'label' => 'A',
        'category' => 'shared',
        'type' => 'predefined',
      ],
    ]);

    $provider2 = $this->createProvider([
      'scheme-b' => [
        'id' => 'scheme-b',
        'label' => 'B',
        'category' => 'shared',
        'type' => 'predefined',
      ],
    ]);

    $registry = $this->createRegistry([
      $provider1,
      $provider2,
    ]);

    $shared = $registry->getSchemesByCategory('shared');
    self::assertCount(2, $shared);
    self::assertArrayHasKey('scheme-a', $shared);
    self::assertArrayHasKey('scheme-b', $shared);
  }

  /**
   * Tests empty registry returns no categories.
   */
  public function testEmptyRegistry(): void {
    $registry = $this->createRegistry([]);
    self::assertSame([], $registry->getAllSchemesByCategory());
    self::assertSame([], $registry->getCategories());
    self::assertFalse($registry->schemeExists('anything'));
  }

}
