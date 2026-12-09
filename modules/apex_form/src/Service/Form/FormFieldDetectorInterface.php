<?php

declare(strict_types=1);

namespace Drupal\apex_form\Service\Form;

/**
 * Interface for form field detection service.
 *
 * Analyzes form elements to detect field types, supporting auto-detection
 * of date ranges, fieldsets, and other form components.
 *
 * @package Drupal\apex_form\Service\Form
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface FormFieldDetectorInterface {

  /**
   * Maximum recursion depth for nested form elements.
   */
  public const MAX_DEPTH = 20;

  /**
   * Detects field types within a form element recursively.
   *
   * Analyzes form elements to identify types like date, date-range-field,
   * fieldset, select, textfield, etc.
   *
   * @param array<string, mixed> $element
   *   The form element to analyze.
   * @param int $maxDepth
   *   Maximum recursion depth to prevent infinite loops.
   *
   * @return array<array-key, int>
   *   Array with field type names as keys and counts as values.
   *   Example: ['date' => 2, 'date-range-field' => 1, 'fieldset' => 1]
   */
  public function detectFieldTypes(array $element, int $maxDepth = self::MAX_DEPTH): array;

  /**
   * Checks if an element contains date range fields.
   *
   * @param array<string, mixed> $element
   *   The form element to check.
   *
   * @return bool
   *   TRUE if the element contains date range fields.
   */
  public function hasDateRangeFields(array $element): bool;

  /**
   * Checks if an element contains fieldsets.
   *
   * @param array<string, mixed> $element
   *   The form element to check.
   *
   * @return bool
   *   TRUE if the element contains fieldsets.
   */
  public function hasFieldsets(array $element): bool;

  /**
   * Checks if an element contains date fields (not ranges).
   *
   * @param array<string, mixed> $element
   *   The form element to check.
   *
   * @return bool
   *   TRUE if the element contains single date fields.
   */
  public function hasDateFields(array $element): bool;

}
