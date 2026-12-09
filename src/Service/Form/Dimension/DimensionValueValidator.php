<?php

declare(strict_types=1);

namespace Drupal\apex\Service\Form\Dimension;

use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Server-side bounds for a px/rem dimension field, in the SUBMITTED unit.
 *
 * The validation half of what DimensionFieldBuilder renders; core's number
 * validation cannot do the job:
 *
 * - FormBuilder::doBuildForm() merges defaults with "$element += $info"
 *   (FormBuilder.php:974), so a field declaring '#element_validate' never
 *   receives Number::getInfo()'s validateNumber, the only server-side
 *   '#min'/'#max' check. Every APEX dimension field declares one (to preserve
 *   decimals).
 * - Restoring it would not help: Number::validateNumber() (Number.php:76-89)
 *   compares against bounds built from the STORED unit, while the shared
 *   admin JS converts 1100px to 68.75rem on a unit flip, which core would
 *   measure against the px minimum and reject.
 *
 * So the bound is resolved from the submitted unit: read the sibling unit
 * select and ask the field's DimensionFieldRange. The numbers stay
 * module-owned; only the mechanism lives here.
 *
 * Both methods are static because Form API stores '#element_validate' as a
 * callable in the form array, which is cached.
 *
 * @package Drupal\apex\Service\Form\Dimension
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class DimensionValueValidator {

  /**
   * Element property carrying the field's DimensionFieldRange.
   */
  public const RANGE_PROPERTY = '#apex_dimension_range';

  /**
   * Element property naming the sibling unit select's array key.
   */
  public const UNIT_KEY_PROPERTY = '#apex_dimension_unit_key';

  /**
   * Element property exempting zero from the range check.
   *
   * Only for fields where zero has its own meaning (apex_width reads 0 as
   * "disable / inherit / no override"). Other fields must not set this: an
   * overlay panel 0px wide is out of range.
   */
  public const ALLOW_ZERO_PROPERTY = '#apex_dimension_allow_zero';

  /**
   * Element validation: a number, inside the submitted unit's range.
   *
   * Silently does nothing when the field carries no range or no unit key, so an
   * element built by hand rather than through DimensionFieldBuilder is left
   * alone rather than validated against bounds it never advertised.
   *
   * @param array<string, mixed> $element
   *   The number form element.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  public static function validateDimensionValue(array &$element, FormStateInterface $form_state): void {
    $range = $element[self::RANGE_PROPERTY] ?? NULL;
    $unitKey = $element[self::UNIT_KEY_PROPERTY] ?? NULL;
    if (!$range instanceof DimensionFieldRange || !is_string($unitKey) || $unitKey === '') {
      return;
    }

    $parents = $element['#parents'] ?? [];
    if (!is_array($parents) || $parents === []) {
      return;
    }

    $raw = $form_state->getValue($parents);
    if ($raw === '' || $raw === NULL) {
      return;
    }

    // setError() takes the element by reference but only reads '#parents',
    // so pass a copy (a by-ref bind would erase the declared array shape).
    $errorElement = $element;

    // Core's is_numeric check went with validateNumber; without it
    // "(float) 'abc'" is 0.0 and would be stored.
    if (!is_numeric($raw)) {
      $form_state->setError(
        $errorElement,
        new TranslatableMarkup('Enter a number.')
      );

      return;
    }

    $value = (float) $raw;
    if (($element[self::ALLOW_ZERO_PROPERTY] ?? FALSE) === TRUE && abs($value) < 1.0E-9) {
      return;
    }

    // The unit select is a sibling sharing every parent but the last. Any
    // unit other than px/rem means the field was not built by
    // DimensionFieldBuilder, so there is no bound to measure against.
    $unitParents = $parents;
    $unitParents[(int) array_key_last($unitParents)] = $unitKey;
    $unit = $form_state->getValue($unitParents);
    if ($unit !== 'px' && $unit !== 'rem') {
      return;
    }

    // Measure against the bounds for the unit the value was entered in.
    $min = $range->minFor($unit);
    $max = $range->maxFor($unit);

    if ($value < $min) {
      $form_state->setError(
        $errorElement,
        new TranslatableMarkup('Enter @min or more when using @unit.', [
          '@min' => $min,
          '@unit' => $unit,
        ])
      );

      return;
    }

    // An unbounded field answers INF here, so this never fires — the site
    // builder decides, and magnitude is not a safety property.
    if ($value > $max) {
      $form_state->setError(
        $errorElement,
        new TranslatableMarkup('Enter @max or less when using @unit.', [
          '@max' => $max,
          '@unit' => $unit,
        ])
      );
    }
  }

  /**
   * Element validation: keeps a decimal value decimal.
   *
   * Form processing can hand back a number element's value as a string, and a
   * consumer reading it as an int would truncate 68.75rem to 68. Casting here
   * means every dimension field stores the same type whatever was typed.
   *
   * @param array<string, mixed> $element
   *   The number form element.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  public static function preserveFloatValue(array &$element, FormStateInterface $form_state): void {
    $value = $element['#value'] ?? NULL;
    if ($value === '' || $value === NULL || !is_numeric($value)) {
      return;
    }

    $form_state->setValueForElement($element, (float) $value);
  }

}
