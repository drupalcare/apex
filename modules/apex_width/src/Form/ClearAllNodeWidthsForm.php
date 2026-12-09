<?php

declare(strict_types=1);

namespace Drupal\apex_width\Form;

use Drupal\apex_width\Service\Width\WidthCalculatorInterface;
use Drupal\Core\Form\ConfirmFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Confirms clearing every per-node width override.
 *
 * The per-node theme-settings toggle locks while any node carries a width;
 * this is the explicit, irreversible way out. The rows are content, not
 * config, so they cannot be restored from an export.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ClearAllNodeWidthsForm extends ConfirmFormBase {

  /**
   * Constructs a ClearAllNodeWidthsForm.
   *
   * @param \Drupal\apex_width\Service\Width\WidthCalculatorInterface $widthCalculator
   *   The width calculator, sole owner of the per-node width store.
   */
  public function __construct(
    protected WidthCalculatorInterface $widthCalculator,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    /** @var \Drupal\apex_width\Service\Width\WidthCalculatorInterface $calculator */
    $calculator = $container->get('apex_width.calculator');

    return new static($calculator);
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'apex_width_clear_all_node_widths';
  }

  /**
   * {@inheritdoc}
   */
  public function getQuestion(): TranslatableMarkup {
    return $this->formatPlural(
      $this->widthCalculator->countNodeWidths(),
      'Clear the custom width on 1 node?',
      'Clear the custom widths on @count nodes?'
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getDescription(): TranslatableMarkup {
    return $this->t('Every content item goes back to inheriting its content type or the site width. The content itself is not changed. This cannot be undone.');
  }

  /**
   * {@inheritdoc}
   */
  public function getConfirmText(): TranslatableMarkup {
    return $this->t('Clear all content widths');
  }

  /**
   * {@inheritdoc}
   */
  public function getCancelUrl(): Url {
    return Url::fromRoute('entity.apex_node_width.collection');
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
    $cleared = $this->widthCalculator->deleteAllNodeWidths();

    $this->messenger()->addStatus($this->formatPlural(
      $cleared,
      'Cleared the custom width on 1 node.',
      'Cleared the custom widths on @count nodes.'
    ));

    $form_state->setRedirectUrl($this->getCancelUrl());
  }

}
