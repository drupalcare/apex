<?php

declare(strict_types=1);

namespace Drupal\apex\Hook;

use Drupal\Core\Hook\Attribute\Hook;

/**
 * Reassembles the APEX theme-settings config schema.
 *
 * Its own hook class, deliberately without a constructor, so the
 * ClassResolver can instantiate it at any bootstrap phase:
 * `hook_config_schema_info_alter()` fires very early (module install, cache
 * rebuilds) before the container can resolve injected services, and a hook
 * class with constructor dependencies (like {@see ApexHooks}) would throw
 * `ArgumentCountError`. apex_ai_gateway's ColorSchemeEntityTypeInfo uses the
 * same pattern for hook_entity_type_alter().
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ApexConfigSchemaInfo {

  /**
   * Implements hook_config_schema_info_alter().
   *
   * Each feature module ships its keys as an `apex_<module>.theme_settings`
   * mapping fragment rather than redefining `apex_theme.settings` directly,
   * because
   * \Drupal\Core\Config\Schema\ConfigSchemaDiscovery::getDefinitions()
   * OVERWRITES (does not merge) duplicate top-level schema keys — so direct
   * redefinition would let only the last-discovered module keep its schema and
   * silently drop every other module's keys. Here every fragment's mapping is
   * merged into the base `apex_theme.settings` (owned by apex_theme_settings).
   *
   * Discovery is by naming convention, so the parent hardcodes no sub-module
   * names. Base keys win over fragment keys on a collision.
   *
   * @param array<string, array<string, mixed>> $definitions
   *   Config schema definitions, keyed by type name.
   */
  #[Hook('config_schema_info_alter')]
  public function configSchemaInfoAlter(array &$definitions): void {
    if (!isset($definitions['apex_theme.settings']['mapping'])) {
      return;
    }
    foreach ($definitions as $type => $definition) {
      // @phpstan-ignore function.alreadyNarrowedType
      if (!is_string($type)) {
        continue;
      }
      if (
        $type !== 'apex_theme.settings'
        && str_starts_with($type, 'apex_')
        && str_ends_with($type, '.theme_settings')
        && isset($definition['mapping'])
        && is_array($definition['mapping'])
      ) {
        $definitions['apex_theme.settings']['mapping'] += $definition['mapping'];
      }
    }
  }

}
