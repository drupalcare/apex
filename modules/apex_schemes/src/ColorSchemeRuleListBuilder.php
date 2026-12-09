<?php

declare(strict_types=1);

namespace Drupal\apex_schemes;

use Drupal\Core\Config\Entity\DraggableListBuilder;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Form\FormStateInterface;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Provides a listing of color scheme rules, draggable for those who may write.
 *
 * Extends core's DraggableListBuilder for drag-to-reorder weights, like the
 * block and menu link list builders.
 *
 * It renders two different things because a DraggableListBuilder is a form
 * whose Save writes every rule's weight, the first-match order
 * ColorSchemeNegotiator resolves, which decides the scheme the whole site
 * serves. The collection route only requires ColorSchemeRuleAccessCheck
 * (any of four permissions, including the non-restricted `view color scheme
 * rules`), so the reorder form is withheld from accounts lacking `update` on
 * the entities being reordered; the read survives. Access is asked of the
 * entities, so ColorSchemeRuleAccessControlHandler::checkAccess() remains the
 * one owner of what each permission means.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ColorSchemeRuleListBuilder extends DraggableListBuilder {

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'color_scheme_rule_list';
  }

  /**
   * {@inheritdoc}
   *
   * @return array<string, mixed>
   *   The render array: the reorder form, or a read-only table.
   */
  public function render(): array {
    $build = $this->userMayReorder()
      ? parent::render()
      : $this->renderReadOnly();

    // Which of the two was built depends on the account's permissions, so a
    // cached page must not be served across that boundary.
    $build['#cache']['contexts'][] = 'user.permissions';

    return $build;
  }

  /**
   * {@inheritdoc}
   *
   * @return array<string, mixed>
   *   The table header.
   */
  public function buildHeader(): array {
    return $this->baseHeader() + parent::buildHeader();
  }

  /**
   * {@inheritdoc}
   *
   * @return array<string, mixed>
   *   The table row, as form elements.
   */
  public function buildRow(EntityInterface $entity): array {
    $values = $this->cellValues($entity);

    $row['label'] = $values['label'];
    $row['status'] = ['#markup' => $values['status']];
    $row['scheme_category'] = ['#markup' => $values['scheme_category']];
    $row['scheme_id'] = ['#markup' => $values['scheme_id']];

    return $row + parent::buildRow($entity);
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
  public function submitForm(
    array &$form,
    FormStateInterface $form_state,
  ): void {
    // The render side never offers this form to an account that cannot update
    // the rules, but the route stays open to readers, so the write path
    // states its own condition rather than trusting the button's absence.
    if (!$this->userMayReorder()) {
      throw new AccessDeniedHttpException();
    }

    parent::submitForm($form, $form_state);
    $this->messenger()->addStatus(
      $this->t('Rule order has been saved.'),
    );
  }

  /**
   * Builds the listing without the reorder form around it.
   *
   * @return array<string, mixed>
   *   A render array holding a plain table.
   */
  private function renderReadOnly(): array {
    $build = [];
    $build['table'] = [
      '#type' => 'table',
      '#header' => $this->baseHeader() + [
        'operations' => $this->t('Operations'),
      ],
      '#rows' => [],
      '#empty' => $this->t('There are no color scheme rules yet.'),
    ];

    foreach ($this->load() as $entity) {
      $row = $this->cellValues($entity);
      $row['operations'] = ['data' => $this->buildOperations($entity)];
      $build['table']['#rows'][(string) $entity->id()] = ['data' => $row];
    }

    return $build;
  }

  /**
   * Whether this account may save a new order for every rule listed.
   *
   * Saving the form writes all of them at once, so one rule the account cannot
   * update is enough to withhold it. An empty listing has nothing to reorder,
   * which is why it renders read-only for everyone.
   *
   * @return bool
   *   TRUE when the reorder form may be built and submitted.
   */
  private function userMayReorder(): bool {
    $entities = $this->load();
    if ($entities === []) {
      return FALSE;
    }

    foreach ($entities as $entity) {
      if (!$entity->access('update')) {
        return FALSE;
      }
    }

    return TRUE;
  }

  /**
   * The four columns this class adds, in one place for both renderings.
   *
   * @param \Drupal\Core\Entity\EntityInterface $entity
   *   The rule being listed.
   *
   * @return array<string, string|\Drupal\Core\StringTranslation\TranslatableMarkup>
   *   The cell values, keyed by column: label, status, scheme_category,
   *   scheme_id.
   */
  private function cellValues(EntityInterface $entity): array {
    /** @var \Drupal\apex_schemes\ColorSchemeRuleInterface $entity */
    $schemeCategory = $entity->getSchemeCategory();
    $schemeId = $entity->getSchemeId();

    return [
      'label' => $entity->label() ?? '',
      'status' => $entity->getStatus()
        ? $this->t('Enabled')
        : $this->t('Disabled'),
      'scheme_category' => $schemeCategory
        ? $this->humanize($schemeCategory)
        : $this->t('None'),
      'scheme_id' => $schemeId
        ? $this->humanize(str_replace('apex-', '', $schemeId))
        : $this->t('None'),
    ];
  }

  /**
   * The header cells this class adds, before core's weight and operations.
   *
   * @return array<string, \Drupal\Core\StringTranslation\TranslatableMarkup>
   *   The header cells, keyed by column.
   */
  private function baseHeader(): array {
    return [
      'label' => $this->t('Label'),
      'status' => $this->t('Status'),
      'scheme_category' => $this->t('Category'),
      'scheme_id' => $this->t('Scheme'),
    ];
  }

  /**
   * Converts machine names to human-readable format.
   *
   * @param string $value
   *   The machine name.
   *
   * @return string
   *   The human-readable name.
   */
  protected function humanize(string $value): string {
    if (empty($value)) {
      return '';
    }
    return ucwords(str_replace(['_', '-'], ' ', $value));
  }

}
