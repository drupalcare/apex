<?php

declare(strict_types=1);

namespace Drupal\apex_patterns\Service\Insert;

use Drupal\apex_patterns\Hook\PatternInsertHooks;
use Drupal\Component\Utility\NestedArray;
use Drupal\Core\Ajax\AjaxResponse;
use Drupal\Core\Ajax\AnnounceCommand;
use Drupal\Core\Ajax\FocusFirstCommand;
use Drupal\Core\Ajax\InsertCommand;
use Drupal\Core\Ajax\PrependCommand;
use Drupal\Core\Ajax\ReplaceCommand;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\Entity\EntityFormDisplay;
use Drupal\Core\Entity\EntityFormInterface;
use Drupal\Core\Field\FieldStorageDefinitionInterface;
use Drupal\Core\Field\WidgetBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Messenger\MessengerInterface;
use Drupal\Core\Render\RendererInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\StringTranslation\TranslationInterface;
use Psr\Log\LoggerInterface;

/**
 * The "Insert pattern" button's validate, submit and Ajax callbacks.
 *
 * Named on the button as "apex_patterns.insert_form:<method>" (core resolves
 * service callbacks through CallableResolver since 11.3), so the form cache
 * stores a string, never this object.
 *
 * The submit appends the built tree to the Paragraphs widget state exactly as
 * ParagraphsWidget::duplicateSubmit() appends a copy: `entity`, `display`,
 * `mode: edit` at delta `items_count`, then `items_count`/`real_item_count`
 * up by one and a rebuild. Nothing is saved until the host is saved. Those
 * keys are Paragraphs internals, not an API: PatternInsertFormTest pins them.
 *
 * Access is checked again here, not only where the control is drawn: a
 * forged POST of the button by a user without the permission, or without
 * edit access to the field, or naming a pattern the field may not take,
 * changes nothing.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class PatternInsertForm {

  use StringTranslationTrait;

  /**
   * Where the submit leaves the inserted delta and pattern id.
   *
   * Read by the Ajax callback (the delta, for focus) and by
   * PatternInsertHooks (the pattern id, for the "Added ..." line).
   */
  public const INSERTED_KEY = ['apex_patterns', 'inserted'];

  /**
   * Constructs the form callbacks.
   *
   * @param \Drupal\apex_patterns\Service\Insert\PatternInserterInterface $inserter
   *   The offered list and the build.
   * @param \Drupal\Core\Session\AccountInterface $currentUser
   *   The editor.
   * @param \Drupal\Core\Messenger\MessengerInterface $messenger
   *   Notices for the editor.
   * @param \Drupal\Core\Render\RendererInterface $renderer
   *   Renders the Ajax replacement.
   * @param \Psr\Log\LoggerInterface $logger
   *   The apex_patterns channel.
   * @param \Drupal\Core\StringTranslation\TranslationInterface $stringTranslation
   *   Translates the messages.
   * @param \Drupal\apex_patterns\Service\Insert\PictureSizesInterface $pictureSizes
   *   The picture sizes for the inserted pattern's images.
   */
  public function __construct(
    private readonly PatternInserterInterface $inserter,
    private readonly AccountInterface $currentUser,
    private readonly MessengerInterface $messenger,
    private readonly RendererInterface $renderer,
    private readonly LoggerInterface $logger,
    TranslationInterface $stringTranslation,
    private readonly PictureSizesInterface $pictureSizes,
  ) {
    $this->setStringTranslation($stringTranslation);
  }

  /**
   * Validates the chosen pattern, the field and the editor's access.
   *
   * @param array<string, mixed> $form
   *   The complete form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  public function validate(array &$form, FormStateInterface $form_state): void {
    $button = $form_state->getTriggeringElement() ?? [];
    $info = $button['#apex_patterns'] ?? NULL;
    if (!is_array($info)) {
      return;
    }
    $choiceName = implode('][', $info['pattern_parents']);
    $host = $this->host($form_state, (string) $info['field_name']);
    if ($host === NULL || !$this->mayInsert($host, (string) $info['field_name'])) {
      $form_state->setErrorByName($choiceName, $this->t('You may not insert patterns into this field.'));
      return;
    }
    $patternId = $form_state->getValue($info['pattern_parents']);
    if (!is_string($patternId) || $patternId === '') {
      $form_state->setErrorByName($choiceName, $this->t('Choose a pattern to insert.'));
      return;
    }
    $missing = $this->inserter->missingModules($patternId);
    if ($missing !== []) {
      $form_state->setErrorByName($choiceName, $this->t('This pattern needs these modules: @modules. Install them, then insert it.', ['@modules' => implode(', ', $missing)]));
      return;
    }
    $field = $host->getFieldDefinition((string) $info['field_name']);
    if ($field === NULL || !isset($this->inserter->offered($field, $this->currentUser)[$patternId])) {
      $form_state->setErrorByName($choiceName, $this->t('This pattern cannot be inserted into this field.'));
      return;
    }
    $state = WidgetBase::getWidgetState($info['field_parents'], (string) $info['field_name'], $form_state);
    $cardinality = $field->getFieldStorageDefinition()->getCardinality();
    if ($cardinality !== FieldStorageDefinitionInterface::CARDINALITY_UNLIMITED && (int) ($state['real_item_count'] ?? 0) >= $cardinality) {
      $form_state->setErrorByName($choiceName, $this->t('This field is full. Remove a section before inserting a pattern.'));
    }
  }

  /**
   * Builds the pattern into the widget state and rebuilds the form.
   *
   * @param array<string, mixed> $form
   *   The complete form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  public function submit(array &$form, FormStateInterface $form_state): void {
    $form_state->setRebuild();
    $button = $form_state->getTriggeringElement() ?? [];
    $info = $button['#apex_patterns'] ?? NULL;
    if (!is_array($info)) {
      return;
    }
    $fieldName = (string) $info['field_name'];
    $host = $this->host($form_state, $fieldName);
    // Validation refused these already; a submit never trusts that alone.
    if ($host === NULL || !$this->mayInsert($host, $fieldName)) {
      return;
    }
    $patternId = (string) $form_state->getValue($info['pattern_parents']);
    try {
      $built = $this->inserter->build($patternId, $host, $fieldName);
    }
    catch (\InvalidArgumentException $e) {
      $this->logger->error('Pattern @id could not be inserted: @message', [
        '@id' => $patternId,
        '@message' => $e->getMessage(),
      ]);
      $this->messenger->addError($this->t('The pattern could not be inserted. A paragraph type it needs is missing on this site.'));
      return;
    }
    $paragraph = $built['paragraph'];
    $state = WidgetBase::getWidgetState($info['field_parents'], $fieldName, $form_state);
    $delta = (int) ($state['items_count'] ?? 0);
    $state['paragraphs'][$delta] = [
      'entity' => $paragraph,
      'display' => EntityFormDisplay::collectRenderDisplay($paragraph, (string) $info['form_mode']),
      'mode' => 'edit',
    ];
    $state['items_count'] = $delta + 1;
    $state['real_item_count'] = (int) ($state['real_item_count'] ?? 0) + 1;
    WidgetBase::setWidgetState($info['field_parents'], $fieldName, $form_state, $state);

    // The choice is spent: the rebuilt control starts with nothing selected.
    $input = &$form_state->getUserInput();
    NestedArray::unsetValue($input, $info['pattern_parents']);

    $form_state->set(self::INSERTED_KEY, ['delta' => $delta, 'pattern' => $patternId]);
    foreach ($built['messages'] as $message) {
      $this->messenger->addWarning($message);
    }
    $this->messenger->addStatus($this->t('Pattern inserted. Change its words and pictures, then save to keep it.'));
    $this->pictureSizesMessage($paragraph);
  }

  /**
   * Tells the editor the size each sample picture should be replaced at.
   *
   * @param \Drupal\Core\Entity\ContentEntityInterface $paragraph
   *   The inserted section.
   */
  private function pictureSizesMessage(ContentEntityInterface $paragraph): void {
    $parts = [];
    foreach ($this->pictureSizes->forParagraph($paragraph) as $row) {
      $size = $row['height'] === NULL
        ? $this->t('@width px wide', ['@width' => $row['width']])
        : $this->t('@width × @height px', ['@width' => $row['width'], '@height' => $row['height']]);
      $parts[] = $row['count'] > 1
        ? $this->t('@label (@count): @size', ['@label' => $row['label'], '@count' => $row['count'], '@size' => $size])
        : $this->t('@label: @size', ['@label' => $row['label'], '@size' => $size]);
    }
    if ($parts === []) {
      return;
    }
    $this->messenger->addStatus($this->t('Replace the sample pictures with your own at this size or larger, in the same shape: @sizes.', [
      '@sizes' => implode('; ', array_map('strval', $parts)),
    ]));
  }

  /**
   * Replaces the widget, then moves focus into the inserted section.
   *
   * Mirrors AjaxRenderer::renderResponse() (the widget, then the status
   * messages), and adds core's FocusFirstCommand: focus goes to the first
   * field of the new paragraph and Drupal's Ajax skips its own refocus of
   * the button. No module JavaScript is needed.
   *
   * @param array<string, mixed> $form
   *   The complete, rebuilt form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   *
   * @return \Drupal\Core\Ajax\AjaxResponse
   *   The commands.
   */
  public function ajax(array &$form, FormStateInterface $form_state): AjaxResponse {
    $button = $form_state->getTriggeringElement() ?? [];
    $fieldName = (string) ($button['#apex_patterns']['field_name'] ?? '');
    $element = $form[$fieldName]['widget'] ?? [];
    $control = $form[PatternInsertHooks::formKey($fieldName)] ?? [];
    // Read before the picker is rendered.
    $status = $control['actions']['status']['sentence']['#markup'] ?? NULL;

    $response = new AjaxResponse();
    $html = $this->renderer->renderRoot($element);
    $response->setAttachments($element['#attached'] ?? []);
    $response->addCommand(new InsertCommand(NULL, $html));
    // The picker sits under the Title, outside the field: redraw it too.
    $picker = $this->renderer->renderRoot($control);
    $response->addAttachments($control['#attached'] ?? []);
    $response->addCommand(new ReplaceCommand('#' . PatternInsertHooks::wrapperId($fieldName), $picker));
    $messages = ['#type' => 'status_messages'];
    $output = $this->renderer->renderRoot($messages);
    if ((string) $output !== '') {
      $response->addCommand(new PrependCommand(NULL, $output));
    }

    $inserted = $form_state->get(self::INSERTED_KEY);
    $selector = is_array($inserted) ? ($element[$inserted['delta']]['subform']['#attributes']['data-drupal-selector'] ?? NULL) : NULL;
    if (is_string($selector) && $selector !== '') {
      $response->addCommand(new FocusFirstCommand('[data-drupal-selector="' . $selector . '"]'));
      // The picker's own status line says what was added; announce the same
      // sentence rather than a second wording of it.
      $sentence = $status !== NULL && (string) $status !== '' ? (string) $status : (string) $this->t('Pattern inserted.');
      $response->addCommand(new AnnounceCommand(strip_tags($sentence)));
    }
    return $response;
  }

  /**
   * The entity the form edits, when it carries the field.
   *
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   * @param string $fieldName
   *   The paragraphs field.
   *
   * @return \Drupal\Core\Entity\ContentEntityInterface|null
   *   The host, or NULL.
   */
  private function host(FormStateInterface $form_state, string $fieldName): ?ContentEntityInterface {
    $object = $form_state->getFormObject();
    if (!$object instanceof EntityFormInterface) {
      return NULL;
    }
    $host = $object->getEntity();
    return $host instanceof ContentEntityInterface && $host->hasField($fieldName) ? $host : NULL;
  }

  /**
   * Whether the editor may insert into this field of this host.
   *
   * @param \Drupal\Core\Entity\ContentEntityInterface $host
   *   The edited entity.
   * @param string $fieldName
   *   The paragraphs field.
   *
   * @return bool
   *   TRUE with the permission and edit access to the field.
   */
  private function mayInsert(ContentEntityInterface $host, string $fieldName): bool {
    return $this->currentUser->hasPermission(PatternInserterInterface::PERMISSION)
      && $host->get($fieldName)->access('edit', $this->currentUser);
  }

}
