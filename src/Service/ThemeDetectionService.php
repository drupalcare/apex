<?php

declare(strict_types=1);

namespace Drupal\apex\Service;

use Drupal\Core\Cache\CacheBackendInterface;
use Drupal\Core\Extension\Exception\UnknownExtensionException;
use Drupal\Core\Extension\ThemeHandlerInterface;
use Drupal\Core\Theme\ThemeManagerInterface;

/**
 * Service to detect if active theme is APEX or any APEX descendant.
 *
 * This service provides efficient theme detection with internal caching
 * to avoid repeated theme hierarchy lookups within the same request.
 *
 * @package Drupal\apex\Service
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ThemeDetectionService implements ThemeDetectionServiceInterface {

  /**
   * The APEX theme machine name constant.
   */
  private const APEX_THEME_NAME = 'apex_theme';

  /**
   * Internal cache of detection results, keyed by active theme name.
   *
   * @var array<string, array<string, mixed>>
   */
  private array $detectionCache = [];

  /**
   * Constructs a ThemeDetectionService object.
   *
   * @param \Drupal\Core\Theme\ThemeManagerInterface $themeManager
   *   The theme manager service.
   * @param \Drupal\Core\Extension\ThemeHandlerInterface $themeHandler
   *   The theme handler service.
   * @param \Drupal\Core\Cache\CacheBackendInterface $cache
   *   The cache backend.
   */
  public function __construct(
    private readonly ThemeManagerInterface $themeManager,
    private readonly ThemeHandlerInterface $themeHandler,
    private readonly CacheBackendInterface $cache,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function isApexTheme(): bool {
    $theme = $this->getActiveThemeName();

    // Check internal cache first (within same request). Keyed by the active
    // theme, because core switches it mid-request (ThemeSettingsForm).
    if (isset($this->detectionCache[$theme]['is_apex'])) {
      return $this->detectionCache[$theme]['is_apex'];
    }

    // Check persistent cache.
    $cid = 'apex:theme_detection:' . $theme;
    if ($cached = $this->cache->get($cid)) {
      $this->detectionCache[$theme] = $cached->data;
      return $this->detectionCache[$theme]['is_apex'];
    }

    // Perform detection.
    $hierarchy = $this->getThemeHierarchy();
    $isApex = in_array(self::APEX_THEME_NAME, $hierarchy, TRUE);

    // Cache the result.
    $this->detectionCache[$theme] = [
      'is_apex' => $isApex,
      'hierarchy' => $hierarchy,
      'depth' => $this->calculateDepth($hierarchy),
    ];

    // Persist cache (cache per active theme)
    $this->cache->set($cid, $this->detectionCache[$theme], CacheBackendInterface::CACHE_PERMANENT, [
      'theme:' . $theme,
      'apex:theme_detection',
    ]);

    return $isApex;
  }

  /**
   * {@inheritdoc}
   */
  public function isApexBasedTheme(string $themeName): bool {
    if ($themeName === '') {
      return FALSE;
    }

    // Get theme hierarchy for the specified theme.
    $hierarchy = $this->buildThemeHierarchy($themeName);
    return in_array(self::APEX_THEME_NAME, $hierarchy, TRUE);
  }

  /**
   * {@inheritdoc}
   */
  public function getApexThemeDepth(): ?int {
    // Ensure detection has run.
    $this->isApexTheme();

    return $this->detectionCache[$this->getActiveThemeName()]['depth'] ?? NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function getThemeHierarchy(): array {
    $activeThemeName = $this->getActiveThemeName();

    // Check internal cache first (keyed by the active theme).
    if (isset($this->detectionCache[$activeThemeName]['hierarchy'])) {
      return $this->detectionCache[$activeThemeName]['hierarchy'];
    }

    // Build hierarchy for active theme.
    return $this->buildThemeHierarchy($activeThemeName);
  }

  /**
   * {@inheritdoc}
   */
  public function getActiveThemeName(): string {
    return $this->themeManager->getActiveTheme()->getName();
  }

  /**
   * {@inheritdoc}
   */
  public function getApexBaseThemeName(): ?string {
    if ($this->isApexTheme()) {
      return self::APEX_THEME_NAME;
    }
    return NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function clearCache(): void {
    $this->detectionCache = [];
    $cid = 'apex:theme_detection:' . $this->getActiveThemeName();
    $this->cache->delete($cid);
  }

  /**
   * Build theme hierarchy for a given theme.
   *
   * @param string $themeName
   *   The theme machine name.
   *
   * @return list<string>
   *   Array of theme names from specified theme to root base theme.
   */
  private function buildThemeHierarchy(string $themeName): array {
    if ($themeName === '') {
      return [];
    }

    $hierarchy = [$themeName];

    // Get theme info.
    try {
      $theme = $this->themeHandler->getTheme($themeName);
    }
    catch (UnknownExtensionException) {
      return $hierarchy;
    }
    // @phpstan-ignore booleanNot.alwaysFalse
    if (!$theme) {
      return $hierarchy;
    }

    // Walk up the base theme chain.
    $baseThemes = $theme->base_themes ?? [];
    foreach (array_keys($baseThemes) as $baseThemeName) {
      $hierarchy[] = $baseThemeName;
    }

    return $hierarchy;
  }

  /**
   * Calculate the depth of APEX in the theme hierarchy.
   *
   * @param list<string> $hierarchy
   *   The theme hierarchy array.
   *
   * @return int|null
   *   The depth level (0-based), or NULL if APEX not in hierarchy.
   */
  private function calculateDepth(array $hierarchy): ?int {
    $key = array_search(self::APEX_THEME_NAME, $hierarchy, TRUE);

    if ($key === FALSE) {
      return NULL;
    }

    return (int) $key;
  }

}
