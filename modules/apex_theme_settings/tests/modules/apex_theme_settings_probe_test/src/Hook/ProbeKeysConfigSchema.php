<?php

declare(strict_types=1);

namespace Drupal\apex_theme_settings_probe_test\Hook;

use Drupal\Core\Hook\Attribute\Hook;

/**
 * Declares schema for the probe keys the settings-pipeline test plants.
 *
 * ThemeSettingsFormPipelineTest keeps keys that no feature provider owns (a
 * dynamically-generated key of an installed module, a gated probe under
 * color_editor__) through a real form save. Strict config schema rejects a
 * key the schema does not describe, and the save runs in the browser request,
 * so the keys need a definition. Real APEX modules do the same thing at
 * runtime for their per-region keys (apex_region_backgrounds
 * ApexRegionBackgroundsConfigSchema); this module is the test-sized copy.
 * Ownership is decided by the feature registry, not by schema, so declaring a
 * key here does not make it "owned".
 *
 * Checked: core ships no test config-schema fixture for a third-party
 * mapping, and disabling strict schema is a PHPCS error in the core standard.
 */
final class ProbeKeysConfigSchema {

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
    $definitions['apex_theme.settings']['mapping']['preloader__delay_value'] = [
      'type' => 'integer',
      'label' => 'Test probe: orphan of an uninstalled module',
    ];
    $definitions['apex_theme.settings']['mapping']['a11y__unschemad_probe'] = [
      'type' => 'string',
      'label' => 'Test probe: dynamic key of an installed module',
    ];
    $definitions['apex_theme.settings']['mapping']['color_editor__probe_value'] = [
      'type' => 'integer',
      'label' => 'Test probe: key gated by color_editor__on',
    ];
  }

}
