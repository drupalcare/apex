<?php

declare(strict_types=1);

namespace Drupal\apex_widgets\Plugin\Field\FieldWidget;

use Drupal\apex_widgets\ApexWidgetsDefaults;
use Drupal\apex_widgets\MilestoneStates;
use Drupal\Core\Field\Attribute\FieldWidget;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Field\WidgetBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Symfony\Component\Validator\ConstraintViolationInterface;

/**
 * Edits one wg_milestone item: date, text and optional state.
 *
 * Completeness is the item's validation, not `#required`, so a trailing
 * empty row of an unlimited field can be left blank.
 *
 * @package Drupal\apex_widgets\Plugin\Field\FieldWidget
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[FieldWidget(
  id: 'wg_milestone_default',
  label: new TranslatableMarkup('Milestone'),
  field_types: ['wg_milestone'],
)]
final class ApexMilestoneWidget extends WidgetBase {

  /**
   * {@inheritdoc}
   *
   * @param \Drupal\Core\Field\FieldItemListInterface<\Drupal\apex_widgets\Plugin\Field\FieldType\ApexMilestoneItem> $items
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
    $element['date'] = [
      '#type' => 'date',
      '#title' => $this->t('Date'),
      '#default_value' => $item?->get('date')->getValue(),
    ];
    $element['text'] = [
      '#type' => 'textfield',
      '#title' => $this->t('What happens'),
      '#default_value' => $item?->get('text')->getValue(),
      '#maxlength' => ApexWidgetsDefaults::MILESTONE_TEXT_MAX,
    ];
    $element['state'] = [
      '#type' => 'select',
      '#title' => $this->t('State'),
      '#options' => MilestoneStates::options(),
      '#empty_option' => $this->t('- None -'),
      '#default_value' => $item?->get('state')->getValue(),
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
   *   The values, trimmed; an empty date or state is stored as NULL.
   */
  public function massageFormValues(array $values, array $form, FormStateInterface $form_state): array {
    foreach ($values as &$value) {
      if (!is_array($value)) {
        continue;
      }
      $value['text'] = trim((string) ($value['text'] ?? ''));
      foreach (['date', 'state'] as $name) {
        $trimmed = trim((string) ($value[$name] ?? ''));
        $value[$name] = $trimmed === '' ? NULL : $trimmed;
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
