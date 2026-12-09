<?php

declare(strict_types=1);

namespace Drupal\apex_color\Feature;

use Drupal\apex\Service\Feature\ApexFeatureProviderBase;

/**
 * Declares apex_color to the APEX Feature Registry.
 *
 * All settings are dynamic (`color__{region}_{attr}`), so
 * `getSettingsKeys()` is empty; the registry enforces the `color__` prefix at
 * save time (`SettingsOwnershipValidator::getOrphanedKeys()`).
 *
 * @package Drupal\apex_color\Feature
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class ApexColorFeatureProvider extends ApexFeatureProviderBase {

  /**
   * {@inheritdoc}
   */
  public function getModuleName(): string {
    return 'apex_color';
  }

  /**
   * {@inheritdoc}
   */
  public function getLabel(): string {
    return 'Region Color CSS';
  }

  /**
   * {@inheritdoc}
   */
  public function getDescription(): string {
    return 'Color field definitions, sanitizer, optimizer, and region color CSS pipeline.';
  }

  /**
   * {@inheritdoc}
   */
  public function getSettingsKeys(): array {
    return [];
  }

  /**
   * {@inheritdoc}
   */
  public function getLibraries(): array {
    return [
      'apex_color/region-colors',
    ];
  }

}
