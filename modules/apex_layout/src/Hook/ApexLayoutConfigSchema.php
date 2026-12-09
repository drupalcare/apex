<?php

declare(strict_types=1);

namespace Drupal\apex_layout\Hook;

use Drupal\Core\Config\StorageInterface;
use Drupal\Core\Config\TypedConfigManagerInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Generates the per-content-type layout keys for apex_theme.settings.
 *
 * The form builder writes `layout__{region}_{n}col_{typeId}` for every node
 * type and `LayoutCalculator::getConfiguredLayout()` reads it back, but the
 * static schema can only declare the global `layout__{region}_{n}col` keys
 * because the node type ids are data, not code. This hook copies each global
 * key's definition (type and Choice list) once per node type, so the global
 * keys remain the one source for the allowed layouts.
 *
 * Hook_config_schema_info_alter() fires very early (module install, cache
 * rebuilds), before the container can resolve injected services, so the
 * dependencies are nullable and the guard below skips until they exist, the
 * same pattern as `ApexColorConfigSchema`. The node type ids are read from raw
 * config storage, never the entity API, so the alter loads no entities.
 *
 * Stored per-type values of a deleted node type are deliberately left alone
 * (stored-data change, owner follow-up): `config:inspect` reports them as an
 * unsupported key until they are removed.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ApexLayoutConfigSchema {

  /**
   * Constructs ApexLayoutConfigSchema.
   *
   * @param \Drupal\Core\Config\StorageInterface|null $configStorage
   *   The active config storage, or NULL when instantiated before the
   *   container is ready.
   * @param \Drupal\Core\Config\TypedConfigManagerInterface|null $typedConfigManager
   *   The typed config manager, or NULL when instantiated before the
   *   container is ready.
   */
  public function __construct(
    #[Autowire(service: 'config.storage')]
    private readonly ?StorageInterface $configStorage = NULL,
    #[Autowire(service: 'config.typed')]
    private readonly ?TypedConfigManagerInterface $typedConfigManager = NULL,
  ) {}

  /**
   * Implements hook_config_schema_info_alter().
   *
   * Reads the layout fragment directly rather than the merged
   * `apex_theme.settings` mapping, so the result does not depend on the order
   * in which this and the parent module's alter implementations run.
   *
   * @param array<string, mixed> $definitions
   *   An array of config schema definitions.
   */
  #[Hook('config_schema_info_alter')]
  public function configSchemaInfoAlter(array &$definitions): void {
    if (
      !isset($definitions['apex_theme.settings']['mapping'])
      || !isset($definitions['apex_apex_layout.theme_settings']['mapping'])
      || !is_array($definitions['apex_apex_layout.theme_settings']['mapping'])
    ) {
      return;
    }
    if ($this->configStorage === NULL) {
      // Container not ready yet; schema is rebuilt once services exist.
      return;
    }

    $typeIds = [];
    foreach ($this->configStorage->listAll('node.type.') as $name) {
      $typeIds[] = substr($name, strlen('node.type.'));
    }
    if ($typeIds === []) {
      return;
    }

    foreach ($definitions['apex_apex_layout.theme_settings']['mapping'] as $key => $definition) {
      if (
        !is_string($key)
        || !is_array($definition)
        || preg_match('/^layout__[a-z]+_\d+col$/', $key) !== 1
      ) {
        continue;
      }
      // A per-type value has no default of its own; the global key owns it.
      unset($definition['default_value']);
      $label = (string) ($definition['label'] ?? $key);
      foreach ($typeIds as $typeId) {
        $perTypeDefinition = $definition;
        $perTypeDefinition['label'] = "{$label} ({$typeId})";
        $definitions['apex_theme.settings']['mapping'][$key . '_' . $typeId] = $perTypeDefinition;
      }
    }
  }

  /**
   * Implements hook_ENTITY_TYPE_insert() for node_type.
   *
   * A new node type adds keys to the generated schema, so the cached typed
   * config definitions are stale until cleared.
   */
  #[Hook('node_type_insert')]
  public function nodeTypeInsert(): void {
    $this->typedConfigManager?->clearCachedDefinitions();
  }

  /**
   * Implements hook_ENTITY_TYPE_delete() for node_type.
   *
   * A deleted node type removes keys from the generated schema, so the cached
   * typed config definitions are stale until cleared. Stored per-type values
   * are not touched (see the class docblock).
   */
  #[Hook('node_type_delete')]
  public function nodeTypeDelete(): void {
    $this->typedConfigManager?->clearCachedDefinitions();
  }

}
