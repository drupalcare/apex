<?php

declare(strict_types=1);

namespace Drupal\apex_layout\Service\Layout;

use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex_layout\ApexLayoutDefaults;
use Drupal\Core\Cache\CacheTagsInvalidatorInterface;
use Drupal\Core\Extension\ThemeSettingsProvider;

/**
 * Provides layout calculation for APEX theme container regions.
 *
 * Determines the CSS layout class for container regions from active
 * sub-regions and theme configuration, with per-content-type overrides and
 * smart defaults for main sidebars. Container children come from
 * CONTAINER_CHILDREN on the interface, which matches the template partials.
 *
 * @package Drupal\apex_layout\Service\Layout
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class LayoutCalculator implements LayoutCalculatorInterface {

  /**
   * Constructs a LayoutCalculator service.
   *
   * @param \Drupal\apex_layout\Service\Layout\LayoutOptionsProviderInterface $optionsProvider
   *   The layout options provider service.
   * @param \Drupal\apex\Service\ThemeDetectionServiceInterface $themeDetection
   *   The theme detection service.
   * @param \Drupal\Core\Cache\CacheTagsInvalidatorInterface $cacheTagsInvalidator
   *   The cache tags invalidator.
   * @param \Drupal\Core\Extension\ThemeSettingsProvider $themeSettingsProvider
   *   The theme settings provider.
   */
  public function __construct(
    private readonly LayoutOptionsProviderInterface $optionsProvider,
    private readonly ThemeDetectionServiceInterface $themeDetection,
    private readonly CacheTagsInvalidatorInterface $cacheTagsInvalidator,
    private readonly ThemeSettingsProvider $themeSettingsProvider,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function calculateLayout(string $container, array $page, ?string $contentType = NULL): string {
    // Validate container name.
    if (!in_array($container, self::CONTAINER_GROUPS, TRUE)) {
      return LayoutOptionsProviderInterface::DEFAULT_SINGLE_COLUMN;
    }

    // Count active sub-regions.
    $columnCount = $this->countActiveRegions($container, $page);

    // Handle single or no columns.
    if ($columnCount <= 1) {
      return LayoutOptionsProviderInterface::DEFAULT_SINGLE_COLUMN;
    }

    // Try to get configured layout (with per-type override if applicable).
    $configuredLayout = $this->getConfiguredLayout($container, $columnCount, $contentType);

    if ($configuredLayout !== NULL) {
      return $configuredLayout;
    }

    // Apply smart defaults for main region with 2 columns.
    if ($container === 'main' && $columnCount === 2) {
      $hasFirst = $this->regionHasContent('sidebar_first', $page);
      $hasSecond = $this->regionHasContent('sidebar_second', $page);
      return $this->optionsProvider->getSmartMainDefault($hasFirst, $hasSecond);
    }

    // Return default layout for column count.
    return $this->optionsProvider->getDefaultLayout($container, $columnCount);
  }

  /**
   * {@inheritdoc}
   */
  public function countActiveRegions(string $container, array $page): int {
    $children = self::CONTAINER_CHILDREN[$container] ?? [];
    if ($children === []) {
      return 0;
    }

    $count = 0;
    foreach ($children as $region) {
      if ($this->regionHasContent($region, $page)) {
        $count++;
      }
    }

    return $count;
  }

  /**
   * {@inheritdoc}
   */
  public function regionHasContent(string $region, array $page): bool {
    // Simple check matching theme's original logic.
    return !empty($page[$region]);
  }

  /**
   * {@inheritdoc}
   */
  public function getConfiguredLayout(string $container, int $columnCount, ?string $contentType = NULL): ?string {
    // Check per-content-type override first.
    if ($contentType !== NULL && $this->isPerTypeLayoutEnabled($container)) {
      $overrideKey = "layout__{$container}_{$columnCount}col_{$contentType}";
      $override = $this->getThemeSetting($overrideKey);
      if (!empty($override)) {
        return $override;
      }
    }

    // Get global layout setting.
    $settingKey = "layout__{$container}_{$columnCount}col";
    $layout = $this->getThemeSetting($settingKey);

    return !empty($layout) ? $layout : NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function getMobileLayoutOrder(): ?string {
    $value = $this->getThemeSetting('layout__mobile_order');
    return !empty($value) ? $value : NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function isPerTypeLayoutEnabled(string $container): bool {
    $settingKey = ApexLayoutDefaults::perTypeToggleKey($container);
    return (bool) $this->getThemeSetting($settingKey);
  }

  /**
   * {@inheritdoc}
   */
  public function classToGridColumns(string $layoutClass): string {
    // Trust boundary: the class comes from theme settings, which a config
    // import can set freely (the schema Choice is not enforced on a
    // simple-config write), and the result is printed into a style attribute.
    // Twig does not escape `;`, so an unvalidated value could append CSS
    // declarations. Anything but the generated shape yields '' (base rule).
    if (preg_match('/^apex-grid-\d+(-\d+)*$/', $layoutClass) !== 1) {
      return '';
    }

    // Strip 'apex-grid-' prefix (10 characters).
    $parts = substr($layoutClass, 10);

    // Single column: the base .apex-grid rule applies.
    if ($parts === '1') {
      return '';
    }

    // Equal columns: 'apex-grid-N' → 'repeat(N,minmax(0,1fr))'.
    if (is_numeric($parts)) {
      return 'repeat(' . $parts . ',minmax(0,1fr))';
    }

    // Custom ratios: '2-1-1' → 'minmax(0,2fr) minmax(0,1fr) minmax(0,1fr)'.
    return implode(' ', array_map(
      static fn(string $f): string => 'minmax(0,' . $f . 'fr)',
      explode('-', $parts),
    ));
  }

  /**
   * {@inheritdoc}
   */
  public function clearCache(): void {
    $this->cacheTagsInvalidator->invalidateTags([self::CACHE_TAG]);
  }

  /**
   * Gets a theme setting value using the theme settings provider.
   *
   * @param string $key
   *   The setting key.
   *
   * @return mixed
   *   The setting value, or NULL if not set.
   */
  private function getThemeSetting(string $key): mixed {
    return $this->themeSettingsProvider->getSetting(
      $key,
      $this->themeDetection->getActiveThemeName(),
    );
  }

}
