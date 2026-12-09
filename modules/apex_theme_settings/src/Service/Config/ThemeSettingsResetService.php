<?php

declare(strict_types=1);

namespace Drupal\apex_theme_settings\Service\Config;

use Drupal\apex\Service\Feature\ApexFeatureRegistryInterface;
use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex_theme_settings\Service\Settings\SettingsKeyPrefix;
use Drupal\Core\Config\Config;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;

/**
 * Resets APEX theme settings for disabled features to their schema defaults.
 *
 * Module installed with its master toggle OFF on save: all {prefix}__* keys
 * except the toggle are reset to the schema default_value. (A module being
 * uninstalled is handled by SettingsOwnershipValidator, which deletes them.)
 *
 * The master toggle is {prefix}__on (e.g. 'preloader__on'); modules without
 * it are always active and never reset.
 *
 * @package Drupal\apex_theme_settings\Service\Config
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ThemeSettingsResetService implements ThemeSettingsResetServiceInterface {

  /**
   * Constructs a ThemeSettingsResetService.
   *
   * @param \Drupal\apex\Service\Feature\ApexFeatureRegistryInterface $registry
   *   The APEX feature registry (source of all installed providers).
   * @param \Drupal\apex_theme_settings\Service\Config\SchemaDefaultsResolverInterface $schemaDefaults
   *   The schema defaults resolver for reading default_value from schema.
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   The configuration factory for reading and writing theme settings.
   * @param \Drupal\apex\Service\ThemeDetectionServiceInterface $themeDetection
   *   The theme detection service for verifying APEX-based themes.
   * @param \Drupal\Core\Logger\LoggerChannelFactoryInterface $loggerFactory
   *   The logger channel factory.
   */
  public function __construct(
    private readonly ApexFeatureRegistryInterface $registry,
    private readonly SchemaDefaultsResolverInterface $schemaDefaults,
    private readonly ConfigFactoryInterface $configFactory,
    private readonly ThemeDetectionServiceInterface $themeDetection,
    private readonly LoggerChannelFactoryInterface $loggerFactory,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function resetDisabledFeatureSettings(string $themeName): void {
    if (!$this->themeDetection->isApexBasedTheme($themeName)) {
      return;
    }

    $config = $this->configFactory->getEditable($themeName . '.settings');
    $data = $config->getRawData();

    // @phpstan-ignore function.alreadyNarrowedType
    if (!is_array($data)) {
      return;
    }

    $resetCount = 0;

    foreach ($this->registry->getAll() as $provider) {
      $prefix = SettingsKeyPrefix::forModule($provider->getModuleName());

      if ($prefix === NULL) {
        continue;
      }

      // Master toggle key: {prefix}on (e.g. 'preloader__on', 'animation__on').
      // Modules without this key are always-active; no reset applies.
      $masterToggleKey = $prefix . 'on';

      if (!array_key_exists($masterToggleKey, $data)) {
        continue;
      }

      // Only reset when the feature is explicitly disabled (strict FALSE).
      // NULL, 0, or missing are treated as "not explicitly disabled".
      if ($data[$masterToggleKey] !== FALSE) {
        continue;
      }

      $resetCount += $this->resetPrefixToDefaults($config, $data, $prefix, $masterToggleKey);
    }

    if ($resetCount > 0) {
      $config->save();

      $this->loggerFactory->get('apex')->info(
        'Reset @count setting(s) to schema defaults for theme @theme (disabled feature cleanup).',
        ['@count' => $resetCount, '@theme' => $themeName],
      );
    }
  }

  /**
   * Resets all settings for a given prefix to their schema defaults.
   *
   * The master toggle key is preserved so the disabled state persists. A key
   * with no schema default is cleared rather than left stale.
   *
   * @param \Drupal\Core\Config\Config $config
   *   The writable theme settings config object (not yet saved).
   * @param array<string, mixed> $data
   *   The raw config data as returned by Config::getRawData().
   * @param string $prefix
   *   The settings key prefix, e.g. 'preloader__'.
   * @param string $masterToggleKey
   *   The master toggle key to preserve, e.g. 'preloader__on'.
   *
   * @return int
   *   Number of keys that were reset or cleared.
   */
  private function resetPrefixToDefaults(
    Config $config,
    array $data,
    string $prefix,
    string $masterToggleKey,
  ): int {
    $defaults = $this->schemaDefaults->getDefaultsForPrefix($prefix);
    $count = 0;

    foreach (array_keys($data) as $key) {
      // Skip non-string keys.
      // @phpstan-ignore function.alreadyNarrowedType
      if (!is_string($key)) {
        continue;
      }

      // Skip structural transport nodes (#type, #attached...).
      if ($key !== '' && $key[0] === '#') {
        continue;
      }

      if (!str_starts_with($key, $prefix)) {
        continue;
      }

      // The toggle carries the "disabled" state.
      if ($key === $masterToggleKey) {
        continue;
      }

      if (array_key_exists($key, $defaults)) {
        $config->set($key, $defaults[$key]);
      }
      else {
        // No schema default — clear the key so no stale value remains.
        $config->clear($key);
      }

      $count++;
    }

    return $count;
  }

}
