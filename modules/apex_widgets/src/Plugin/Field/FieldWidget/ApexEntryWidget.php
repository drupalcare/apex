<?php

declare(strict_types=1);

namespace Drupal\apex_widgets\Plugin\Field\FieldWidget;

use Drupal\apex_widgets\ApexWidgetsDefaults;
use Drupal\Core\Entity\Element\EntityAutocomplete;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Field\Attribute\FieldWidget;
use Drupal\Core\Field\FieldDefinitionInterface;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Field\WidgetBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\Validator\ConstraintViolationInterface;

/**
 * Edits one wg_entry item: label, link, note and (optionally) tone.
 *
 * The link accepts a content title (autocomplete), a site path starting
 * with "/" or a full http(s) address; the stored value is validated by the
 * wg_entry_link constraint, not here. Completeness is the item's
 * validation, not `#required`, so an empty trailing row of an unlimited
 * field can be left blank.
 *
 * @package Drupal\apex_widgets\Plugin\Field\FieldWidget
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[FieldWidget(
  id: 'wg_entry_default',
  label: new TranslatableMarkup('Label, link, note and tone'),
  field_types: ['wg_entry'],
)]
final class ApexEntryWidget extends WidgetBase {

  /**
   * Loads the content item a stored "entity:node/N" link points at.
   *
   * Protected and writable: widgets are serialized with the form state
   * (DependencySerializationTrait), docs/requirements/php.md.
   */
  protected EntityTypeManagerInterface $entityTypeManager;

  /**
   * {@inheritdoc}
   *
   * @param \Symfony\Component\DependencyInjection\ContainerInterface $container
   *   The service container.
   * @param array<string, mixed> $configuration
   *   The plugin configuration.
   * @param string $plugin_id
   *   The plugin id.
   * @param mixed $plugin_definition
   *   The plugin definition.
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    $definition = $configuration['field_definition'];
    assert($definition instanceof FieldDefinitionInterface);
    $instance = new static(
      $plugin_id,
      $plugin_definition,
      $definition,
      (array) $configuration['settings'],
      (array) $configuration['third_party_settings'],
    );
    $instance->entityTypeManager = $container->get('entity_type.manager');
    return $instance;
  }

  /**
   * {@inheritdoc}
   *
   * @return array<string, mixed>
   *   The default settings.
   */
  public static function defaultSettings(): array {
    return ['show_tone' => TRUE] + parent::defaultSettings();
  }

  /**
   * {@inheritdoc}
   *
   * @param array<string, mixed> $form
   *   The form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   *
   * @return array<string, mixed>
   *   The settings form.
   */
  public function settingsForm(array $form, FormStateInterface $form_state): array {
    $element = parent::settingsForm($form, $form_state);
    $element['show_tone'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Show the tone choice'),
      '#default_value' => (bool) $this->getSetting('show_tone'),
    ];
    return $element;
  }

  /**
   * {@inheritdoc}
   *
   * @return list<\Drupal\Core\StringTranslation\TranslatableMarkup>
   *   The summary lines.
   */
  public function settingsSummary(): array {
    return [
      $this->getSetting('show_tone')
        ? $this->t('Tone choice: shown')
        : $this->t('Tone choice: hidden'),
    ];
  }

  /**
   * {@inheritdoc}
   *
   * @param \Drupal\Core\Field\FieldItemListInterface<\Drupal\apex_widgets\Plugin\Field\FieldType\ApexEntryItem> $items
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
    $element['label'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Label'),
      '#default_value' => $item?->get('label')->getValue(),
      '#maxlength' => ApexWidgetsDefaults::ENTRY_LABEL_MAX,
    ];
    $element['uri'] = [
      '#type' => 'entity_autocomplete',
      '#target_type' => 'node',
      '#title' => $this->t('Link'),
      '#description' => $this->t('Optional. Start typing a content title, or enter a path starting with / or a full web address.'),
      '#default_value' => $this->displayUri((string) ($item?->get('uri')->getValue() ?? '')),
      '#maxlength' => ApexWidgetsDefaults::SOURCE_URL_MAX,
      // The value is a title, a path or a URL, so the element must not
      // demand an existing entity; the item's constraint judges it.
      '#validate_reference' => FALSE,
      '#process_default_value' => FALSE,
      '#attributes' => ['data-autocomplete-first-character-denylist' => '/#?'],
    ];
    $element['note'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Note'),
      '#default_value' => $item?->get('note')->getValue(),
      '#rows' => 2,
    ];
    if ($this->getSetting('show_tone')) {
      $options = ['' => $this->t('None')];
      foreach (ApexWidgetsDefaults::ENTRY_TONES as $tone) {
        $options[$tone] = $this->t('Tone @number', ['@number' => $tone]);
      }
      $element['tone'] = [
        '#type' => 'select',
        '#title' => $this->t('Tone'),
        '#options' => $options,
        '#default_value' => (string) ($item?->get('tone')->getValue() ?? ''),
      ];
    }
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
   *   The values, trimmed, with a chosen content title turned into its
   *   "entity:node/N" reference.
   */
  public function massageFormValues(array $values, array $form, FormStateInterface $form_state): array {
    foreach ($values as &$value) {
      if (!is_array($value)) {
        continue;
      }
      $value['label'] = trim((string) ($value['label'] ?? ''));
      $value['note'] = trim((string) ($value['note'] ?? ''));
      $value['tone'] = trim((string) ($value['tone'] ?? ''));
      $uri = trim((string) ($value['uri'] ?? ''));
      $id = $uri === '' ? NULL : EntityAutocomplete::extractEntityIdFromAutocompleteInput($uri);
      $value['uri'] = $id !== NULL ? 'entity:node/' . $id : $uri;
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

  /**
   * A stored link as the editor sees it.
   *
   * @param string $uri
   *   The stored value.
   *
   * @return string
   *   "Title (N)" for a content reference that still loads, else the value.
   */
  private function displayUri(string $uri): string {
    if (preg_match('/^entity:node\/([1-9][0-9]*)$/', $uri, $match) === 1) {
      $node = $this->entityTypeManager->getStorage('node')->load($match[1]);
      if ($node !== NULL) {
        return EntityAutocomplete::getEntityLabels([$node]);
      }
    }
    return $uri;
  }

}
