<?php

declare(strict_types=1);

namespace Drupal\apex_color\Service\Color;

use Drupal\apex\Service\RegionsProviderInterface;
use Drupal\apex\Service\Security\CssColorSanitizerInterface;
use Drupal\apex_color\ColorSettingKey;
use Drupal\Core\Config\ConfigFactoryInterface;

/**
 * Collects admin-entered per-region colors from theme config.
 *
 * Sparse counterpart to `RegionColorStateReader`: only regions with at least
 * one non-empty attribute are returned. Feeds the shared
 * `RegionVariableCssRenderer`. The grouping logic lives in that renderer, so
 * this is a thin data-shaping layer.
 *
 * Trust boundary: the returned value is interpolated into a declaration
 * written to `public://apex/region-colors.css`, which every anonymous visitor
 * downloads. `RegionColorStateWriter` validates only its one POST endpoint;
 * `drush config:set`, config import, snapshots, migrations and form alters
 * write `color__*` without it. So the value is sanitized here on the read
 * path and a failing value is dropped. The write-time check stays as defense
 * in depth.
 *
 * @package Drupal\apex_color\Service\Color
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ColorOptimizer implements ColorOptimizerInterface {

  /**
   * Constructs a ColorOptimizer service.
   *
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   The config factory.
   * @param \Drupal\apex_color\Service\Color\ColorAttributeProviderInterface $colorAttributeProvider
   *   Provides the canonical list of color attribute keys.
   * @param \Drupal\apex\Service\RegionsProviderInterface $regionsProvider
   *   Provides the canonical list of region machine names.
   * @param \Drupal\apex\Service\Security\CssColorSanitizerInterface $cssColorSanitizer
   *   The suite's one color guard, applied on the read path.
   */
  public function __construct(
    private readonly ConfigFactoryInterface $configFactory,
    private readonly ColorAttributeProviderInterface $colorAttributeProvider,
    private readonly RegionsProviderInterface $regionsProvider,
    private readonly CssColorSanitizerInterface $cssColorSanitizer,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function collectColors(string $themeName): array {
    $config = $this->configFactory->get($themeName . '.settings');
    // @phpstan-ignore nullCoalesce.expr
    $allConfig = $config->getRawData() ?? [];
    $attrs = $this->colorAttributeProvider->getAttributeKeys();
    $regions = $this->regionsProvider->getAllRegions();

    $colors = [];
    foreach ($regions as $region) {
      // Config cannot prove its key types.
      // @phpstan-ignore function.alreadyNarrowedType
      if (!is_string($region)) {
        continue;
      }
      $regionColors = [];
      foreach ($attrs as $attr) {
        // @phpstan-ignore function.alreadyNarrowedType
        if (!is_string($attr)) {
          continue;
        }
        $settingKey = ColorSettingKey::build($region, $attr);
        $value = $allConfig[$settingKey] ?? NULL;
        if (!is_string($value) || $value === '') {
          continue;
        }
        // No gradients, as in the write-time guard: a region color is one
        // color value.
        $safe = $this->cssColorSanitizer->sanitize($value);
        if ($safe !== NULL) {
          $regionColors[$attr] = $safe;
        }
      }
      if ($regionColors !== []) {
        $colors[$region] = $regionColors;
      }
    }

    return $colors;
  }

}
