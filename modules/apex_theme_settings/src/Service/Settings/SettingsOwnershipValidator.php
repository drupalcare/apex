<?php

declare(strict_types=1);

namespace Drupal\apex_theme_settings\Service\Settings;

use Drupal\apex\Service\Feature\ApexFeatureRegistryInterface;
use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Extension\ThemeHandlerInterface;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;

/**
 * Validates and cleans up APEX theme settings key ownership.
 *
 * Uses the feature registry as the authoritative source of which settings
 * keys belong to which modules. Keys following the APEX naming convention
 * ({module_suffix}__{feature}) that have no owning provider are orphaned
 * and can be safely removed.
 *
 * @package Drupal\apex_theme_settings\Service\Settings
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class SettingsOwnershipValidator implements SettingsOwnershipValidatorInterface {

  /**
   * Constructs a SettingsOwnershipValidator.
   *
   * @param \Drupal\apex\Service\Feature\ApexFeatureRegistryInterface $registry
   *   The APEX feature registry (source of settings key ownership).
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   The configuration factory for reading and writing theme settings.
   * @param \Drupal\Core\Extension\ThemeHandlerInterface $themeHandler
   *   The theme handler for listing installed themes.
   * @param \Drupal\apex\Service\ThemeDetectionServiceInterface $themeDetection
   *   The theme detection service for filtering APEX-based themes.
   * @param \Drupal\Core\Logger\LoggerChannelFactoryInterface $loggerFactory
   *   The logger channel factory.
   */
  public function __construct(
    private readonly ApexFeatureRegistryInterface $registry,
    private readonly ConfigFactoryInterface $configFactory,
    private readonly ThemeHandlerInterface $themeHandler,
    private readonly ThemeDetectionServiceInterface $themeDetection,
    private readonly LoggerChannelFactoryInterface $loggerFactory,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function validateAll(): array {
    $results = [];

    foreach (array_keys($this->themeHandler->listInfo()) as $themeName) {
      if (!$this->themeDetection->isApexBasedTheme($themeName)) {
        continue;
      }

      $orphaned = $this->getOrphanedKeys($themeName);

      if ($orphaned === []) {
        continue;
      }

      $results[$themeName] = $orphaned;

      $this->loggerFactory->get('apex')->warning(
        'Theme @theme has @count orphaned settings key(s) with no owning provider: @keys. '
        . 'This usually means a sub-module was disabled without clearing its settings. '
        . 'Re-enable the module and save the settings form, or run a config update hook.',
        [
          '@theme' => $themeName,
          '@count' => count($orphaned),
          '@keys' => implode(', ', $orphaned),
        ]
      );
    }

    return $results;
  }

  /**
   * {@inheritdoc}
   */
  public function getOrphanedKeys(string $themeName): array {
    $config = $this->configFactory->get($themeName . '.settings');
    $data = $config->getRawData();

    // @phpstan-ignore function.alreadyNarrowedType
    if (!is_array($data)) {
      return [];
    }

    $ownership = $this->registry->getSettingsOwnership();

    // Exact keys registered by enabled providers.
    $ownedKeys = array_keys($ownership);

    // Module prefixes (apex_layout -> layout__) cover dynamically generated
    // keys that getSettingsKeys() cannot enumerate, e.g. per-region colors.
    // Derived from every enabled provider, so modules whose whole settings
    // surface is dynamic (apex_color) are still protected.
    $ownedPrefixes = [];
    foreach (array_keys($this->registry->getEnabledFeatures()) as $moduleName) {
      // @phpstan-ignore function.alreadyNarrowedType
      if (!is_string($moduleName)) {
        continue;
      }
      $prefix = SettingsKeyPrefix::forModule($moduleName);
      if ($prefix !== NULL) {
        $ownedPrefixes[] = $prefix;
      }
    }

    $orphaned = [];

    foreach (array_keys($data) as $key) {
      if (!is_string($key)) {
        continue;
      }

      // The double underscore distinguishes APEX settings from core ones
      // ('logo', 'favicon', 'theme_settings').
      if (!str_contains($key, '__')) {
        continue;
      }

      // Exact match: explicitly registered by a provider.
      if (in_array($key, $ownedKeys, TRUE)) {
        continue;
      }

      // Prefix match: dynamically generated key for an enabled module.
      $ownedByPrefix = FALSE;
      foreach ($ownedPrefixes as $prefix) {
        if (str_starts_with($key, $prefix)) {
          $ownedByPrefix = TRUE;
          break;
        }
      }

      if (!$ownedByPrefix) {
        $orphaned[] = $key;
      }
    }

    return $orphaned;
  }

  /**
   * {@inheritdoc}
   */
  public function cleanOrphanedKeys(string $themeName): int {
    $orphaned = $this->getOrphanedKeys($themeName);

    if ($orphaned === []) {
      return 0;
    }

    $config = $this->configFactory->getEditable($themeName . '.settings');

    foreach ($orphaned as $key) {
      $config->clear($key);
    }

    $config->save();

    return count($orphaned);
  }

  /**
   * {@inheritdoc}
   */
  public function removeSettingsForModules(array $moduleNames): void {
    $apexThemes = $this->getApexThemeNames();

    if ($apexThemes === []) {
      return;
    }

    foreach ($moduleNames as $moduleName) {
      // @phpstan-ignore function.alreadyNarrowedType
      if (!is_string($moduleName)) {
        continue;
      }

      $prefix = SettingsKeyPrefix::forModule($moduleName);

      if ($prefix === NULL) {
        continue;
      }

      foreach ($apexThemes as $themeName) {
        $this->removeKeysByPrefix($themeName, $prefix);
      }
    }
  }

  /**
   * Returns machine names of all installed APEX-based themes.
   *
   * @return string[]
   *   Theme machine names.
   */
  private function getApexThemeNames(): array {
    $themes = [];

    foreach (array_keys($this->themeHandler->listInfo()) as $themeName) {
      if ($this->themeDetection->isApexBasedTheme($themeName)) {
        $themes[] = $themeName;
      }
    }

    return $themes;
  }

  /**
   * Removes all settings keys with the given prefix from a theme's config.
   *
   * @param string $themeName
   *   The theme machine name.
   * @param string $prefix
   *   The key prefix to match (e.g. 'preloader__').
   */
  private function removeKeysByPrefix(string $themeName, string $prefix): void {
    $config = $this->configFactory->getEditable($themeName . '.settings');
    $data = $config->getRawData();

    // @phpstan-ignore function.alreadyNarrowedType
    if (!is_array($data)) {
      return;
    }

    $changed = FALSE;

    foreach (array_keys($data) as $key) {
      if (is_string($key) && str_starts_with($key, $prefix)) {
        $config->clear($key);
        $changed = TRUE;
      }
    }

    if ($changed) {
      $config->save();
    }
  }

}
