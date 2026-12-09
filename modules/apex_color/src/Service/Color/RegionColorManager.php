<?php

declare(strict_types=1);

namespace Drupal\apex_color\Service\Color;

use Drupal\apex\Service\RegionsProviderInterface;
use Drupal\apex_color\ColorSettingKey;
use Drupal\Core\Config\ConfigFactoryInterface;

/**
 * Reads the saved region colors out of a theme's settings.
 *
 * Writes live in `RegionColorStateWriter`; the single-region read is a
 * private helper for `getAllRegionColors()`.
 *
 * @package Drupal\apex_color\Service\Color
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class RegionColorManager implements RegionColorManagerInterface {

  /**
   * Constructs a RegionColorManager service.
   *
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   The config factory.
   * @param \Drupal\apex_color\Service\Color\ColorAttributeProviderInterface $attributeProvider
   *   The color attribute provider.
   * @param \Drupal\apex\Service\RegionsProviderInterface $regionsProvider
   *   The regions provider.
   */
  public function __construct(
    private readonly ConfigFactoryInterface $configFactory,
    private readonly ColorAttributeProviderInterface $attributeProvider,
    private readonly RegionsProviderInterface $regionsProvider,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function getAllRegionColors(string $theme): array {
    $allColors = [];
    foreach (array_keys($this->regionsProvider->getRegions()) as $region) {
      if (!is_string($region)) {
        continue;
      }
      $allColors[$region] = $this->readRegion($region, $theme);
    }
    return $allColors;
  }

  /**
   * Reads the saved color values for one region.
   *
   * @param string $region
   *   Region machine name.
   * @param string $theme
   *   Theme machine name.
   *
   * @return array<string, string>
   *   Attribute key => color value, empty string when unset.
   */
  private function readRegion(string $region, string $theme): array {
    $config = $this->configFactory->get($theme . '.settings');
    $colors = [];
    foreach ($this->attributeProvider->getAttributeKeys() as $attrKey) {
      // Config cannot prove its key types.
      // @phpstan-ignore function.alreadyNarrowedType
      if (!is_string($attrKey)) {
        continue;
      }
      $settingKey = ColorSettingKey::build($region, $attrKey);
      $value = $config->get($settingKey);
      $colors[$attrKey] = is_string($value) ? $value : '';
    }
    return $colors;
  }

}
