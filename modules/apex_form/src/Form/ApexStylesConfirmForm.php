<?php

declare(strict_types=1);

namespace Drupal\apex_form\Form;

use Drupal\apex_form\Service\Editor\ApexStyleInstallerInterface;
use Drupal\Component\Render\MarkupInterface;
use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Entity\EntityFieldManagerInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\ConfirmFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;
use Drupal\filter\FilterFormatInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Confirms adding or removing the APEX styles and icons on one text format.
 *
 * The routes (apex_form.styles_add / apex_form.styles_remove) carry the
 * operation and core's own `filter_format.update` access. A GET only shows
 * the question; the write happens on the confirmed POST, which the Form API
 * protects with its token. The installer saves a validated pair or nothing.
 *
 * @see \Drupal\apex_form\Service\Editor\ApexStyleInstallerInterface
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ApexStylesConfirmForm extends ConfirmFormBase {

  /**
   * The format the action applies to.
   */
  protected ?FilterFormatInterface $filterFormat = NULL;

  /**
   * The operation: `add` or `remove`.
   */
  protected string $operation = 'add';

  /**
   * Constructs ApexStylesConfirmForm.
   *
   * @param \Drupal\apex_form\Service\Editor\ApexStyleInstallerInterface $styleInstaller
   *   The style installer.
   * @param \Drupal\Core\Entity\EntityFieldManagerInterface $entityFieldManager
   *   The entity field manager, to find text fields.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager, to count content holding an icon.
   */
  public function __construct(
    protected ApexStyleInstallerInterface $styleInstaller,
    protected EntityFieldManagerInterface $entityFieldManager,
    protected EntityTypeManagerInterface $entityTypeManager,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new self(
      $container->get(ApexStyleInstallerInterface::class),
      $container->get('entity_field.manager'),
      $container->get('entity_type.manager'),
    );
  }

  /**
   * Route access: the format must be one the installer supports.
   *
   * Runs alongside `_entity_access`, so both must allow. A format whose text
   * editor is not CKEditor 5 (or has none) is refused; the result varies
   * with the format and its editor config.
   *
   * @param \Drupal\filter\FilterFormatInterface $filter_format
   *   The text format, from the route.
   *
   * @return \Drupal\Core\Access\AccessResultInterface
   *   The access result.
   */
  public function access(FilterFormatInterface $filter_format): AccessResultInterface {
    return AccessResult::allowedIf($this->styleInstaller->isSupported((string) $filter_format->id()))
      ->addCacheableDependency($filter_format)
      ->addCacheTags(['config:editor.editor.' . $filter_format->id()]);
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'apex_form_styles_confirm';
  }

  /**
   * {@inheritdoc}
   *
   * @param array<string, mixed> $form
   *   The form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   * @param \Drupal\filter\FilterFormatInterface|null $filter_format
   *   The text format, from the route.
   * @param string $op
   *   The operation, from the route defaults.
   *
   * @return array<string, mixed>
   *   The form.
   */
  public function buildForm(array $form, FormStateInterface $form_state, ?FilterFormatInterface $filter_format = NULL, string $op = 'add'): array {
    $this->filterFormat = $filter_format;
    $this->operation = $op === 'remove' ? 'remove' : 'add';
    return parent::buildForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   */
  public function getQuestion(): TranslatableMarkup {
    $args = ['%format' => $this->filterFormat?->label() ?? ''];
    return $this->operation === 'remove'
      ? $this->t('Remove the APEX styles and icons from the %format text format?', $args)
      : $this->t('Add the APEX styles and icons to the %format text format?', $args);
  }

  /**
   * {@inheritdoc}
   */
  public function getDescription(): TranslatableMarkup {
    if ($this->operation !== 'remove') {
      return $this->t("Appends the APEX content styles to the Style list of this format's CKEditor 5 toolbar, adds the Style button when it is missing, adds the Icon button, turns on the APEX icons filter after the HTML filter, and updates the allowed HTML to match. Styles the site already has are kept. Nothing is saved if CKEditor 5 reports a problem.");
    }
    return $this->t("Removes only what the APEX action added: its entries in the Style list of this format's CKEditor 5 toolbar (and the Style button when no other style is left), the Icon button and the APEX icons filter. The allowed HTML is updated to match. Icons already placed in text using this format will stop showing, and may be removed the next time that text is edited: @count. Nothing is saved if CKEditor 5 reports a problem.", [
      '@count' => $this->formatPlural($this->countContentWithIcons(), '1 content item using this format currently contains an icon', '@count content items using this format currently contain an icon'),
    ]);
  }

  /**
   * How many content entities hold an icon in a text field of this format.
   *
   * One count query per text field (text, text_long, text_with_summary) on
   * the current revision: `format` equals this format and `value` contains
   * `<apex-icon`. Access is not checked on purpose: the admin needs the
   * real number, and only the count is shown. Older revisions are not
   * counted; a field whose query fails is skipped.
   *
   * @return int
   *   The number of entities, summed over fields.
   */
  private function countContentWithIcons(): int {
    if ($this->filterFormat === NULL) {
      return 0;
    }
    $count = 0;
    foreach (['text', 'text_long', 'text_with_summary'] as $type) {
      foreach ($this->entityFieldManager->getFieldMapByFieldType($type) as $entityTypeId => $fields) {
        foreach (array_keys($fields) as $fieldName) {
          try {
            $count += (int) $this->entityTypeManager->getStorage($entityTypeId)->getQuery()
              ->accessCheck(FALSE)
              ->condition($fieldName . '.format', $this->filterFormat->id())
              ->condition($fieldName . '.value', '<apex-icon', 'CONTAINS')
              ->count()
              ->execute();
          }
          catch (\Exception) {
            continue;
          }
        }
      }
    }
    return $count;
  }

  /**
   * {@inheritdoc}
   */
  public function getConfirmText(): TranslatableMarkup {
    return $this->operation === 'remove' ? $this->t('Remove APEX styles') : $this->t('Add APEX styles');
  }

  /**
   * {@inheritdoc}
   */
  public function getCancelUrl(): Url {
    return $this->filterFormat === NULL
      ? Url::fromRoute('filter.admin_overview')
      : $this->filterFormat->toUrl('edit-form');
  }

  /**
   * {@inheritdoc}
   *
   * @param array<string, mixed> $form
   *   The form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $form_state->setRedirectUrl($this->getCancelUrl());
    if ($this->filterFormat === NULL) {
      return;
    }
    $formatId = (string) $this->filterFormat->id();
    $args = ['%format' => $this->filterFormat->label()];
    $nothingToDo = $this->operation === 'remove'
      ? !$this->styleInstaller->hasAny($formatId)
      : $this->styleInstaller->isInstalled($formatId);
    if ($nothingToDo) {
      $this->messenger()->addWarning($this->operation === 'remove'
        ? $this->t('There are no APEX styles or icons to remove from %format; nothing was changed.', $args)
        : $this->t('%format already has every APEX style and the icons; nothing was changed.', $args));
      return;
    }
    $problems = $this->operation === 'remove'
      ? $this->styleInstaller->remove($formatId)
      : $this->styleInstaller->add($formatId);

    if ($problems !== []) {
      foreach ($problems as $problem) {
        $this->messenger()->addError($problem instanceof MarkupInterface ? $problem : (string) $problem);
      }
      $this->messenger()->addError($this->t('Nothing was saved; %format is unchanged.', ['%format' => $this->filterFormat->label()]));
      return;
    }
    $this->messenger()->addStatus($this->operation === 'remove'
      ? $this->t('The APEX styles and icons were removed from %format.', ['%format' => $this->filterFormat->label()])
      : $this->t('The APEX styles and icons were added to %format.', ['%format' => $this->filterFormat->label()]));
  }

}
