<?php

declare(strict_types=1);

namespace Drupal\apex\Service\Form\Dimension;

use Drupal\apex\Service\Security\CssDimensionSanitizerInterface;
use Drupal\Component\Render\MarkupInterface;
use Drupal\Component\Render\PlainTextOutput;
use Drupal\Core\Render\Element;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\StringTranslation\TranslationInterface;

/**
 * Default implementation of the shared px/rem dimension field builder.
 *
 * Emits the ".apex-admin-dim" container with the "data-apex-dim-*" range
 * attributes the shared admin JS reads. The server-side "#min"/"#max" match the
 * active unit (belt-and-braces validation); the JS updates them live on unit
 * change from the same data-* numbers, so client and server agree.
 *
 * "#step" is "any" on purpose: HTML's step attribute decides both the spinner
 * distance and which typed values are valid, and only the first is wanted (a
 * rem step of 0.0625 refuses an ordinary "1.2rem", and an invalid number
 * element blocks the whole form). The shared admin JS applies the declared
 * step to the arrow keys ("STEP CONTRACT"). A caller may pass its own "#step"
 * through $valueProperties.
 *
 * The emitted "#default_value" is clamped into the active unit's bounds: an
 * out-of-range number element is invalid to the browser, which blocks the
 * WHOLE theme-settings form and, behind "#states", cannot even focus the
 * field to say why. Stored config drifts out of range (tightened bounds,
 * import), and consumers' render paths already clamp through the same
 * sanitizer.
 *
 * @package Drupal\apex\Service\Form\Dimension
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class DimensionFieldBuilder implements DimensionFieldBuilderInterface {

  use StringTranslationTrait;

  /**
   * Constructs a DimensionFieldBuilder.
   *
   * @param \Drupal\Core\StringTranslation\TranslationInterface $stringTranslation
   *   The string translation service.
   * @param \Drupal\apex\Service\Security\CssDimensionSanitizerInterface $cssDimensionSanitizer
   *   The CSS dimension sanitizer, the suite's one clamp implementation.
   */
  public function __construct(
    TranslationInterface $stringTranslation,
    private readonly CssDimensionSanitizerInterface $cssDimensionSanitizer,
  ) {
    $this->stringTranslation = $stringTranslation;
  }

  /**
   * {@inheritdoc}
   */
  public function build(
    string $name,
    string|MarkupInterface $label,
    string|MarkupInterface $description,
    float|int $value,
    string $unit,
    DimensionFieldRange $range,
    array $valueProperties = [],
    array $wrapperAttributes = [],
  ): array {
    return $this->buildGroup(
      $label,
      $description,
      [
        $name . '_value' => [
          // The visible label is the group's; this names the input for
          // screen readers and in error messages. Callers may override.
          'label' => $label,
          'value' => $value,
          'properties' => $valueProperties + ['#title_display' => 'invisible'],
        ],
      ],
      $name . '_unit',
      $unit,
      $range,
      $wrapperAttributes,
    );
  }

  /**
   * {@inheritdoc}
   */
  public function buildGroup(
    string|MarkupInterface $label,
    string|MarkupInterface $description,
    array $values,
    string $unitName,
    string $unit,
    DimensionFieldRange $range,
    array $wrapperAttributes = [],
  ): array {
    $isRem = $unit === 'rem';
    $unitClass = $isRem
      ? 'apex-admin-dim--unit-rem'
      : 'apex-admin-dim--unit-px';

    // Per-unit range attributes for the shared JS; the numbers are
    // module-owned (DimensionFieldRange).
    $attributes = [
      'class' => ['apex-admin-dim', $unitClass],
      'data-apex-dim-min-px' => $range->minPx,
      'data-apex-dim-min-rem' => $range->minRem,
      'data-apex-dim-root' => $range->rootPx,
    ];
    // An unbounded max emits no attribute (the shared JS reads it as "no
    // ceiling") rather than a stand-in number.
    if ($range->maxPx !== NULL) {
      $attributes['data-apex-dim-max-px'] = $range->maxPx;
    }
    if ($range->maxRem !== NULL) {
      $attributes['data-apex-dim-max-rem'] = $range->maxRem;
    }
    if ($range->stepPx !== NULL) {
      $attributes['data-apex-dim-step-px'] = $range->stepPx;
    }
    if ($range->stepRem !== NULL) {
      $attributes['data-apex-dim-step-rem'] = $range->stepRem;
    }
    // The container contract wins; wrapper attributes only add module hooks.
    $attributes += $wrapperAttributes;
    // Several values carry their own short labels, so the group needs a name.
    if (count($values) > 1) {
      $attributes += [
        'role' => 'group',
        'aria-label' => PlainTextOutput::renderFromHtml($label),
      ];
    }

    $inputs = [
      '#type' => 'container',
      '#attributes' => ['class' => ['apex-admin-dim__inputs']],
    ];

    // Rendered bounds for the active unit: a browser constraint and a
    // starting point for the JS, not the server-side gate (see
    // DimensionValueValidator). Every value in a group shares the range.
    // These keep the declared types so the attribute reads "min=0" not
    // "min=0.0"; the clamp below takes resolved floats (unbounded max = INF).
    $min = $isRem ? $range->minRem : $range->minPx;
    $max = $isRem ? $range->maxRem : $range->maxPx;

    foreach ($values as $key => $spec) {
      $valueElement = [
        '#type' => 'number',
        '#title' => $spec['label'],
        // Clamped so the element is never born invalid (see the class
        // docblock); an unbounded max is INF, a no-op upwards.
        '#default_value' => $this->cssDimensionSanitizer->sanitizeNumber(
          $spec['value'],
          $range->minFor($unit),
          $range->maxFor($unit),
          $range->minFor($unit),
        ),
        '#min' => $min,
        '#step' => 'any',
        '#attributes' => ['class' => ['apex-admin-dim__value']],
        // The bounds travel with the field so a submit is measured against
        // the posted unit, not the build-time '#min'/'#max'. Inert until a
        // consumer wires DimensionValueValidator into '#element_validate'.
        DimensionValueValidator::RANGE_PROPERTY => $range,
        DimensionValueValidator::UNIT_KEY_PROPERTY => $unitName,
      ];
      // A NULL "#max" would render max="" and invalidate every value, so an
      // unbounded field omits the property.
      if ($max !== NULL) {
        $valueElement['#max'] = $max;
      }
      // Caller-supplied properties win (e.g. #element_validate, custom #step).
      $inputs[$key] = ($spec['properties'] ?? []) + $valueElement;
    }

    $inputs[$unitName] = [
      '#type' => 'select',
      '#title' => $this->t('@label: unit', ['@label' => $label]),
      '#title_display' => 'invisible',
      '#options' => [
        'px' => $this->t('px'),
        'rem' => $this->t('rem'),
      ],
      '#default_value' => $unit,
      '#attributes' => ['class' => ['apex-admin-dim__unit']],
    ];

    return [
      '#type' => 'container',
      '#attributes' => $attributes,
      '#after_build' => [[self::class, 'linkLabel']],
      'label' => [
        '#type' => 'label',
        '#title' => $label,
        '#attributes' => ['class' => ['apex-admin-dim__label']],
      ],
      'inputs' => $inputs,
      'description' => [
        '#type' => 'container',
        '#attributes' => ['class' => ['apex-admin-dim__description']],
        'text' => [
          '#markup' => '<small>' . $description . '</small>',
        ],
      ],
    ];
  }

  /**
   * After-build callback: points the visible label at the input it names.
   *
   * The input's id exists only once the form is built. A single value then
   * needs no second, hidden label; its title stays for error messages.
   *
   * @param array<array-key, mixed> $element
   *   The ".apex-admin-dim" container.
   *
   * @return array<array-key, mixed>
   *   The container.
   */
  public static function linkLabel(array $element): array {
    $controls = [];
    foreach (Element::children($element['inputs']) as $key) {
      if (!in_array('apex-admin-dim__unit', $element['inputs'][$key]['#attributes']['class'] ?? [], TRUE)) {
        $controls[] = $key;
      }
    }
    if (count($controls) === 1) {
      $control = &$element['inputs'][$controls[0]];
      $element['label']['#for'] = $control['#id'];
      if (($control['#title_display'] ?? '') === 'invisible') {
        $control['#title_display'] = 'none';
      }
    }
    else {
      // The values have labels of their own; this one names the group.
      $element['label']['#id'] = NULL;
    }
    return $element;
  }

}
