<?php

declare(strict_types=1);

namespace Drupal\apex_form\Service\Form;

use Drupal\Core\Render\Element;

/**
 * Provides form class builder service.
 *
 * Analyzes form elements and applies appropriate CSS classes
 * for consistent styling across APEX theme forms.
 *
 * @package Drupal\apex_form\Service\Form
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class FormClassBuilder implements FormClassBuilderInterface {

  /**
   * Constructs a FormClassBuilder service.
   *
   * @param \Drupal\apex_form\Service\Form\FormFieldDetectorInterface $fieldDetector
   *   The form field detector service.
   */
  public function __construct(
    private readonly FormFieldDetectorInterface $fieldDetector,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function buildClasses(array $element): array {
    $classes = [];
    $types = $this->fieldDetector->detectFieldTypes($element);

    // Date range field class.
    if (isset($types['date-range-field'])) {
      $classes[] = self::CLASS_DATE_RANGE;
    }

    // Fieldset container class.
    if (isset($types['fieldset'])) {
      $classes[] = self::CLASS_HAS_FIELDSET;
    }

    // Single date field (not a range).
    if (!isset($types['date-range-field']) && isset($types['date'])) {
      $classes[] = self::CLASS_SINGLE_DATE;
    }

    return $classes;
  }

  /**
   * {@inheritdoc}
   */
  public function applyClasses(array &$element): void {
    $classes = $this->buildClasses($element);

    if (empty($classes)) {
      return;
    }

    // Ensure #attributes and class array exist.
    if (!isset($element['#attributes'])) {
      $element['#attributes'] = [];
    }
    if (!isset($element['#attributes']['class'])) {
      $element['#attributes']['class'] = [];
    }

    // Add classes.
    foreach ($classes as $class) {
      if (!in_array($class, $element['#attributes']['class'], TRUE)) {
        $element['#attributes']['class'][] = $class;
      }
    }
  }

  /**
   * {@inheritdoc}
   */
  public function applyClassesToContainers(array &$form): void {
    foreach (Element::children($form) as $key) {
      if (!isset($form[$key]) || !is_array($form[$key])) {
        continue;
      }

      $element = &$form[$key];

      // Only process fieldsets and containers.
      if (!isset($element['#type']) || !in_array($element['#type'], ['fieldset', 'container'], TRUE)) {
        continue;
      }

      // Apply classes to this element.
      $this->applyClasses($element);
    }
  }

}
