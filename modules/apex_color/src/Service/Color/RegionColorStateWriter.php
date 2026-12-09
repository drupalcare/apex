<?php

declare(strict_types=1);

namespace Drupal\apex_color\Service\Color;

use Drupal\apex\Service\RegionsProviderInterface;
use Drupal\apex\Service\Security\CssColorSanitizerInterface;
use Drupal\apex_color\ColorSettingKey;
use Drupal\Core\Config\ConfigFactoryInterface;

/**
 * Default implementation of the region color state writer.
 *
 * Owns the validation rules for writes. The key shape is ColorSettingKey's.
 * The controller regenerates the CSS file after a successful write, keeping
 * writes and rendering separate.
 *
 * @package Drupal\apex_color\Service\Color
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class RegionColorStateWriter implements RegionColorStateWriterInterface {

  /**
   * Constructs a RegionColorStateWriter.
   *
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   The config factory.
   * @param \Drupal\apex_color\Service\Color\ColorAttributeProviderInterface $attributeProvider
   *   Validates attribute keys.
   * @param \Drupal\apex\Service\RegionsProviderInterface $regionsProvider
   *   Validates region machine names.
   * @param \Drupal\apex\Service\Security\CssColorSanitizerInterface $cssColorSanitizer
   *   Validates individual color values.
   */
  public function __construct(
    private readonly ConfigFactoryInterface $configFactory,
    private readonly ColorAttributeProviderInterface $attributeProvider,
    private readonly RegionsProviderInterface $regionsProvider,
    private readonly CssColorSanitizerInterface $cssColorSanitizer,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function writeState(array $diff, string $themeName): bool {
    $config = $this->configFactory->getEditable($themeName . '.settings');
    $canonicalRegions = $this->regionsProvider->getRegions();

    foreach ($diff as $region => $colors) {
      // The JSON body carries untrusted shape.
      // @phpstan-ignore function.alreadyNarrowedType
      if (!is_string($region) || !isset($canonicalRegions[$region])) {
        continue;
      }
      // @phpstan-ignore function.alreadyNarrowedType
      if (!is_array($colors)) {
        continue;
      }
      foreach ($colors as $attrKey => $value) {
        // @phpstan-ignore function.alreadyNarrowedType
        if (!is_string($attrKey)) {
          continue;
        }
        if (!$this->attributeProvider->getAttribute($attrKey)) {
          continue;
        }
        $settingKey = ColorSettingKey::build($region, $attrKey);
        // @phpstan-ignore identical.alwaysFalse
        if ($value === '' || $value === NULL) {
          $config->clear($settingKey);
          continue;
        }
        // @phpstan-ignore function.alreadyNarrowedType
        if (!is_string($value) || !$this->cssColorSanitizer->isValid($value)) {
          continue;
        }
        $config->set($settingKey, $value);
      }
    }

    $config->save();
    return TRUE;
  }

  /**
   * {@inheritdoc}
   *
   * Scans every key with the `color__` prefix rather than iterating
   * the regions list, so the wipe catches keys from regions that no
   * longer exist or have been renamed. Keys ending in `_on` are
   * preserved — APEX convention for boolean toggles.
   */
  public function wipeAll(string $themeName): bool {
    $config = $this->configFactory->getEditable($themeName . '.settings');
    // @phpstan-ignore nullCoalesce.expr
    $allData = $config->getRawData() ?? [];
    foreach (array_keys($allData) as $key) {
      if (!is_string($key)) {
        continue;
      }
      if (str_starts_with($key, ColorSettingKey::prefix())
        && !str_ends_with($key, '_on')) {
        $config->clear($key);
      }
    }
    $config->save();
    return TRUE;
  }

}
