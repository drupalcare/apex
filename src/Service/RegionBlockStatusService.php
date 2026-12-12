<?php

declare(strict_types=1);

namespace Drupal\apex\Service;

use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\Exception\UnknownExtensionException;
use Drupal\Core\Extension\ThemeHandlerInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Provides block status information for APEX theme regions.
 *
 * This service checks block assignments and status for regions,
 * providing counts and status information for the admin interface.
 *
 * @package Drupal\apex\Service
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class RegionBlockStatusService implements RegionBlockStatusServiceInterface {

  /**
   * Blocks grouped by region, keyed by theme name.
   *
   * Loaded once per theme per request via bulk query.
   *
   * @var array<string, array<string, list<\Drupal\block\BlockInterface>>>
   */
  private array $blocksByRegion = [];

  /**
   * Per-request visibility results with cache metadata.
   *
   * Keyed by "theme:region".
   *
   * @var array<string, bool>
   */
  private array $visibilityCache = [];

  /**
   * Collected cache metadata from visibility checks.
   *
   * Keyed by theme name. Stored so repeated calls to
   * getVisibleRegions() can replay metadata without
   * re-evaluating access.
   *
   * @var array<string, \Drupal\Core\Cache\CacheableMetadata>
   */
  private array $visibilityCacheMetadata = [];

  /**
   * Constructs a RegionBlockStatusService.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   * @param \Drupal\apex\Service\ThemeDetectionServiceInterface $themeDetection
   *   The theme detection service.
   * @param \Drupal\apex\Service\RegionsProviderInterface $regionsProvider
   *   The canonical region roster, which owns the container map.
   * @param \Drupal\Core\Extension\ThemeHandlerInterface $themeHandler
   *   The theme handler, which owns the list of a theme's regions.
   */
  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly ThemeDetectionServiceInterface $themeDetection,
    private readonly RegionsProviderInterface $regionsProvider,
    private readonly ThemeHandlerInterface $themeHandler,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function countEnabledRegionsPerContainer(?string $themeName = NULL): array {
    $theme = $themeName ?? $this->themeDetection->getActiveThemeName();
    $containerRegions = $this->regionsProvider->getContainerRegions();
    $counts = array_fill_keys(array_keys($containerRegions), 0);

    foreach ($containerRegions as $container => $regions) {
      foreach ($regions as $region) {
        if ($this->regionHasEnabledBlocks($region, $theme)) {
          $counts[$container]++;
        }
      }
    }

    return $counts;
  }

  /**
   * {@inheritdoc}
   */
  public function getRegionStatus(string $region, ?string $themeName = NULL): string {
    $theme = $themeName ?? $this->themeDetection->getActiveThemeName();
    $blocks = $this->getBlocksForRegion($region, $theme);

    if (empty($blocks)) {
      return self::STATUS_EMPTY;
    }

    $hasEnabled = array_filter($blocks, static fn($block) => $block->status());

    return !empty($hasEnabled) ? self::STATUS_ENABLED : self::STATUS_DISABLED;
  }

  /**
   * {@inheritdoc}
   */
  public function getAllRegionStatuses(?string $themeName = NULL): array {
    $theme = $themeName ?? $this->themeDetection->getActiveThemeName();
    $statuses = [];

    foreach ($this->regionsProvider->getContainerRegions() as $regions) {
      foreach ($regions as $region) {
        $statuses[$region] = $this->getRegionStatus($region, $theme);
      }
    }

    return $statuses;
  }

  /**
   * {@inheritdoc}
   */
  public function regionHasBlocks(string $region, ?string $themeName = NULL): bool {
    $theme = $themeName ?? $this->themeDetection->getActiveThemeName();
    $blocks = $this->getBlocksForRegion($region, $theme);
    return !empty($blocks);
  }

  /**
   * {@inheritdoc}
   */
  public function regionHasEnabledBlocks(string $region, ?string $themeName = NULL): bool {
    $theme = $themeName ?? $this->themeDetection->getActiveThemeName();
    $blocks = $this->getBlocksForRegion($region, $theme);

    if (empty($blocks)) {
      return FALSE;
    }

    return !empty(array_filter($blocks, static fn($block) => $block->status()));
  }

  /**
   * {@inheritdoc}
   */
  public function regionHasVisibleBlocks(
    string $region,
    ?CacheableMetadata $cacheability = NULL,
    ?string $themeName = NULL,
  ): bool {
    $theme = $themeName
      ?? $this->themeDetection->getActiveThemeName();
    $cacheKey = "{$theme}:{$region}";

    // Return cached result and replay stored metadata.
    if (isset($this->visibilityCache[$cacheKey])) {
      if (
        $cacheability !== NULL
        && isset($this->visibilityCacheMetadata[$cacheKey])
      ) {
        $cacheability->addCacheableDependency(
          $this->visibilityCacheMetadata[$cacheKey]
        );
      }
      return $this->visibilityCache[$cacheKey];
    }

    $blocks = $this->getBlocksForRegion($region, $theme);
    $regionMeta = new CacheableMetadata();

    // Placing, moving or deleting a block changes the answer, including for a
    // region with no blocks yet, where no block access result exists to carry
    // a tag. Core's BlockPageVariant adds the same list tag for the same
    // reason. Without the block module there is nothing to invalidate.
    if ($this->entityTypeManager->hasDefinition('block')) {
      $regionMeta->addCacheTags(
        $this->entityTypeManager->getDefinition('block')->getListCacheTags(),
      );
    }

    foreach ($blocks as $block) {
      $access = $block->access('view', NULL, TRUE);
      $regionMeta->addCacheableDependency($access);

      if ($access->isAllowed()) {
        $this->visibilityCache[$cacheKey] = TRUE;
        $this->visibilityCacheMetadata[$cacheKey] = $regionMeta;
        if ($cacheability !== NULL) {
          $cacheability->addCacheableDependency($regionMeta);
        }
        return TRUE;
      }
    }

    $this->visibilityCache[$cacheKey] = FALSE;
    $this->visibilityCacheMetadata[$cacheKey] = $regionMeta;
    if ($cacheability !== NULL) {
      $cacheability->addCacheableDependency($regionMeta);
    }
    return FALSE;
  }

  /**
   * {@inheritdoc}
   */
  public function getVisibleRegions(
    ?CacheableMetadata $cacheability = NULL,
    ?string $themeName = NULL,
  ): array {
    $theme = $themeName
      ?? $this->themeDetection->getActiveThemeName();

    // Get all regions defined in the theme.
    $themeRegions = $this->listVisibleRegions($theme);
    $visible = [];

    foreach (array_keys($themeRegions) as $region) {
      if (!is_string($region)) {
        continue;
      }
      $visible[$region] = $this->regionHasVisibleBlocks(
        $region,
        $cacheability,
        $theme,
      );
    }

    return $visible;
  }

  /**
   * Gets blocks assigned to a region.
   *
   * Uses bulk-loaded block data grouped by region. The first
   * call for a theme loads ALL blocks for that theme in a
   * single query and groups them by region. Subsequent calls
   * for any region of the same theme are free lookups.
   *
   * @param string $region
   *   The region machine name.
   * @param string $theme
   *   The theme machine name.
   *
   * @return list<\Drupal\block\BlockInterface>
   *   Array of block entities for the region.
   */
  private function getBlocksForRegion(
    string $region,
    string $theme,
  ): array {
    $this->ensureBlocksLoaded($theme);

    return $this->blocksByRegion[$theme][$region] ?? [];
  }

  /**
   * Bulk-loads all blocks for a theme and groups by region.
   *
   * Single query per theme per request. All subsequent
   * region lookups use the grouped map.
   *
   * @param string $theme
   *   The theme machine name.
   */
  private function ensureBlocksLoaded(string $theme): void {
    if (isset($this->blocksByRegion[$theme])) {
      return;
    }

    // The block module is optional (apex depends only on system), so a missing
    // block entity type means "no blocks". Any other storage failure is real
    // and is left to reach the caller instead of reading as an empty region.
    if (!$this->entityTypeManager->hasDefinition('block')) {
      $this->blocksByRegion[$theme] = [];
      return;
    }

    $blocks = $this->entityTypeManager
      ->getStorage('block')
      ->loadByProperties(['theme' => $theme]);

    // Group in a local map and store it only once the load has succeeded, so
    // a failed load is retried by the next call instead of being remembered
    // as "no blocks".
    $grouped = [];
    foreach ($blocks as $block) {
      $grouped[$block->getRegion()][] = $block;
    }
    $this->blocksByRegion[$theme] = $grouped;
  }

  /**
   * Lists a theme's visible regions, or an empty array if it is unknown.
   *
   * Replaces `system_region_list($theme, REGIONS_VISIBLE)` (deprecated in
   * 11.4) with `Theme::listVisibleRegions()`, which it delegated to
   * (`core/modules/system/system.module:348`).
   *
   * The `try`/`catch` is required: `system_region_list()` caught
   * `UnknownExtensionException` and returned `[]`
   * (`system.module:343-346`); `getTheme()` throws it instead.
   *
   * @param string $theme
   *   The theme machine name.
   *
   * @return array<int|string, \Drupal\Core\StringTranslation\TranslatableMarkup>
   *   Human-readable region labels keyed by region machine name. Empty when the
   *   theme is not installed. Keys are int|string because PHP turns a purely
   *   numeric region name into an int key (the caller's `is_string()` guard).
   */
  private function listVisibleRegions(string $theme): array {
    try {
      $extension = $this->themeHandler->getTheme($theme);
    }
    catch (UnknownExtensionException) {
      return [];
    }
    // Drupal 11.4+ returns a Theme, which lists its own regions.
    // @phpstan-ignore function.alreadyNarrowedType (true on 11.4+, not 11.3)
    if (is_callable([$extension, 'listVisibleRegions'])) {
      return $extension->listVisibleRegions();
    }
    // Drupal 11.3 returns a plain Extension and has no Theme class. Same
    // result as 11.3's system_region_list($theme, REGIONS_VISIBLE)
    // (11.3.x core/modules/system/system.module:309-328). Keep in step with
    // ThemeSettingsHelper::getThemeRegions().
    // @phpstan-ignore deadCode.unreachable (reached on Drupal 11.3)
    $hidden = array_flip($extension->info['regions_hidden'] ?? []);
    $regions = [];
    foreach ($extension->info['regions'] ?? [] as $name => $label) {
      if (!isset($hidden[$name])) {
        // phpcs:ignore Drupal.Semantics.FunctionT.NotLiteralString
        $regions[$name] = new TranslatableMarkup($label);
      }
    }
    return $regions;
  }

}
