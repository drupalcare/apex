<?php

declare(strict_types=1);

namespace Drupal\apex_schemes\Service\ColorScheme;

use Drupal\apex_schemes\GroundSet;
use Drupal\apex_schemes\SchemeMode;
use Drupal\Core\Cache\CacheBackendInterface;
use Drupal\Core\Logger\LoggerChannelInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;

/**
 * Provides a unified registry for all color schemes.
 *
 * Collects schemes from tagged ColorSchemeProviderInterface
 * services and presents a single source of truth organized
 * in a hierarchical structure by category.
 *
 * @package Drupal\apex_schemes\Service\ColorScheme
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ColorSchemeRegistry implements ColorSchemeRegistryInterface {

  use StringTranslationTrait;

  /**
   * Cache ID for the scheme registry.
   *
   * The trailing number is the shape version of the cached array (provider
   * output: `id`, `label`, `category`, `type`, and `css_uri` for signature
   * schemes only; :3 dropped the generated `css_uri(s)`); bump
   * it whenever those keys change. The cache outlives a deployment, and a
   * renamed key left `libraryInfoBuild()` reading NULL and registering no
   * libraries, which Drupal drops silently while tests (which start from an
   * empty cache) stay green. A bump makes the old entry unreachable.
   */
  private const CACHE_ID = 'apex_schemes:registry:3';

  /**
   * Cache tag for invalidation.
   */
  private const CACHE_TAG = 'apex_color_schemes';

  /**
   * Cached scheme data.
   *
   * @var array<int|string, mixed>|null
   */
  private ?array $schemes = NULL;

  /**
   * The tagged scheme providers.
   *
   * @var \Drupal\apex_schemes\Service\ColorScheme\ColorSchemeProviderInterface[]
   */
  private readonly array $providers;

  /**
   * Constructs a ColorSchemeRegistry service.
   *
   * @param iterable<\Drupal\apex_schemes\Service\ColorScheme\ColorSchemeProviderInterface> $providers
   *   Tagged scheme providers collected via
   *   !tagged_iterator apex_schemes.scheme_provider.
   * @param \Drupal\Core\Cache\CacheBackendInterface $cache
   *   The cache backend.
   * @param \Drupal\Core\Logger\LoggerChannelInterface $logger
   *   The logger channel.
   */
  public function __construct(
    iterable $providers,
    private readonly CacheBackendInterface $cache,
    private readonly LoggerChannelInterface $logger,
  ) {
    $this->providers = $providers instanceof \Traversable
      ? iterator_to_array($providers)
      : $providers;
  }

  /**
   * {@inheritdoc}
   *
   * @return array<int|string, mixed>
   *   Hierarchical array of all schemes by category.
   */
  public function getAllSchemesByCategory(): array {
    if ($this->schemes !== NULL) {
      return $this->schemes;
    }

    $cached = $this->cache->get(self::CACHE_ID);
    if ($cached) {
      $this->schemes = $cached->data;
      return $this->schemes;
    }

    $this->schemes = $this->buildRegistry();

    $this->cache->set(
      self::CACHE_ID,
      $this->schemes,
      time() + 86400,
      [self::CACHE_TAG],
    );

    return $this->schemes;
  }

  /**
   * {@inheritdoc}
   *
   * @return list<int|string>
   *   Array of category machine names.
   */
  public function getCategories(): array {
    $schemes = $this->getAllSchemesByCategory();
    return array_keys($schemes);
  }

  /**
   * {@inheritdoc}
   *
   * @return array<string, \Drupal\Core\StringTranslation\TranslatableMarkup>
   *   Array of category_id => Human Label for form options.
   */
  public function getCategoryOptions(): array {
    $categories = $this->getCategories();
    $options = ['none' => $this->t('None')];

    foreach ($categories as $category) {
      $label = ucwords(str_replace('-', ' ', $category));
      $options[$category] = $this->t(
        '@label',
        ['@label' => $label],
      );
    }

    $none = $options['none'];
    unset($options['none']);
    asort($options);
    $options = ['none' => $none] + $options;

    return $options;
  }

  /**
   * {@inheritdoc}
   *
   * @return array<int|string, mixed>
   *   Array of scheme_id => scheme_data for the category.
   */
  public function getSchemesByCategory(
    string $category,
  ): array {
    $schemes = $this->getAllSchemesByCategory();
    return $schemes[$category] ?? [];
  }

  /**
   * {@inheritdoc}
   *
   * @return array<string, mixed>|null
   *   The scheme data array, or NULL if not found.
   */
  public function getScheme(string $schemeId): ?array {
    if (str_starts_with($schemeId, 'custom:')) {
      $customId = substr($schemeId, 7);
      $schemes = $this->getSchemesByCategory('custom');
      return $schemes[$customId] ?? NULL;
    }

    $allSchemes = $this->getAllSchemesByCategory();
    foreach ($allSchemes as $categorySchemes) {
      if (isset($categorySchemes[$schemeId])) {
        return $categorySchemes[$schemeId];
      }
    }

    return NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function getLibraryName(
    string $schemeId,
    ?SchemeMode $mode,
    ?GroundSet $groundSet,
  ): ?string {
    // Decide from the scheme's own type, never the shape of the id: a custom
    // scheme arrives both bare (the picker) and 'custom:'-prefixed (rules).
    // A bare id on the predefined path names a library that
    // hook_library_info_build() never registers ('custom--<id>'), and Drupal
    // drops an unknown library silently.
    $scheme = $this->getScheme($schemeId);
    if ($scheme === NULL) {
      return NULL;
    }

    $bareId = str_starts_with($schemeId, 'custom:')
      ? substr($schemeId, 7)
      : $schemeId;

    return match ($scheme['type'] ?? NULL) {
      'custom' => 'apex_schemes/custom--' . $bareId,
      // One style sheet per mode and ground set, so the name carries both: a
      // site-wide library cache can then never serve the wrong one. Without
      // both there is no style sheet to name.
      'predefined' => $mode === NULL || $groundSet === NULL
        ? NULL
        : 'apex_schemes/' . $bareId . '--' . $mode->value . '--' . $groundSet->value,
      default => 'apex_schemes/' . $bareId,
    };
  }

  /**
   * {@inheritdoc}
   */
  public function schemeExists(string $schemeId): bool {
    return $this->getScheme($schemeId) !== NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function clearCache(): void {
    $this->schemes = NULL;
    $this->cache->delete(self::CACHE_ID);

    foreach ($this->providers as $provider) {
      $provider->clearCache();
    }
  }

  /**
   * Builds the complete scheme registry from providers.
   *
   * @return array<int|string, mixed>
   *   Hierarchical array of all schemes by category.
   */
  private function buildRegistry(): array {
    $registry = [];

    foreach ($this->providers as $provider) {
      try {
        $schemes = $provider->getSchemes();
      }
      catch (\Exception $e) {
        $this->logger->warning(
          'Scheme provider failed: @error',
          ['@error' => $e->getMessage()],
        );
        continue;
      }

      foreach ($schemes as $schemeId => $schemeData) {
        $category = $schemeData['category']
          ?? 'miscellaneous';
        if (!isset($registry[$category])) {
          $registry[$category] = [];
        }
        $registry[$category][$schemeId] = $schemeData;
      }
    }

    // Sort categories; keep 'custom' at the end.
    uksort($registry, static function ($a, $b) {
      if ($a === 'custom') {
        return 1;
      }
      if ($b === 'custom') {
        return -1;
      }
      return strcmp($a, $b);
    });

    return $registry;
  }

}
