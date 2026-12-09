<?php

declare(strict_types=1);

namespace Drupal\apex_color_editor\Hook;

use Drupal\apex_color_editor\ApexColorEditorDefaults;
use Drupal\Core\Hook\Attribute\Hook;

/**
 * Adds the apex_color_editor toggle to the APEX theme-settings schema.
 *
 * Kept in its own hook class WITHOUT a constructor. hook_config_schema_info_
 * alter() fires while config schema is built, which happens very early (module
 * install, cache rebuilds) before the container can resolve injected services.
 * A hook class that declares constructor dependencies therefore throws an
 * ArgumentCountError (0 arguments passed to its constructor) when this hook
 * fires early. Keeping this one dependency-free avoids that.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ApexColorEditorConfigSchema {

  /**
   * Implements hook_config_schema_info_alter().
   *
   * Adds schema for the editor toggle setting.
   *
   * @param array<string, mixed> $definitions
   *   An array of config schema definitions.
   */
  #[Hook('config_schema_info_alter')]
  public function configSchemaInfoAlter(array &$definitions): void {
    if (!isset($definitions['apex_theme.settings'])) {
      return;
    }

    $key = ApexColorEditorDefaults::TOGGLE;
    $definitions['apex_theme.settings']['mapping'][$key] = [
      'type' => 'boolean',
      'label' => 'Enable Live Region Color Editor',
      'default_value' => ApexColorEditorDefaults::TOGGLE_DEFAULT,
    ];
  }

}
