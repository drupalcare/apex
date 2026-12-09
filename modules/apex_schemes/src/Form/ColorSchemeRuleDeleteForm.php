<?php

declare(strict_types=1);

namespace Drupal\apex_schemes\Form;

use Drupal\Core\Entity\EntityConfirmFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;

/**
 * Provides a form for deleting a Color Scheme Rule entity.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class ColorSchemeRuleDeleteForm extends EntityConfirmFormBase {

  /**
   * {@inheritdoc}
   */
  public function getQuestion(): TranslatableMarkup {
    return $this->t('Are you sure you want to delete the color scheme rule %label?', [
      '%label' => $this->entity->label() ?? '',
    ]);
  }

  /**
   * {@inheritdoc}
   */
  public function getCancelUrl(): Url {
    return new Url('entity.color_scheme_rule.collection');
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
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    // @phpstan-ignore booleanNot.alwaysFalse
    if (!$this->entity) {
      $this->messenger()->addError($this->t('Unable to delete the color scheme rule.'));
      $form_state->setRedirectUrl($this->getCancelUrl());
      return;
    }

    $label = $this->entity->label() ?? 'Unknown';
    $this->entity->delete();

    $this->messenger()->addStatus(
      $this->t('Deleted the color scheme rule %label.', ['%label' => $label])
    );

    $form_state->setRedirectUrl($this->getCancelUrl());
  }

}
