<?php

declare(strict_types=1);

namespace Drupal\apex_theme_settings\Service\Config;

use Drupal\apex\Service\Feature\ApexFeatureRegistryInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\TypedConfigManagerInterface;

/**
 * The one service that sets an arbitrary APEX theme setting.
 *
 * The contract is on the interface; this class holds the mechanics: resolve
 * the owner and shape of each key, coerce or refuse, write once, report.
 *
 * Accepted values are set on one editable config object and saved once, so a
 * batch lands together and emits one config event.
 *
 * @package Drupal\apex_theme_settings\Service\Config
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ThemeSettingsWriter implements ThemeSettingsWriterInterface {

  /**
   * The assembled schema type every APEX theme setting is declared under.
   *
   * The same constant `SchemaDefaultsResolver` reads.
   */
  private const APEX_SCHEMA_TYPE = 'apex_theme.settings';

  /**
   * Cached per-key schema definitions.
   *
   * @var array<string, array<string, mixed>>|null
   */
  private ?array $definitions = NULL;

  /**
   * Constructs a ThemeSettingsWriter.
   *
   * @param \Drupal\apex\Service\Feature\ApexFeatureRegistryInterface $featureRegistry
   *   Says which installed module owns each settings key.
   * @param \Drupal\Core\Config\TypedConfigManagerInterface $typedConfigManager
   *   Supplies each key's declared type, default and allowed values.
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   Where the values are written.
   */
  public function __construct(
    private readonly ApexFeatureRegistryInterface $featureRegistry,
    private readonly TypedConfigManagerInterface $typedConfigManager,
    private readonly ConfigFactoryInterface $configFactory,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function write(array $values, string $themeName): array {
    $applied = [];
    $rejected = [];
    $ownership = $this->featureRegistry->getSettingsOwnership();
    $config = $this->configFactory->getEditable($themeName . '.settings');

    foreach ($values as $key => $value) {
      // Untrusted shape: callers include request bodies and model output.
      // @phpstan-ignore function.alreadyNarrowedType
      if (!is_string($key)) {
        continue;
      }

      if (!isset($ownership[$key])) {
        $rejected[$key] = 'No installed module owns this setting. It may '
          . 'belong to a module that is not enabled, or the name may be wrong.';
        continue;
      }

      $definition = $this->definitionFor($key);

      if ($definition === NULL) {
        // Owned but unschema'd: refused, since such a key cannot be exported
        // or validated.
        $rejected[$key] = 'The setting has no config schema, so its value '
          . 'cannot be checked. Report this to the module maintainer.';
        continue;
      }

      $coerced = $this->coerce($value, $definition);

      if ($coerced === NULL) {
        $rejected[$key] = $this->expectationFor($definition);
        continue;
      }

      $config->set($key, $coerced);
      $applied[$key] = $coerced;
    }

    if ($applied !== []) {
      $config->save();
    }

    return ['applied' => $applied, 'rejected' => $rejected];
  }

  /**
   * {@inheritdoc}
   */
  public function describe(string $key): ?array {
    $ownership = $this->featureRegistry->getSettingsOwnership();

    if (!isset($ownership[$key])) {
      return NULL;
    }

    $definition = $this->definitionFor($key) ?? [];

    return [
      'key' => $key,
      'module' => $ownership[$key],
      'type' => is_string($definition['type'] ?? NULL) ? $definition['type'] : 'unknown',
      'default' => $definition['default_value'] ?? NULL,
      'choices' => $this->choicesFor($definition),
    ];
  }

  /**
   * The schema definition for one key.
   *
   * @param string $key
   *   The setting key.
   *
   * @return array<string, mixed>|null
   *   The definition, or NULL when the key is not declared.
   */
  private function definitionFor(string $key): ?array {
    if ($this->definitions === NULL) {
      $this->definitions = [];

      try {
        $definition = $this->typedConfigManager->getDefinition(self::APEX_SCHEMA_TYPE);
      }
      catch (\Exception) {
        // As SchemaDefaultsResolver: no schema, so every write is refused.
        return NULL;
      }

      $mapping = $definition['mapping'] ?? [];

      if (is_array($mapping)) {
        foreach ($mapping as $name => $keyDefinition) {
          if (is_string($name) && is_array($keyDefinition)) {
            $this->definitions[$name] = $keyDefinition;
          }
        }
      }
    }

    return $this->definitions[$key] ?? NULL;
  }

  /**
   * Turns a submitted value into the type the schema declares, or refuses.
   *
   * Scalars are coerced (the string "true" from a JSON body means TRUE);
   * anything ambiguous is refused.
   *
   * @param mixed $value
   *   The submitted value.
   * @param array<string, mixed> $definition
   *   The key's schema definition.
   *
   * @return mixed
   *   The value to store, or NULL when it cannot be accepted.
   */
  private function coerce(mixed $value, array $definition): mixed {
    $type = is_string($definition['type'] ?? NULL) ? $definition['type'] : '';
    $choices = $this->choicesFor($definition);

    if (is_array($value) || is_object($value)) {
      // Only scalars; nested values need their own handling.
      return NULL;
    }

    $coerced = match ($type) {
      'boolean' => $this->toBoolean($value),
      'integer' => is_numeric($value) ? (int) $value : NULL,
      'float' => is_numeric($value) ? (float) $value : NULL,
      default => is_scalar($value) ? (string) $value : NULL,
    };

    if ($coerced === NULL) {
      return NULL;
    }

    // A Choice constraint means these values and no others.
    if ($choices !== [] && !in_array((string) $coerced, $choices, TRUE)) {
      return NULL;
    }

    return $coerced;
  }

  /**
   * Reads a boolean out of the several ways one arrives.
   *
   * @param mixed $value
   *   The submitted value.
   *
   * @return bool|null
   *   The boolean, or NULL when the value does not express one.
   */
  private function toBoolean(mixed $value): ?bool {
    if (is_bool($value)) {
      return $value;
    }

    $normalized = is_scalar($value) ? strtolower(trim((string) $value)) : '';

    return match ($normalized) {
      'true', '1', 'yes', 'on' => TRUE,
      'false', '0', 'no', 'off' => FALSE,
      default => NULL,
    };
  }

  /**
   * The allowed values a Choice constraint declares.
   *
   * @param array<string, mixed> $definition
   *   The key's schema definition.
   *
   * @return list<string>
   *   Allowed values, empty when the key is unconstrained.
   */
  private function choicesFor(array $definition): array {
    $constraints = $definition['constraints'] ?? NULL;

    if (!is_array($constraints)) {
      return [];
    }

    $choice = $constraints['Choice'] ?? NULL;

    if (!is_array($choice)) {
      return [];
    }

    $choices = $choice['choices'] ?? NULL;

    if (!is_array($choices)) {
      return [];
    }

    return array_values(array_map(
      static fn (mixed $one): string => is_scalar($one) ? (string) $one : '',
      $choices,
    ));
  }

  /**
   * A sentence saying what the setting would have accepted.
   *
   * Names the type and allowed values so the refusal is actionable.
   *
   * @param array<string, mixed> $definition
   *   The key's schema definition.
   *
   * @return string
   *   The explanation.
   */
  private function expectationFor(array $definition): string {
    $type = is_string($definition['type'] ?? NULL) ? $definition['type'] : 'value';
    $choices = $this->choicesFor($definition);

    if ($choices !== []) {
      return sprintf(
        'The value is not allowed here. This setting accepts one of: %s.',
        implode(', ', $choices),
      );
    }

    return sprintf('The value is not a valid %s for this setting.', $type);
  }

}
