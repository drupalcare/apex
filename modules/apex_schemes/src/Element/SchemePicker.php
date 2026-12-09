<?php

declare(strict_types=1);

namespace Drupal\apex_schemes\Element;

use Drupal\Component\Utility\Html;
use Drupal\Core\Render\Attribute\FormElement;
use Drupal\Core\Render\Element\FormElementBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Template\Attribute;

/**
 * Provides the apex_scheme_picker custom Form API element.
 *
 * Renders a searchable, filterable scheme picker by composing the
 * apex_schemes:picker SDC as a render child. The element remains a real
 * Form API element (`#input => TRUE`, `#theme_wrappers => ['form_element']`,
 * `valueCallback` unchanged) so the radio `name="schemes__active"` inside
 * the SDC's Twig participates in normal form submission.
 *
 * The sibling `schemes__mode` control is registered separately by
 * ColorSchemeFormBuilder::buildColorSchemesSection(), not inside this
 * component: it is a plain `#type => select` (SchemeModeOptions.php:73)
 * passed in as one of this element's `#controls`. picker.js filters the
 * list and applies the kind gating described below.
 *
 * Kind gating: `#kind_gated_controls` names the `#controls` keys that do not
 * apply to some kinds of scheme, `#gated_kinds` lists those kinds (`custom`,
 * `signature`) and `#gated_effect` says what picker.js does to the controls
 * while such a scheme is chosen: `disable` (theme settings) or `hide` (the
 * rule form). They reach picker.js as data attributes on the picker root, so
 * one element serves both forms. A courtesy only: each form decides on the
 * server what it stores.
 *
 * `#allow_clear` (default TRUE) offers the "Clear Scheme selection" choice;
 * a form that requires a scheme turns it off.
 *
 * Registered via the `#[FormElement]` attribute; Drupal 11 removed
 * `hook_element_info()`, so without it the `#type` would silently render
 * nothing.
 *
 * @package Drupal\apex_schemes\Element
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[FormElement('apex_scheme_picker')]
final class SchemePicker extends FormElementBase {

  /**
   * {@inheritdoc}
   *
   * @return array<string, mixed>
   *   The element type defaults.
   */
  public function getInfo(): array {
    $class = static::class;
    return [
      '#input' => TRUE,
      '#default_value' => '',
      '#grouped_schemes' => [],
      '#controls' => [],
      '#kind_gated_controls' => [],
      '#gated_kinds' => [],
      '#gated_effect' => 'disable',
      // Offers "Clear Scheme selection", the way back to no scheme. A form
      // where a scheme is required (the rule form) turns it off.
      '#allow_clear' => TRUE,
      '#process' => [
        [$class, 'processElement'],
      ],
      '#theme_wrappers' => ['form_element'],
    ];
  }

  /**
   * {@inheritdoc}
   *
   * Parent signature in Drupal\Core\Render\Element\FormElementBase has
   * no type hints, so this override must also avoid them or PHP's LSP
   * check refuses to load the class.
   *
   * @param array<string, mixed> $element
   *   The form element.
   * @param mixed $input
   *   The incoming input to populate the form element, or FALSE.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  public static function valueCallback(&$element, $input, FormStateInterface $form_state) {
    if ($input !== FALSE && $input !== NULL && is_string($input)) {
      return $input;
    }
    $default = $element['#default_value'] ?? '';
    return is_string($default) ? $default : '';
  }

  /**
   * Process callback: compose apex_schemes:picker SDC as a render child.
   *
   * Generates the DOM IDs that picker.js + aria-controls depend on (via
   * HTML::getUniqueId — must run server-side, not in Twig), coerces
   * element values into the flat prop shape the SDC expects, and
   * attaches the SDC as a child render element. The parent element
   * keeps its Form API responsibilities (#input, form_element wrapper).
   *
   * @param array<string, mixed> $element
   *   The element.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   * @param array<string, mixed> $complete_form
   *   The complete form.
   *
   * @return array<string, mixed>
   *   The processed element.
   */
  public static function processElement(
    array &$element,
    FormStateInterface $form_state,
    array &$complete_form,
  ): array {
    $parents = $element['#parents'] ?? ['schemes__active'];
    $pickerName = $parents[0] ?? 'schemes__active';

    // The `?? ''` tail already collapses NULL, so only '' is reachable
    // here; a `=== NULL` arm could never be taken.
    $selected = $element['#value'] ?? $element['#default_value'] ?? '';
    if ($selected === '') {
      $selected = $element['#default_value'] ?? '';
    }
    if (!is_string($selected)) {
      $selected = '';
    }

    $element['picker'] = [
      '#type' => 'component',
      // A component is a form element to Form API (ElementInfoManager.php:122
      // gives it '#input'), so it would get a value of its own, always NULL:
      // theme settings stored it as a stray `picker: null` key, and a '#tree'
      // form (the rule form) failed to nest it inside this element's string
      // value. It renders markup and submits nothing; the radios inside it
      // submit through this element.
      '#input' => FALSE,
      '#component' => 'apex_schemes:picker',
      '#props' => [
        'grouped_schemes' => $element['#grouped_schemes'] ?? [],
        'selected' => $selected,
        'picker_name' => $pickerName,
        'picker_id' => Html::getUniqueId('apex-scheme-picker'),
        'list_id' => Html::getUniqueId('apex-scheme-picker-list'),
        'search_input_id' => Html::getUniqueId('apex-scheme-picker-search'),
        'allow_clear' => (bool) $element['#allow_clear'],
      ],
    ];

    $gating = self::gatingAttributes($element);
    if ($gating !== []) {
      $element['picker']['#props']['attributes'] = new Attribute($gating);
    }

    // `#controls` become form children of this element, weighted above the
    // component so they render at the top. They carry their own `#parents`,
    // so they still submit as top-level values. They must not be passed to
    // the component instead: ComponentElement turns children into slots, and
    // FormBuilder::doBuildForm() walks Element::children(), which skips
    // '#'-prefixed keys, so a control reached through #slots renders but
    // never gets a #name or value.
    $weight = -20;
    foreach ($element['#controls'] as $key => $control) {
      if (!is_string($key) || !is_array($control)) {
        continue;
      }
      $element[$key] = $control + ['#weight' => $weight++];
    }
    $element['picker']['#weight'] = 0;

    return $element;
  }

  /**
   * The data attributes that tell picker.js what to gate, and how.
   *
   * Each gated control is found by picker.js through its submitted name,
   * which follows the control's `#parents` (each form passes top-level ones);
   * without them a control would sit under this element's own parents.
   *
   * @param array<string, mixed> $element
   *   The element.
   *
   * @return array<string, string>
   *   Attribute name => value, or an empty array when nothing is gated.
   */
  private static function gatingAttributes(array $element): array {
    $kinds = array_values(array_filter(
      (array) $element['#gated_kinds'],
      'is_string',
    ));
    $ownParents = $element['#parents'] ?? [];

    $names = [];
    foreach ((array) $element['#kind_gated_controls'] as $key) {
      $control = is_string($key) ? ($element['#controls'][$key] ?? NULL) : NULL;
      if (!is_array($control)) {
        continue;
      }
      $parents = $control['#parents'] ?? [...$ownParents, $key];
      $first = array_shift($parents);
      $names[] = $first . ($parents === [] ? '' : '[' . implode('][', $parents) . ']');
    }

    if ($names === [] || $kinds === []) {
      return [];
    }

    return [
      'data-apex-gated-names' => implode(' ', $names),
      'data-apex-gated-kinds' => implode(' ', $kinds),
      'data-apex-gated-effect' => $element['#gated_effect'] === 'hide' ? 'hide' : 'disable',
    ];
  }

}
