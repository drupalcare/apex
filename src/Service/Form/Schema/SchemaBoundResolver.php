<?php

declare(strict_types=1);

namespace Drupal\apex\Service\Form\Schema;

use Drupal\Core\Config\TypedConfigManagerInterface;

/**
 * Default implementation: reads bounds straight from the typed-config schema.
 *
 * See the interface for why this exists and why it clamps rather than
 * validates.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class SchemaBoundResolver implements SchemaBoundResolverInterface {

  /**
   * Constructs a SchemaBoundResolver.
   *
   * @param \Drupal\Core\Config\TypedConfigManagerInterface $typedConfigManager
   *   The typed config manager, which owns the schema definitions.
   */
  public function __construct(
    private readonly TypedConfigManagerInterface $typedConfigManager,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function maxLength(string $schemaType, string $key): ?int {
    if (!$this->typedConfigManager->hasDefinition($schemaType)) {
      return NULL;
    }

    $definition = $this->typedConfigManager->getDefinition($schemaType);
    $max = $definition['mapping'][$key]['constraints']['Length']['max'] ?? NULL;

    // A non-numeric declaration is a schema authoring error, not a bound;
    // (int) 'abc' is 0 and would truncate every value to nothing.
    return is_int($max) || (is_string($max) && ctype_digit($max))
      ? (int) $max
      : NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function applyStringBound(
    array $element,
    string $schemaType,
    string $key,
  ): array {
    $max = $this->maxLength($schemaType, $key);
    if ($max === NULL || $max <= 0) {
      return $element;
    }

    $element['#maxlength'] = $max;

    // The clamp: a longer stored value would return as #default_value and
    // block every later save of this form.
    $default = $element['#default_value'] ?? NULL;
    if (is_string($default) && mb_strlen($default) > $max) {
      $element['#default_value'] = mb_substr($default, 0, $max);
    }

    return $element;
  }

  /**
   * {@inheritdoc}
   */
  public function range(string $schemaType, string $key): array {
    if (!$this->typedConfigManager->hasDefinition($schemaType)) {
      return ['min' => NULL, 'max' => NULL];
    }

    $definition = $this->typedConfigManager->getDefinition($schemaType);
    $range = $definition['mapping'][$key]['constraints']['Range'] ?? [];

    return [
      'min' => $this->intOrNull($range['min'] ?? NULL),
      'max' => $this->intOrNull($range['max'] ?? NULL),
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function applyNumericBound(
    array $element,
    string $schemaType,
    string $key,
  ): array {
    ['min' => $min, 'max' => $max] = $this->range($schemaType, $key);
    if ($min === NULL && $max === NULL) {
      return $element;
    }

    if ($min !== NULL) {
      $element['#min'] = $min;
    }
    if ($max !== NULL) {
      $element['#max'] = $max;
    }

    // The clamp, for the same reason as applyStringBound().
    $default = $element['#default_value'] ?? NULL;
    if (is_int($default) || (is_string($default) && is_numeric($default))) {
      $value = (int) $default;
      if ($min !== NULL && $value < $min) {
        $value = $min;
      }
      if ($max !== NULL && $value > $max) {
        $value = $max;
      }
      $element['#default_value'] = $value;
    }

    return $element;
  }

  /**
   * Casts a declared bound, refusing anything that is not a whole number.
   *
   * @param mixed $value
   *   The declared bound.
   *
   * @return int|null
   *   The bound, or NULL when the schema declares none or declares nonsense
   *   (as in ::maxLength(), (int) 'abc' would be a silent 0 bound).
   */
  private function intOrNull(mixed $value): ?int {
    if (is_int($value)) {
      return $value;
    }

    return is_string($value) && ctype_digit(ltrim($value, '-'))
      ? (int) $value
      : NULL;
  }

}
