<?php

declare(strict_types=1);

namespace Drupal\apex_form\Service\Form;

use Drupal\Core\Render\Element;

/**
 * Provides form field detection service.
 *
 * Recursively analyzes form elements to detect field types for
 * automatic CSS class assignment.
 *
 * @package Drupal\apex_form\Service\Form
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class FormFieldDetector implements FormFieldDetectorInterface {

  /**
   * {@inheritdoc}
   */
  public function detectFieldTypes(array $element, int $maxDepth = self::MAX_DEPTH): array {
    $types = [];
    $this->analyzeElement($element, $types, 0, $maxDepth);
    return $types;
  }

  /**
   * {@inheritdoc}
   */
  public function hasDateRangeFields(array $element): bool {
    $types = $this->detectFieldTypes($element);
    return isset($types['date-range-field']);
  }

  /**
   * {@inheritdoc}
   */
  public function hasFieldsets(array $element): bool {
    $types = $this->detectFieldTypes($element);
    return isset($types['fieldset']);
  }

  /**
   * {@inheritdoc}
   */
  public function hasDateFields(array $element): bool {
    $types = $this->detectFieldTypes($element);
    return isset($types['date']) && !isset($types['date-range-field']);
  }

  /**
   * Recursively analyzes form elements to detect field types.
   *
   * @param array<string, mixed> $element
   *   The form element to analyze.
   * @param array<array-key, int> $types
   *   Array to store detected types and counts (passed by reference).
   * @param int $depth
   *   Current recursion depth.
   * @param int $maxDepth
   *   Maximum recursion depth.
   */
  private function analyzeElement(array $element, array &$types, int $depth, int $maxDepth): void {
    // Prevent infinite recursion on circular form references.
    if ($depth >= $maxDepth) {
      return;
    }

    foreach (Element::children($element) as $key) {
      // Skip if not an array.
      if (!isset($element[$key]) || !is_array($element[$key])) {
        continue;
      }

      $child = $element[$key];

      // Check direct field type.
      if (isset($child['#type'])) {
        $type = $child['#type'];
        $types[$type] = ($types[$type] ?? 0) + 1;
      }

      // Check for fieldsets and their content.
      if ($key === 'wrapper' || (isset($child['#type']) && $child['#type'] === 'fieldset')) {
        $types['fieldset'] = ($types['fieldset'] ?? 0) + 1;
      }

      // Check for min/max pattern (date range fields).
      if ($key === 'min' || $key === 'max') {
        $types['date-range-field'] = ($types['date-range-field'] ?? 0) + 1;
      }

      // Check if this element contains both min and max children.
      if (isset($child['min']) && isset($child['max'])) {
        $types['date-range-field'] = ($types['date-range-field'] ?? 0) + 1;
      }

      // Recurse into children with incremented depth.
      $this->analyzeElement($child, $types, $depth + 1, $maxDepth);
    }
  }

}
