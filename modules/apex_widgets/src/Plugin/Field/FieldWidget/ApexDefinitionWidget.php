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
 * Edits one wg_definition item: a term and its description.
 *
 * Completeness is the item's validation, not `#required`, so an empty
 * trailing row of an unlimited field can be left blank.
 *
 * @package Drupal\apex_widgets\Plugin\Field\FieldWidget
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[FieldWidget(
  id: 'wg_definition_default',
  label: new TranslatableMarkup('Term and description'),
  field_types: ['wg_definition'],
)]
final class ApexDefinitionWidget extends WidgetBase {

  /**
   * {@inheritdoc}
   *
   * @param \Drupal\Core\Field\FieldItemListInterface<\Drupal\apex_widgets\Plugin\Field\FieldType\ApexDefinitionItem> $items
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
    $element += ['#type' => 'fieldset'];
    $element['term'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Term'),
      '#default_value' => $item?->get('term')->getValue(),
      '#maxlength' => ApexWidgetsDefaults::DEFINITION_TERM_MAX,
    ];
    $element['description'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Description'),
      '#default_value' => $item?->get('description')->getValue(),
      '#rows' => 2,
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
   *   The values, trimmed.
   */
  public function massageFormValues(array $values, array $form, FormStateInterface $form_state): array {
    foreach ($values as &$value) {
      if (is_array($value)) {
        $value['term'] = trim((string) ($value['term'] ?? ''));
        $value['description'] = trim((string) ($value['description'] ?? ''));
      }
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
    $property = (string) substr((string) strrchr('.' . $error->getPropertyPath(), '.'), 1);
    return isset($element[$property]) && is_array($element[$property])
      ? $element[$property]
      : $element;
  }

}
