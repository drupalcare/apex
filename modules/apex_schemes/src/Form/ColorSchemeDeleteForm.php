<?php

declare(strict_types=1);

namespace Drupal\apex_schemes\Form;

use Drupal\Core\Entity\EntityDeleteForm;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;

/**
 * Form controller for deleting a color scheme.
 *
 * Extends core's EntityDeleteForm so the confirm page lists the color scheme
 * rules that depend on the scheme and are deleted with it. CSS file deletion
 * is handled by hook_ENTITY_TYPE_delete() in apex_ai_gateway.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ColorSchemeDeleteForm extends EntityDeleteForm {

  /**
   * {@inheritdoc}
   */
  public function getQuestion(): TranslatableMarkup {
    return $this->t(
      'Are you sure you want to delete the color scheme %label?',
      ['%label' => $this->entity->label() ?? ''],
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getDescription(): TranslatableMarkup {
    return $this->t(
      'This action cannot be undone. The generated CSS file will also be deleted. If this scheme is currently active, the site will fall back to the predefined color scheme.',
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getCancelUrl(): Url {
    return new Url('entity.color_scheme.collection');
  }

  /**
   * {@inheritdoc}
   */
  public function getConfirmText(): TranslatableMarkup {
    return $this->t('Delete');
  }

  /**
   * {@inheritdoc}
   *
   * @param array<string, mixed> $form
   *   The form array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  public function submitForm(
    array &$form,
    FormStateInterface $form_state,
  ): void {
    /** @var \Drupal\apex_schemes\ColorSchemeInterface $entity */
    $entity = $this->entity;
    $label = $entity->label();

    $entity->delete();

    $this->messenger()->addStatus($this->t(
      'Deleted the color scheme %label.',
      ['%label' => $label],
    ));

    $form_state->setRedirectUrl($this->getCancelUrl());
  }

}
