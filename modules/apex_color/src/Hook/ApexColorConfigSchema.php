<?php

declare(strict_types=1);

namespace Drupal\apex_color\Hook;

use Drupal\apex\Service\RegionsProviderInterface;
use Drupal\apex_color\ColorSettingKey;
use Drupal\apex_color\Service\Color\ColorAttributeProviderInterface;
use Drupal\Core\Hook\Attribute\Hook;

/**
 * Generates the per-region color schema for the APEX theme-settings.
 *
 * Hook_config_schema_info_alter() fires very early (module install, cache
 * rebuilds), before the container can resolve injected services, so required
 * constructor dependencies would throw an ArgumentCountError.
 *
 * This hook needs the regions and color-attribute providers, so unlike the
 * pure {@see ApexColorEditorConfigSchema} they are nullable. When the
 * container is ready they are autowired; otherwise the guard below skips and
 * the schema is regenerated on the next container-ready rebuild.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ApexColorConfigSchema {

  /**
   * Constructs ApexColorConfigSchema.
   *
   * @param \Drupal\apex_color\Service\Color\ColorAttributeProviderInterface|null $attributeProvider
   *   The color attribute provider service, or NULL when instantiated before
   *   the container is ready.
   * @param \Drupal\apex\Service\RegionsProviderInterface|null $regionsProvider
   *   The regions provider service, or NULL when instantiated before the
   *   container is ready.
   */
  public function __construct(
    private readonly ?ColorAttributeProviderInterface $attributeProvider = NULL,
    private readonly ?RegionsProviderInterface $regionsProvider = NULL,
  ) {}

  /**
   * Implements hook_config_schema_info_alter().
   *
   * Dynamically generates schema for region color settings. The editor toggle
   * schema is added by apex_color_editor.
   *
   * @param array<string, mixed> $definitions
   *   An array of config schema definitions.
   */
  #[Hook('config_schema_info_alter')]
  public function configSchemaInfoAlter(array &$definitions): void {
    if (!isset($definitions['apex_theme.settings'])) {
      return;
    }
    if ($this->regionsProvider === NULL || $this->attributeProvider === NULL) {
      // Container not ready yet; schema is rebuilt once services exist.
      return;
    }

    $regions = $this->regionsProvider->getRegions();
    $colorGroups = $this->attributeProvider->getColorGroups();
    $allAttributes = $this->attributeProvider->getAllAttributes();

    // Build attribute metadata map.
    $attributeMetadata = [];
    foreach ($colorGroups as $group) {
      foreach ($group['fields'] as $attrKey) {
        $attributeMetadata[$attrKey] = [
          'label' => $allAttributes[$attrKey] ?? $attrKey,
          'description' => '',
        ];
      }
    }

    // Generate schema for each region + attribute combination.
    foreach ($regions as $regionKey => $regionInfo) {
      // RegionsProvider guarantees a 'label' for every region.
      $regionLabel = $regionInfo['label'];

      foreach ($attributeMetadata as $attrKey => $attrMeta) {
        $settingKey = ColorSettingKey::build($regionKey, $attrKey);

        $schema = [
          'type' => 'string',
          'label' => "{$regionLabel} - {$attrMeta['label']}",
        ];

        // @phpstan-ignore empty.offset
        if (!empty($attrMeta['description'])) {
          $schema['description'] = $attrMeta['description'];
        }

        $definitions['apex_theme.settings']['mapping'][$settingKey] = $schema;
      }
    }
  }

}
