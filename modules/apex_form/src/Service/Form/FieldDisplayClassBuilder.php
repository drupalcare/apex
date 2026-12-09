<?php

declare(strict_types=1);

namespace Drupal\apex_form\Service\Form;

/**
 * Provides field display class builder service.
 *
 * Generates CSS classes for field output to control all 8 combinations
 * of label positioning × items direction, plus separator styles.
 *
 * Layout Matrix:
 * ┌────────────────────┬──────────────┬──────────────┐
 * │ Label Position     │ Items Stack  │ Items Inline │
 * ├────────────────────┼──────────────┼──────────────┤
 * │ Above              │ Default      │ Combo class  │
 * │ Inline             │ Combo class  │ Combo class  │
 * │ Hidden             │ Default      │ Items class  │
 * │ Visually Hidden    │ Default      │ Items class  │
 * └────────────────────┴──────────────┴──────────────┘
 *
 * @package Drupal\apex_form\Service\Form
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class FieldDisplayClassBuilder implements FieldDisplayClassBuilderInterface {

  /**
   * Field type to CSS class map for type classification.
   *
   * Maps Drupal field type machine names to arrays of CSS classes.
   * Some types return multiple classes (e.g., daterange gets both
   * the general datetime class and the specific date-range class).
   *
   * @var array<string, array<string>>
   */
  private const FIELD_TYPE_CLASS_MAP = [
    // Formatted text fields.
    'text_long' => [self::CLASS_TEXT_FORMATTED],
    'text_with_summary' => [self::CLASS_TEXT_FORMATTED],
    // Plain text fields.
    'string' => [self::CLASS_TEXT_PLAIN],
    'string_long' => [self::CLASS_TEXT_PLAIN],
    // Numeric fields.
    'integer' => [self::CLASS_NUMERIC],
    'decimal' => [self::CLASS_NUMERIC],
    'float' => [self::CLASS_NUMERIC],
    // Date/time fields.
    'datetime' => [self::CLASS_DATETIME],
    'daterange' => [self::CLASS_DATETIME, self::CLASS_DATE_RANGE],
    'timestamp' => [self::CLASS_DATETIME],
    // Media fields.
    'image' => [self::CLASS_MEDIA],
    'file' => [self::CLASS_MEDIA],
  ];

  /**
   * Separator class map.
   *
   * @var array<string, string>
   */
  private const SEPARATOR_MAP = [
    'comma' => self::CLASS_SEPARATOR_COMMA,
    'pipe' => self::CLASS_SEPARATOR_PIPE,
    'bullet' => self::CLASS_SEPARATOR_BULLET,
    'slash' => self::CLASS_SEPARATOR_SLASH,
  ];

  /**
   * Label position to CSS class map.
   *
   * @var array<string, string>
   */
  private const LABEL_CLASS_MAP = [
    self::LABEL_ABOVE => self::CLASS_LABEL_ABOVE,
    self::LABEL_INLINE => self::CLASS_LABEL_INLINE,
    self::LABEL_HIDDEN => self::CLASS_LABEL_HIDDEN,
    self::LABEL_VISUALLY_HIDDEN => self::CLASS_LABEL_VHIDDEN,
  ];

  /**
   * Combination class map keyed by "label_position:items_direction".
   *
   * @var array<string, string>
   */
  private const COMBO_MAP = [
    'above:inline' => self::CLASS_LABEL_ABOVE_ITEMS_INLINE,
    'inline:stacked' => self::CLASS_LABEL_INLINE_ITEMS_STACKED,
    'inline:inline' => self::CLASS_LABEL_INLINE_ITEMS_INLINE,
    'hidden:inline' => self::CLASS_LABEL_HIDDEN_ITEMS_INLINE,
    'visually_hidden:inline' => self::CLASS_LABEL_VHIDDEN_ITEMS_INLINE,
  ];

  /**
   * {@inheritdoc}
   */
  public function buildClasses(
    string $labelPosition = self::LABEL_ABOVE,
    string $itemsDirection = self::ITEMS_STACKED,
    string $separator = 'none',
  ): array {
    $classes = [];

    // Add label position class (always present).
    if (isset(self::LABEL_CLASS_MAP[$labelPosition])) {
      $classes[] = self::LABEL_CLASS_MAP[$labelPosition];
    }

    // Add items direction class.
    $classes[] = $itemsDirection === self::ITEMS_INLINE
      ? self::CLASS_ITEMS_INLINE
      : self::CLASS_ITEMS_STACKED;

    // Add combination class if one exists for this pair.
    $comboKey = $labelPosition . ':' . $itemsDirection;
    if (isset(self::COMBO_MAP[$comboKey])) {
      $classes[] = self::COMBO_MAP[$comboKey];
    }

    // Add separator class if applicable (only meaningful for inline items).
    if ($itemsDirection === self::ITEMS_INLINE && isset(self::SEPARATOR_MAP[$separator])) {
      $classes[] = self::SEPARATOR_MAP[$separator];
    }

    return $classes;
  }

  /**
   * {@inheritdoc}
   */
  public function applyToField(
    array &$element,
    string $itemsDirection = self::ITEMS_STACKED,
    string $separator = 'none',
  ): void {
    $labelPosition = $this->detectLabelPosition($element);
    $classes = $this->buildClasses($labelPosition, $itemsDirection, $separator);

    // Ensure #attributes and class array exist.
    if (!isset($element['#attributes'])) {
      $element['#attributes'] = [];
    }
    if (!isset($element['#attributes']['class'])) {
      $element['#attributes']['class'] = [];
    }

    // Add base class when used as standalone entry point.
    if (!in_array(self::CLASS_PREFIX, $element['#attributes']['class'], TRUE)) {
      $element['#attributes']['class'][] = self::CLASS_PREFIX;
    }

    foreach ($classes as $class) {
      if (!in_array($class, $element['#attributes']['class'], TRUE)) {
        $element['#attributes']['class'][] = $class;
      }
    }
  }

  /**
   * {@inheritdoc}
   */
  public function detectLabelPosition(array $element): string {
    // Drupal stores label display in #label_display on field render arrays.
    if (isset($element['#label_display'])) {
      $position = (string) $element['#label_display'];
      if (in_array($position, $this->getValidLabelPositions(), TRUE)) {
        return $position;
      }
    }

    // Fallback: check for the Drupal-generated CSS class on the element.
    $drupalClassMap = [
      'field--label-above' => self::LABEL_ABOVE,
      'field--label-inline' => self::LABEL_INLINE,
      'field--label-hidden' => self::LABEL_HIDDEN,
      'field--label-visually_hidden' => self::LABEL_VISUALLY_HIDDEN,
    ];

    if (isset($element['#attributes']['class'])) {
      foreach ($element['#attributes']['class'] as $class) {
        if (isset($drupalClassMap[$class])) {
          return $drupalClassMap[$class];
        }
      }
    }

    return self::LABEL_ABOVE;
  }

  /**
   * {@inheritdoc}
   */
  public function getValidLabelPositions(): array {
    return [
      self::LABEL_ABOVE,
      self::LABEL_INLINE,
      self::LABEL_HIDDEN,
      self::LABEL_VISUALLY_HIDDEN,
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function getValidItemsDirections(): array {
    return [
      self::ITEMS_STACKED,
      self::ITEMS_INLINE,
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function getValidSeparators(): array {
    return [
      'none',
      'comma',
      'pipe',
      'bullet',
      'slash',
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function isTextFormattedField(string $fieldType): bool {
    return in_array(self::CLASS_TEXT_FORMATTED, self::FIELD_TYPE_CLASS_MAP[$fieldType] ?? [], TRUE);
  }

  /**
   * {@inheritdoc}
   */
  public function getFieldTypeClasses(string $fieldType): array {
    return self::FIELD_TYPE_CLASS_MAP[$fieldType] ?? [];
  }

}
