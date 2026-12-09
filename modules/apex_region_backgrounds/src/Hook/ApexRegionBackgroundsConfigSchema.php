<?php

declare(strict_types=1);

namespace Drupal\apex_region_backgrounds\Hook;

use Drupal\apex_region_backgrounds\Service\RegionBackground\RegionBackgroundSettingsLoader;
use Drupal\Core\Hook\Attribute\Hook;

/**
 * Adds per-region background settings to the APEX theme-settings schema.
 *
 * Kept in its own hook class without a constructor: hook_config_schema_info_
 * alter() fires very early (module install, cache rebuilds) before the
 * container can resolve injected services, so constructor dependencies throw
 * an ArgumentCountError. It needs only static lists: the property table below
 * and the loader's region and enum constants.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ApexRegionBackgroundsConfigSchema {

  /**
   * Per-region config field definitions: THE owner of the property list.
   *
   * The feature provider derives its settings keys from these, and
   * RegionBackgroundPropertyDriftTest fails when the loader reads a property
   * that is not declared here, or declares one it never reads. The regions
   * come from RegionBackgroundSettingsLoader::SUPPORTED_REGIONS and the enum
   * choices from its ALLOWED_* lists, so each fact has one home.
   *
   * @var array<string, array{type: string, label: string, constraints?: array<string, mixed>}>
   */
  public const FIELDS = [
    'color_hex' => [
      'type' => 'string',
      'label' => 'Background color hex',
      'constraints' => [
        'Length' => ['max' => 7],
        // Empty is "no color"; anything else is a six-digit hex.
        'Regex' => ['pattern' => '/^(#[0-9a-fA-F]{6})?$/'],
      ],
    ],
    'color_opacity' => [
      'type' => 'integer',
      'label' => 'Background color opacity (%)',
      'constraints' => ['Range' => ['min' => 0, 'max' => 100]],
    ],
    'gradient_on' => [
      'type' => 'boolean',
      'label' => 'Create gradient',
    ],
    'gradient_angle' => [
      'type' => 'integer',
      'label' => 'Gradient angle (degrees)',
      'constraints' => ['Range' => ['min' => 0, 'max' => 360]],
    ],
    'gradient_color_2' => [
      'type' => 'string',
      'label' => 'Gradient color 2 hex',
      'constraints' => [
        'Length' => ['max' => 7],
        // Empty is "no color"; anything else is a six-digit hex.
        'Regex' => ['pattern' => '/^(#[0-9a-fA-F]{6})?$/'],
      ],
    ],
    'gradient_opacity_2' => [
      'type' => 'integer',
      'label' => 'Gradient color 2 opacity (%)',
      'constraints' => ['Range' => ['min' => 0, 'max' => 100]],
    ],
    'image_file_uri' => [
      'type' => 'string',
      'label' => 'Background image file URI',
    ],
    'image_size' => [
      'type' => 'string',
      'label' => 'Background image size',
      'constraints' => [
        'Choice' => [
          'choices' => RegionBackgroundSettingsLoader::ALLOWED_SIZE,
        ],
      ],
    ],
    'image_position_x' => [
      'type' => 'integer',
      'label' => 'Background image position X (%)',
      'constraints' => ['Range' => ['min' => 0, 'max' => 100]],
    ],
    'image_position_y' => [
      'type' => 'integer',
      'label' => 'Background image position Y (%)',
      'constraints' => ['Range' => ['min' => 0, 'max' => 100]],
    ],
    'image_repeat' => [
      'type' => 'string',
      'label' => 'Background image repeat',
      'constraints' => [
        'Choice' => [
          'choices' => RegionBackgroundSettingsLoader::ALLOWED_REPEAT,
        ],
      ],
    ],
    'blend_mode' => [
      'type' => 'string',
      'label' => 'Background blend mode',
      'constraints' => [
        'Choice' => [
          'choices' => RegionBackgroundSettingsLoader::ALLOWED_BLEND_MODE,
        ],
      ],
    ],
  ];

  /**
   * Implements hook_config_schema_info_alter().
   *
   * @param array<string, mixed> $definitions
   *   All known config schema definitions, passed by reference.
   */
  #[Hook('config_schema_info_alter')]
  public function configSchemaInfoAlter(array &$definitions): void {
    if (!isset($definitions['apex_theme.settings']['mapping'])) {
      return;
    }
    foreach (RegionBackgroundSettingsLoader::SUPPORTED_REGIONS as $regionId) {
      foreach (self::FIELDS as $property => $meta) {
        $key = RegionBackgroundSettingsLoader::settingKey($regionId, $property);
        $definition = [
          'type' => $meta['type'],
          'label' => $regionId . ' — ' . $meta['label'],
        ];
        // The bound travels with the field: one constant above owns it for
        // all 18 regions, so a form cannot end up stricter than the schema.
        if (isset($meta['constraints'])) {
          $definition['constraints'] = $meta['constraints'];
        }
        $definitions['apex_theme.settings']['mapping'][$key] = $definition;
      }
    }
  }

}
