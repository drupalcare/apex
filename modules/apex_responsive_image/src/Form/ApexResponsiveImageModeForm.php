<?php

declare(strict_types=1);

namespace Drupal\apex_responsive_image\Form;

use Drupal\Core\Entity\EntityForm;
use Drupal\Core\Form\FormStateInterface;
use Drupal\apex_responsive_image\Entity\ApexResponsiveImageModeInterface;

/**
 * Form handler for APEX Responsive Image Mode add/edit.
 *
 * Provides a form to create or edit responsive image modes with
 * image style mappings and fallback configuration.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ApexResponsiveImageModeForm extends EntityForm {

  /**
   * {@inheritdoc}
   *
   * @param array<string, mixed> $form
   *   The form array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   *
   * @return array<string, mixed>
   *   The built form array.
   */
  public function form(array $form, FormStateInterface $form_state): array {
    $form = parent::form($form, $form_state);

    /** @var \Drupal\apex_responsive_image\Entity\ApexResponsiveImageModeInterface $mode */
    $mode = $this->entity;

    $form['label'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Label'),
      '#maxlength' => 255,
      '#default_value' => $mode->label(),
      '#required' => TRUE,
    ];

    $form['id'] = [
      '#type' => 'machine_name',
      '#default_value' => $mode->id(),
      '#machine_name' => [
        'exists' => '\Drupal\apex_responsive_image\Entity\ApexResponsiveImageMode::load',
      ],
      '#disabled' => !$mode->isNew(),
    ];

    // Get available image styles.
    $imageStyles = $this->getImageStyleOptions();

    // Build mappings table.
    // On Ajax rebuild, read user input; on initial load, read from entity.
    $mappings = $mode->getMappings();
    $mappingCount = $form_state->get('mapping_count');
    $userInput = $form_state->getUserInput();

    if ($mappingCount === NULL) {
      $mappingCount = max(1, count($mappings));
      $form_state->set('mapping_count', $mappingCount);
    }

    $form['mappings_wrapper'] = [
      '#type' => 'fieldset',
      '#title' => $this->t('Image style mappings'),
      '#description' => $this->t('Each image style becomes one srcset candidate. Its width is taken from the image style itself, so there is nothing to type and nothing that can disagree with it. The browser picks the smallest candidate at least as wide as the slot the image actually occupies, multiplied by the device pixel ratio — a 480px slot on a 2x display loads a source of at least 960px — so add a large style if you want to serve high-DPI screens. Order does not affect selection.'),
      '#prefix' => '<div id="mappings-wrapper">',
      '#suffix' => '</div>',
      '#tree' => TRUE,
    ];

    for ($i = 0; $i < $mappingCount; $i++) {
      // On Ajax rebuild, prefer user input over entity defaults.
      $inputStyle = $userInput['mappings_wrapper']['mappings'][$i]['image_style'] ?? NULL;

      $defaultStyle = $inputStyle ?? $mappings[$i]['image_style'] ?? '';

      $form['mappings_wrapper']['mappings'][$i] = [
        '#type' => 'container',
        '#attributes' => ['class' => ['container-inline']],
      ];

      $form['mappings_wrapper']['mappings'][$i]['image_style'] = [
        '#type' => 'select',
        '#title' => $this->t('Image style'),
        '#title_display' => $i === 0 ? 'before' : 'invisible',
        '#options' => $imageStyles,
        '#default_value' => $defaultStyle,
        '#required' => $i === 0,
      ];

      // The first mapping is required and not removable; a mode with no
      // image style at all produces no srcset and renders nothing.
      if ($i !== 0) {
        // Remove button for non-first mappings.
        $form['mappings_wrapper']['mappings'][$i]['remove'] = [
          '#type' => 'submit',
          '#value' => $this->t('Remove'),
          '#name' => 'remove_mapping_' . $i,
          '#submit' => ['::removeMappingCallback'],
          '#ajax' => [
            'callback' => '::ajaxMappingsCallback',
            'wrapper' => 'mappings-wrapper',
          ],
          '#limit_validation_errors' => [],
        ];
      }
    }

    if ($mappingCount < ApexResponsiveImageModeInterface::MAX_MAPPINGS) {
      $form['mappings_wrapper']['add_mapping'] = [
        '#type' => 'submit',
        '#value' => $this->t('Add another mapping'),
        '#submit' => ['::addMappingCallback'],
        '#ajax' => [
          'callback' => '::ajaxMappingsCallback',
          'wrapper' => 'mappings-wrapper',
        ],
        '#limit_validation_errors' => [],
      ];
    }

    $form['mappings_wrapper']['count_info'] = [
      '#markup' => '<p>' . $this->t('@count/@max mappings', [
        '@count' => $mappingCount,
        '@max' => ApexResponsiveImageModeInterface::MAX_MAPPINGS,
      ]) . '</p>',
    ];

    $form['fallback_image_style'] = [
      '#type' => 'select',
      '#title' => $this->t('Fallback image style'),
      '#description' => $this->t('Used as the src attribute for browsers that do not support srcset.'),
      '#options' => $imageStyles,
      '#default_value' => $mode->getFallbackImageStyle(),
      '#required' => TRUE,
    ];

    return $form;
  }

  /**
   * Ajax callback for the mappings wrapper.
   *
   * @param array<string, mixed> $form
   *   The form array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   *
   * @return array<string, mixed>
   *   The mappings wrapper element.
   */
  public function ajaxMappingsCallback(array &$form, FormStateInterface $form_state): array {
    return $form['mappings_wrapper'];
  }

  /**
   * Submit callback to add another mapping row.
   *
   * @param array<string, mixed> $form
   *   The form array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  public function addMappingCallback(array &$form, FormStateInterface $form_state): void {
    $count = $form_state->get('mapping_count') ?? 1;
    if ($count < ApexResponsiveImageModeInterface::MAX_MAPPINGS) {
      $form_state->set('mapping_count', $count + 1);
    }
    $form_state->setRebuild();
  }

  /**
   * Submit callback to remove a mapping row.
   *
   * @param array<string, mixed> $form
   *   The form array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  public function removeMappingCallback(array &$form, FormStateInterface $form_state): void {
    $trigger = $form_state->getTriggeringElement();
    $count = $form_state->get('mapping_count') ?? 1;

    // Extract the index from the button name: 'remove_mapping_N'.
    $name = $trigger['#name'] ?? '';
    $removeIndex = (int) str_replace('remove_mapping_', '', $name);

    // Rebuild user input without the removed row.
    $userInput = $form_state->getUserInput();
    $currentMappings = $userInput['mappings_wrapper']['mappings'] ?? [];

    // Remove the row and reindex.
    unset($currentMappings[$removeIndex]);
    $currentMappings = array_values($currentMappings);
    $userInput['mappings_wrapper']['mappings'] = $currentMappings;
    $form_state->setUserInput($userInput);

    // Also update the entity's mappings so defaults pick up the reindexed data.
    /** @var \Drupal\apex_responsive_image\Entity\ApexResponsiveImageModeInterface $mode */
    $mode = $this->entity;
    $entityMappings = $mode->getMappings();
    unset($entityMappings[$removeIndex]);
    $mode->setMappings(array_values($entityMappings));

    $form_state->set('mapping_count', max(1, $count - 1));
    $form_state->setRebuild();
  }

  /**
   * {@inheritdoc}
   *
   * @param array<string, mixed> $form
   *   The form array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   *
   * @param-out array<mixed> $form
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    parent::validateForm($form, $form_state);

    // Reject the same image style mapped twice: a duplicate srcset candidate
    // is resolved by taking the first, so the second row would be inert.
    $mappings = $form_state->getValue(['mappings_wrapper', 'mappings']) ?? [];
    $seen = [];

    foreach ($mappings as $i => $mapping) {
      if (empty($mapping['image_style'])) {
        continue;
      }

      $style = (string) $mapping['image_style'];
      if (in_array($style, $seen, TRUE)) {
        $form_state->setErrorByName(
          "mappings_wrapper][mappings][$i][image_style",
          $this->t('Each image style may only be mapped once.'),
        );
      }

      $seen[] = $style;
    }
  }

  /**
   * {@inheritdoc}
   *
   * @param array<string, mixed> $form
   *   The form array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   *
   * @return int
   *   The entity save status.
   */
  public function save(array $form, FormStateInterface $form_state): int {
    /** @var \Drupal\apex_responsive_image\Entity\ApexResponsiveImageModeInterface $mode */
    $mode = $this->entity;

    // Extract and clean mappings.
    $rawMappings = $form_state->getValue(['mappings_wrapper', 'mappings']) ?? [];
    $cleanMappings = [];

    foreach ($rawMappings as $mapping) {
      if (!empty($mapping['image_style'])) {
        $cleanMappings[] = ['image_style' => $mapping['image_style']];
      }
    }

    $mode->setMappings($cleanMappings);
    $mode->setFallbackImageStyle($form_state->getValue('fallback_image_style'));

    $status = $mode->save();

    $message = match ($status) {
      SAVED_NEW => $this->t('Created APEX responsive image mode %label.', [
        '%label' => $mode->label(),
      ]),
      default => $this->t('Saved APEX responsive image mode %label.', [
        '%label' => $mode->label(),
      ]),
    };

    $this->messenger()->addStatus($message);
    $form_state->setRedirectUrl($mode->toUrl('collection'));

    return $status;
  }

  /**
   * Gets available image styles as select options.
   *
   * @return array<string, string>
   *   Keyed by machine name, value is the label.
   */
  private function getImageStyleOptions(): array {
    $options = ['' => $this->t('- Select -')];

    /** @var \Drupal\image\ImageStyleInterface[] $styles */
    $styles = $this->entityTypeManager
      ->getStorage('image_style')
      ->loadMultiple();

    foreach ($styles as $style) {
      $options[$style->id()] = $style->label();
    }

    return $options;
  }

}
