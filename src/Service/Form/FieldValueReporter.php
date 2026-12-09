<?php

declare(strict_types=1);

namespace Drupal\apex\Service\Form;

use Drupal\apex\Service\Security\CssClassValidatorInterface;
use Drupal\Component\Utility\Color;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Form validators for values APEX would otherwise discard in silence.
 *
 * The render path already sanitizes what it reads, so a bad value cannot
 * reach a style sheet; these validators add the other half: telling the
 * builder at save time instead of storing the value and silently dropping it
 * at render time. A control a person can set must do what it says, or say why
 * it did not.
 *
 * They live in the parent because several modules render the same fields
 * (the border fieldset, every CSS-class field); one owner, one message.
 *
 * Both methods are static because Form API stores `#element_validate` as a
 * callable in the cached form array.
 *
 * @package Drupal\apex\Service\Form
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class FieldValueReporter {

  /**
   * Rejects a color the render path would drop, and normalizes the rest.
   *
   * The shorthand forms core accepts become the one form every APEX color
   * schema stores (`/^#[0-9a-fA-F]{6}$/`). An empty value is valid and means
   * "inherit the region color".
   *
   * `Color::validateHex()` accepts four shapes (`#aabbcc`, `#abc`, `abc`,
   * `aabbcc`), so validating alone let three pass here and fail the schema.
   * `Color::normalizeHexLength()` expands them losslessly. Strict at the
   * stored end, permissive at the typed end (pinned for apex_back_to_top by
   * `BackToTopSettingsFormTest`).
   *
   * Case is preserved: `#ABC` stores as `#AABBCC`, and every schema pattern
   * is `[0-9a-fA-F]`.
   *
   * @param array<string, mixed> $element
   *   The form element being validated.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  public static function validateHexColor(array &$element, FormStateInterface $form_state): void {
    $value = $element['#value'] ?? '';

    if (!is_string($value) || trim($value) === '') {
      return;
    }

    $value = trim($value);

    // Core owns hex validation; normalizing makes the stored form reachable
    // from all four shapes.
    if (Color::validateHex($value)) {
      $form_state->setValueForElement(
        $element,
        Color::normalizeHexLength($value),
      );
      return;
    }

    // setError() takes the element by reference but only reads '#parents',
    // so pass a copy: binding $element to an untyped by-ref parameter would
    // erase its declared array shape (as in DimensionValueValidator).
    $errorElement = $element;
    $arguments = [
      '%name' => $element['#title'] ?? '',
      '%value' => $value,
    ];
    // A '#required' field has no empty option, so its message must not offer
    // one. Two whole literals so each is one translatable sentence.
    $message = empty($element['#required'])
      ? new TranslatableMarkup(
        '%name must be a six-digit hex color such as #1a2b3c, or left empty to use the region color. %value was not saved.',
        $arguments,
      )
      : new TranslatableMarkup(
        '%name must be a six-digit hex color such as #1a2b3c. %value was not saved.',
        $arguments,
      );
    $form_state->setError($errorElement, $message);
  }

  /**
   * Reports the CSS classes the render path would drop.
   *
   * Names every rejected token rather than saying the field is invalid,
   * because usually only one of several is wrong.
   *
   * @param array<string, mixed> $element
   *   The form element being validated.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  public static function validateCssClasses(array &$element, FormStateInterface $form_state): void {
    $value = $element['#value'] ?? '';

    if (!is_string($value) || trim($value) === '') {
      return;
    }

    // A static Form API callback cannot be injected into, so the service
    // locator is correct here (as in core's own '#element_validate'
    // callbacks). No instanceof guard: PHPStan reports it always-true.
    // phpcs:ignore Apex.Objects.NoStaticServiceCall.StaticServiceCall
    $validator = \Drupal::service(CssClassValidatorInterface::class);

    $rejected = $validator->getRejectedClasses($value);
    if ($rejected === []) {
      return;
    }

    $errorElement = $element;
    $form_state->setError(
      $errorElement,
      new TranslatableMarkup(
        '%name accepts CSS class names only -- letters, digits, hyphens and underscores, not starting with a digit, two hyphens, or a hyphen and a digit; at most 50 names of 128 characters. These were not saved: %rejected',
        [
          '%name' => $element['#title'] ?? '',
          '%rejected' => implode(', ', $rejected),
        ],
      ),
    );
  }

}
