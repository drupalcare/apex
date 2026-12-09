<?php

declare(strict_types=1);

namespace Drupal\apex_widgets\Plugin\Field\FieldWidget;

use Drupal\apex_widgets\ApexWidgetsDefaults;
use Drupal\Core\Field\Attribute\FieldWidget;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Field\WidgetBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Symfony\Component\Validator\ConstraintViolationInterface;

/**
 * Edits one wg_figure item.
 *
 * The sub-fields are not `#required`: an optional figure (the third value of
 * a comparison) must be leavable blank. Completeness is the item's
 * validation (ApexFigureItem::getConstraints()), which reports a missing
 * value or label on the right sub-field through errorElement().
 *
 * @package Drupal\apex_widgets\Plugin\Field\FieldWidget
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[FieldWidget(
  id: 'wg_figure_default',
  label: new TranslatableMarkup('Figure'),
  field_types: ['wg_figure'],
)]
final class ApexFigureWidget extends WidgetBase {

  /**
   * {@inheritdoc}
   *
   * @param \Drupal\Core\Field\FieldItemListInterface<\Drupal\apex_widgets\Plugin\Field\FieldType\ApexFigureItem> $items
   *   The field values.
   * @param int $delta
   *   The item delta.
   * @param array<string, mixed> $element
   *   The form element.
   * @param array<string, mixed> $form
   *   The form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   *
   * @return array<string, mixed>
   *   The widget element.
   */
  public function formElement(FieldItemListInterface $items, $delta, array $element, array &$form, FormStateInterface $form_state): array {
    $item = $items[$delta];
    $current = static fn (string $name): mixed => $item?->get($name)->getValue();

    $element += [
      '#type' => 'fieldset',
    ];
    $element['prefix'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Text before the value'),
      '#description' => $this->t('Optional, for example a currency sign.'),
      '#default_value' => $current('prefix'),
      '#maxlength' => ApexWidgetsDefaults::FIGURE_PREFIX_MAX,
      '#size' => ApexWidgetsDefaults::FIGURE_PREFIX_MAX,
    ];
    $element['value'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Value'),
      '#description' => $this->t('Shown exactly as typed, for example 21,400.'),
      '#default_value' => $current('value'),
      '#maxlength' => ApexWidgetsDefaults::FIGURE_VALUE_MAX,
    ];
    $element['unit'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Unit'),
      '#description' => $this->t('Optional, for example % or countries.'),
      '#default_value' => $current('unit'),
      '#maxlength' => ApexWidgetsDefaults::FIGURE_UNIT_MAX,
      '#size' => ApexWidgetsDefaults::FIGURE_UNIT_MAX,
    ];
    $element['unit_is_word'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Separate the unit from the value with a space'),
      '#default_value' => (bool) $current('unit_is_word'),
    ];
    $element['label'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Label'),
      '#description' => $this->t('What the number counts.'),
      '#default_value' => $current('label'),
      '#maxlength' => ApexWidgetsDefaults::FIGURE_LABEL_MAX,
    ];
    $element['source_url'] = [
      '#type' => 'url',
      '#title' => $this->t('Source URL'),
      '#description' => $this->t('Optional. A web address starting with http:// or https://.'),
      '#default_value' => $current('source_url'),
      '#maxlength' => ApexWidgetsDefaults::SOURCE_URL_MAX,
    ];
    $element['source_date'] = [
      '#type' => 'date',
      '#title' => $this->t('Source date'),
      '#default_value' => $current('source_date'),
    ];

    return $element;
  }

  /**
   * {@inheritdoc}
   *
   * @param array<int|string, mixed> $values
   *   The submitted values.
   * @param array<string, mixed> $form
   *   The form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   *
   * @return array<int|string, mixed>
   *   The values, trimmed, with an empty date stored as NULL.
   */
  public function massageFormValues(array $values, array $form, FormStateInterface $form_state): array {
    foreach ($values as &$value) {
      if (!is_array($value)) {
        continue;
      }
      foreach (['prefix', 'value', 'unit', 'label', 'source_url'] as $name) {
        $value[$name] = trim((string) ($value[$name] ?? ''));
      }
      $value['unit_is_word'] = !empty($value['unit_is_word']);
      $date = trim((string) ($value['source_date'] ?? ''));
      $value['source_date'] = $date === '' ? NULL : $date;
    }
    return $values;
  }

  /**
   * {@inheritdoc}
   *
   * @param array<string, mixed> $element
   *   The widget element.
   * @param \Symfony\Component\Validator\ConstraintViolationInterface $error
   *   The violation.
   * @param array<string, mixed> $form
   *   The form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   *
   * @return array<string, mixed>
   *   The sub-element the violation belongs to, or the whole element.
   */
  public function errorElement(array $element, ConstraintViolationInterface $error, array $form, FormStateInterface $form_state): array {
    $path = $error->getPropertyPath();
    $property = (string) substr((string) strrchr('.' . $path, '.'), 1);
    return isset($element[$property]) && is_array($element[$property])
      ? $element[$property]
      : $element;
  }

}
