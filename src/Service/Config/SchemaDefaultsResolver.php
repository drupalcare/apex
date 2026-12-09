<?php

declare(strict_types=1);

namespace Drupal\apex\Service\Config;

use Drupal\Core\Config\TypedConfigManagerInterface;

/**
 * Reads default values from the merged APEX config schema.
 *
 * The contract is on the interface; this class reads the assembled mapping
 * once, keeps the keys that declare a default, and caches for the request.
 *
 * When getDefinition() throws (no discoverable schema: an install midway, a
 * test container without config), it reports no defaults and callers fall
 * through to their own value; it never invents one.
 *
 * @package Drupal\apex\Service\Config
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class SchemaDefaultsResolver implements SchemaDefaultsResolverInterface {

  /**
   * Schema type every APEX sub-module contributes its settings to.
   */
  private const APEX_SCHEMA_TYPE = 'apex_theme.settings';

  /**
   * In-memory cache of all defaults from the merged schema.
   *
   * NULL until first access, so "nothing declared a default" (an empty array)
   * is not re-read on every call.
   *
   * @var array<string, mixed>|null
   */
  private ?array $allDefaults = NULL;

  /**
   * Constructs a SchemaDefaultsResolver.
   *
   * @param \Drupal\Core\Config\TypedConfigManagerInterface $typedConfigManager
   *   The typed config manager for reading schema definitions.
   */
  public function __construct(
    private readonly TypedConfigManagerInterface $typedConfigManager,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function getDefaultsForPrefix(string $prefix): array {
    $result = [];

    foreach ($this->loadAllDefaults() as $key => $value) {
      if (str_starts_with($key, $prefix)) {
        $result[$key] = $value;
      }
    }

    return $result;
  }

  /**
   * {@inheritdoc}
   */
  public function getDefault(string $key): mixed {
    return $this->loadAllDefaults()[$key] ?? NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function hasDefault(string $key): bool {
    return array_key_exists($key, $this->loadAllDefaults());
  }

  /**
   * Loads and caches every declared default from the merged APEX schema.
   *
   * Reads apex_theme.settings, merged from the schema contributions of every
   * installed APEX sub-module, so a module's defaults are present exactly
   * when the module is. Non-string keys and #-prefixed transport nodes are
   * skipped before any other logic (recursive domain guard).
   *
   * @return array<string, mixed>
   *   All schema defaults keyed by setting name.
   */
  private function loadAllDefaults(): array {
    if ($this->allDefaults !== NULL) {
      return $this->allDefaults;
    }

    $this->allDefaults = [];

    try {
      $definition = $this->typedConfigManager
        ->getDefinition(self::APEX_SCHEMA_TYPE);
    }
    catch (\Exception) {
      // No schema is discoverable. Report no defaults rather than guess.
      return $this->allDefaults;
    }

    if (!isset($definition['mapping']) || !is_array($definition['mapping'])) {
      return $this->allDefaults;
    }

    foreach ($definition['mapping'] as $key => $keyDefinition) {
      // Gate 1: non-string key (integer children, positional items).
      if (!is_string($key)) {
        continue;
      }

      // Gate 2: Drupal structural transport nodes (#type, #attached...).
      if ($key !== '' && $key[0] === '#') {
        continue;
      }

      if (!is_array($keyDefinition)) {
        continue;
      }

      // array_key_exists, not isset: a declared default of NULL is a
      // declaration, and hasDefault() has to be able to see it.
      if (array_key_exists('default_value', $keyDefinition)) {
        $this->allDefaults[$key] = $keyDefinition['default_value'];
      }
    }

    return $this->allDefaults;
  }

}
