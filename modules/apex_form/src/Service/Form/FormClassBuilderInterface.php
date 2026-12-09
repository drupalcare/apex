<?php

declare(strict_types=1);

namespace Drupal\apex_form\Service\Form;

/**
 * Interface for form class builder service.
 *
 * Builds CSS classes for form elements based on detected field types.
 *
 * @package Drupal\apex_form\Service\Form
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface FormClassBuilderInterface {

  /**
   * CSS class for date range containers.
   */
  public const CLASS_DATE_RANGE = 'apex-date-range';

  /**
   * CSS class for elements containing fieldsets.
   */
  public const CLASS_HAS_FIELDSET = 'apex-has-fieldset';

  /**
   * CSS class for single date containers.
   */
  public const CLASS_SINGLE_DATE = 'apex-single-date-container';

  /**
   * CSS class for inline forms.
   */
  public const CLASS_FORM_INLINE = 'form--inline';

  /**
   * Builds CSS classes for a form element based on detected field types.
   *
   * @param array<string, mixed> $element
   *   The form element to analyze.
   *
   * @return list<string>
   *   Array of CSS class names to apply.
   */
  public function buildClasses(array $element): array;

  /**
   * Applies CSS classes to a form element based on detected field types.
   *
   * Modifies the element's #attributes['class'] directly.
   *
   * @param array<string, mixed> $element
   *   The form element to modify (passed by reference).
   */
  public function applyClasses(array &$element): void;

  /**
   * Applies classes to all container/fieldset children of a form.
   *
   * Iterates through form children and applies appropriate classes
   * to fieldsets and containers based on their content.
   *
   * @param array<string, mixed> $form
   *   The form array to process (passed by reference).
   *
   * @param-out array<mixed> $form
   */
  public function applyClassesToContainers(array &$form): void;

}
