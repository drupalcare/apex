<?php

declare(strict_types=1);

namespace Drupal\apex_region_backgrounds\Feature;

use Drupal\apex_region_backgrounds\Hook\ApexRegionBackgroundsConfigSchema;
use Drupal\apex_region_backgrounds\Service\RegionBackground\RegionBackgroundSettingsLoader;
use Drupal\apex\Service\Feature\ApexFeatureProviderInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;

/**
 * Declares apex_region_backgrounds to the APEX Feature Registry.
 *
 * Registers the module's per-region background settings keys and
 * generated-CSS library with the APEX Feature Registry so parent
 * form builders can detect the module at runtime and swap their
 * "Enable this module" placeholder tab for the real field set.
 *
 * @package Drupal\apex_region_backgrounds\Feature
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ApexRegionBackgroundsFeatureProvider implements ApexFeatureProviderInterface {

  use StringTranslationTrait;

  /**
   * {@inheritdoc}
   */
  public function getModuleName(): string {
    return 'apex_region_backgrounds';
  }

  /**
   * {@inheritdoc}
   */
  public function getLabel(): string {
    return (string) $this->t('Region Backgrounds');
  }

  /**
   * {@inheritdoc}
   */
  public function getDescription(): string {
    return (string) $this->t('Upload a background image or set a custom color/gradient per region (shell_outer only). Overrides the scheme for that region via CSS variables.');
  }

  /**
   * {@inheritdoc}
   */
  public function getSettingsKeys(): array {
    $keys = [];

    $properties = array_keys(ApexRegionBackgroundsConfigSchema::FIELDS);
    foreach (RegionBackgroundSettingsLoader::SUPPORTED_REGIONS as $regionId) {
      foreach ($properties as $fieldName) {
        $keys[] = RegionBackgroundSettingsLoader::settingKey(
          $regionId,
          $fieldName,
        );
      }
    }

    return $keys;
  }

  /**
   * {@inheritdoc}
   */
  public function getLibraries(): array {
    return ['apex_region_backgrounds/region-backgrounds'];
  }

  /**
   * {@inheritdoc}
   */
  public function getDependencies(): array {
    return ['apex_theme_settings', 'apex_schemes'];
  }

  /**
   * {@inheritdoc}
   */
  public function getFormWeight(): int {
    return 100;
  }

}
