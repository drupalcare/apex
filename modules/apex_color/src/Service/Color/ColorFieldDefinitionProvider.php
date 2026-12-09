<?php

declare(strict_types=1);

namespace Drupal\apex_color\Service\Color;

use Drupal\Component\Serialization\Yaml;
use Drupal\Core\Config\ConfigFactoryInterface;

/**
 * Provides centralized color field definitions.
 *
 * Reads the `apex_color.fields` config object, falling back to
 * `config/install/apex_color.fields.yml` when active config is stale or
 * missing a key (the `RegionsProvider` pattern).
 *
 * @package Drupal\apex_color\Service\Color
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ColorFieldDefinitionProvider implements ColorFieldDefinitionProviderInterface {

  /**
   * Cached YAML data, loaded on demand.
   *
   * @var array<string, mixed>|null
   */
  private ?array $yamlData = NULL;

  /**
   * Constructs a ColorFieldDefinitionProvider.
   *
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   The config factory.
   */
  public function __construct(
    private readonly ConfigFactoryInterface $configFactory,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function getFields(): array {
    return $this->readKey('fields');
  }

  /**
   * {@inheritdoc}
   */
  public function getFieldsByCategory(): array {
    return $this->readKey('fields_by_category');
  }

  /**
   * {@inheritdoc}
   */
  public function getFieldCategory(string $fieldId): string {
    foreach ($this->getFieldsByCategory() as $catId => $ids) {
      // The YAML loader can't prove key types.
      // @phpstan-ignore function.alreadyNarrowedType, function.alreadyNarrowedType, booleanOr.alwaysFalse
      if (!is_string($catId) || !is_array($ids)) {
        continue;
      }
      // The sequence holds attribute ids; strict so a non-string entry in
      // stored config cannot match by type juggling.
      if (in_array($fieldId, $ids, TRUE)) {
        return $catId;
      }
    }
    return 'background';
  }

  /**
   * {@inheritdoc}
   */
  public function getCategoryLegend(): array {
    return $this->readKey('category_legend');
  }

  /**
   * Reads a top-level key from active config, falling back to YAML.
   *
   * @param string $key
   *   The config key (e.g. `fields`, `category_legend`).
   *
   * @return array<mixed>
   *   The data. Empty array when neither source has the key.
   */
  private function readKey(string $key): array {
    $config = $this->configFactory->get('apex_color.fields');
    $value = $config->get($key);
    if (is_array($value) && $value !== []) {
      return $value;
    }
    $yaml = $this->loadYaml();
    return is_array($yaml[$key] ?? NULL) ? $yaml[$key] : [];
  }

  /**
   * Loads and caches the install-time YAML as a fallback source.
   *
   * @return array<string, mixed>
   *   The decoded YAML as a nested associative array.
   */
  private function loadYaml(): array {
    if ($this->yamlData !== NULL) {
      return $this->yamlData;
    }
    $yamlFile = dirname(__DIR__, 3)
      . '/config/install/apex_color.fields.yml';
    if (is_file($yamlFile)) {
      $contents = file_get_contents($yamlFile);
      if (is_string($contents) && $contents !== '') {
        $decoded = Yaml::decode($contents);
        $this->yamlData = is_array($decoded) ? $decoded : [];
        return $this->yamlData;
      }
    }
    $this->yamlData = [];
    return $this->yamlData;
  }

}
