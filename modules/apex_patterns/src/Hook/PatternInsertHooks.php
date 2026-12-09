<?php

declare(strict_types=1);

namespace Drupal\apex_patterns\Hook;

use Drupal\apex_patterns\Service\Insert\PatternInserterInterface;
use Drupal\apex_patterns\Service\Insert\PatternInsertForm;
use Drupal\apex_patterns\Service\Registry\PatternRegistryInterface;
use Drupal\apex_patterns\Service\Translation\PatternTranslatorInterface;
use Drupal\apex_patterns\Service\Wireframe\WireframeBuilderInterface;
use Drupal\Core\Extension\ModuleExtensionList;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Field\WidgetBase;
use Drupal\Core\File\FileUrlGeneratorInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Component\Utility\Html;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Render\Element;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Drupal\paragraphs\Plugin\Field\FieldWidget\ParagraphsWidget;

/**
 * Draws the APEX Patterns picker under a node's Title.
 *
 * Plan PI1 section 3.4. It is drawn only when the Paragraphs widget has its
 * own `add_more` element: Paragraphs builds that element only when the field
 * is not full, the form is not programmatic and references may change (not
 * while translating), which are this control's conditions too.
 *
 * Shown only with the `insert apex patterns` permission and edit access to
 * the field, on a node's top-level field using the "paragraphs" widget (the
 * legacy widget and nested paragraph fields get nothing). The validate,
 * submit and Ajax callbacks are PatternInsertForm's and check access again.
 *
 * No APEX-theme gate (rule 12b): this is the edit form, drawn in whichever
 * theme the site uses for editing, usually an admin theme.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class PatternInsertHooks {

  use StringTranslationTrait;

  /**
   * The control's key inside the widget's add_more element.
   */
  public const CONTROL_KEY = 'apex_patterns_insert';

  /**
   * Constructs the hooks.
   *
   * @param \Drupal\apex_patterns\Service\Insert\PatternInserterInterface $inserter
   *   The patterns this field may take.
   * @param \Drupal\apex_patterns\Service\Registry\PatternRegistryInterface $registry
   *   The family names.
   * @param \Drupal\apex_patterns\Service\Translation\PatternTranslatorInterface $translator
   *   Translates the registry's words.
   * @param \Drupal\apex_patterns\Service\Wireframe\WireframeBuilderInterface $wireframes
   *   Draws each pattern's wireframe.
   * @param \Drupal\Core\Session\AccountInterface $currentUser
   *   The editor.
   * @param \Drupal\Core\Extension\ModuleExtensionList $moduleList
   *   Finds this module's preview pictures.
   * @param \Drupal\Core\File\FileUrlGeneratorInterface $fileUrlGenerator
   *   Turns a preview's path into its URL.
   * @param string $appRoot
   *   The Drupal root, to check that a preview file exists.
   */
  public function __construct(
    private readonly PatternInserterInterface $inserter,
    private readonly PatternRegistryInterface $registry,
    private readonly PatternTranslatorInterface $translator,
    private readonly WireframeBuilderInterface $wireframes,
    private readonly AccountInterface $currentUser,
    private readonly ModuleExtensionList $moduleList,
    private readonly FileUrlGeneratorInterface $fileUrlGenerator,
    #[Autowire(param: 'app.root')]
    private readonly string $appRoot,
  ) {}

  /**
   * Adds the control to a node's paragraphs field.
   *
   * @param array<string, mixed> $field_widget_complete_form
   *   The complete widget form for one field.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   * @param array<string, mixed> $context
   *   Widget context: form, widget, items, default.
   */
  #[Hook('field_widget_complete_form_alter')]
  public function fieldWidgetCompleteFormAlter(array &$field_widget_complete_form, FormStateInterface $form_state, array $context): void {
    if (!$this->currentUser->hasPermission(PatternInserterInterface::PERMISSION)) {
      return;
    }
    $widget = $context['widget'] ?? NULL;
    $items = $context['items'] ?? NULL;
    if (!$widget instanceof ParagraphsWidget || !$items instanceof FieldItemListInterface) {
      return;
    }
    $parents = $context['form']['#parents'] ?? NULL;
    if ($parents !== [] || $items->getEntity()->getEntityTypeId() !== 'node') {
      return;
    }
    if (!isset($field_widget_complete_form['widget']['add_more']) || !$items->access('edit', $this->currentUser)) {
      return;
    }
    $field = $items->getFieldDefinition();
    $offered = $this->inserter->offered($field, $this->currentUser);
    if ($offered === []) {
      return;
    }
    $fieldName = $field->getName();
    $state = WidgetBase::getWidgetState($parents, $fieldName, $form_state);
    $choiceParents = [self::CONTROL_KEY, $fieldName, 'pattern'];
    $added = $this->addedSentence($form_state, $offered);
    $libraryUrl = Url::fromRoute('apex_patterns.library');

    // On the widget itself, under its "Add Paragraph" button, NOT inside
    // `add_more`: Paragraphs shows `add_more` in a dialog that is a COPY
    // placed outside the <form>, and proxies only its own buttons back to the
    // originals. A radio chosen in that copy was never submitted (measured
    // 2026-10-25 on apexpkg node/301: request sent, server answered "Choose a
    // pattern to insert").
    $field_widget_complete_form['widget'][self::CONTROL_KEY] = [
      '#type' => 'details',
      // The module's own name and mark in the summary, so they show while the
      // picker is closed (drupal.org's advertising policy: a project naming
      // itself in its own screens is not an advertisement; inserted content
      // carries no mark).
      '#title' => $this->summary(),
      // Closed until used; left open after an insert so the "Added ..." line
      // is seen.
      '#open' => $added !== NULL,
      '#prefix' => '<div id="' . self::wrapperId($fieldName) . '">',
      '#suffix' => '</div>',
      '#attributes' => ['class' => ['apex-patterns-insert']],
      '#attached' => ['library' => ['apex_patterns/insert']],
      '#cache' => [
        'contexts' => ['user.permissions'],
        'tags' => [PatternRegistryInterface::CACHE_TAG],
      ],
      'intro' => [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#attributes' => ['class' => ['apex-patterns-insert__intro']],
        '#value' => $this->t('Pick a layout. It is added to the end with sample words and pictures; change them before you save.'),
      ],
      // Above the choices, beside the search (patterns-insert.js puts the
      // search and this bar on one row): the status line and the one Ajax
      // submit. The script writes the "Selected: ..." line into the same
      // status element.
      'actions' => [
        '#type' => 'container',
        '#attributes' => ['class' => ['apex-patterns-insert__actions']],
        'status' => [
          '#type' => 'html_tag',
          '#tag' => 'p',
          '#attributes' => [
            'class' => ['apex-patterns-insert__status'],
            'role' => 'status',
          ],
          'sentence' => ['#markup' => $added ?? ''],
          'library' => [
            '#type' => 'link',
            '#title' => $this->t('See every pattern in the pattern library.'),
            '#url' => $libraryUrl,
            '#prefix' => ' ',
            '#access' => $added !== NULL && $libraryUrl->access($this->currentUser),
          ],
        ],
        'insert' => [
          '#type' => 'submit',
          '#value' => $this->t('Insert pattern'),
          '#name' => self::CONTROL_KEY . '_' . $fieldName,
          '#attributes' => ['class' => ['button--primary', 'apex-patterns-insert__submit']],
          '#validate' => ['apex_patterns.insert_form:validate'],
          '#submit' => ['apex_patterns.insert_form:submit'],
          '#limit_validation_errors' => [$choiceParents],
          '#ajax' => [
            'callback' => 'apex_patterns.insert_form:ajax',
            'wrapper' => $state['ajax_wrapper_id'] ?? NULL,
          ],
          '#apex_patterns' => [
            'field_name' => $fieldName,
            'field_parents' => $parents,
            'form_mode' => (string) $widget->getSetting('form_display_mode'),
            'pattern_parents' => $choiceParents,
          ],
        ],
      ],
      // Every family in one box of fixed height that scrolls, so the search,
      // the chips and the Insert button stay in view.
      'families' => $this->patterns($offered, $choiceParents),
    ];
  }

  /**
   * Moves each field's picker to just under the Title.
   *
   * It is built with the widget, where the widget's state and conditions are
   * known, and shown here (owner, 2026-11-10). PatternInsertForm::ajax() finds
   * it by self::formKey().
   *
   * @param array<string, mixed> $form
   *   The node form.
   */
  #[Hook('form_node_form_alter')]
  public function nodeFormAlter(array &$form): void {
    foreach (Element::children($form) as $name) {
      if (!isset($form[$name]['widget'][self::CONTROL_KEY])) {
        continue;
      }
      $control = $form[$name]['widget'][self::CONTROL_KEY];
      unset($form[$name]['widget'][self::CONTROL_KEY]);
      // Just under the Title; the PB picker, when present, comes next.
      $control['#weight'] = (float) ($form['title']['#weight'] ?? -100) + 0.1;
      if (isset($form['title']['#group'])) {
        $control['#group'] = $form['title']['#group'];
      }
      $form[self::formKey((string) $name)] = $control;
    }
  }

  /**
   * The picker's key in the node form.
   *
   * @param string $fieldName
   *   The paragraphs field.
   *
   * @return string
   *   The form key.
   */
  public static function formKey(string $fieldName): string {
    return self::CONTROL_KEY . '__' . $fieldName;
  }

  /**
   * The HTML id around the picker, for the Ajax redraw.
   *
   * @param string $fieldName
   *   The paragraphs field.
   *
   * @return string
   *   The id.
   */
  public static function wrapperId(string $fieldName): string {
    return Html::getId('apex-patterns-insert-wrapper-' . $fieldName);
  }

  /**
   * The summary: the logo, then the name.
   *
   * @return array<string, mixed>
   *   A render array; the details element prints it in its summary.
   */
  private function summary(): array {
    return [
      'logo' => [
        '#type' => 'html_tag',
        '#tag' => 'img',
        '#attributes' => [
          'src' => $this->fileUrlGenerator->generateString($this->moduleList->getPath('apex_patterns') . '/images/brand/apex-logo.svg'),
          'alt' => '',
          'class' => ['apex-patterns-insert__logo'],
        ],
      ],
      'name' => [
        '#type' => 'html_tag',
        '#tag' => 'span',
        '#attributes' => ['class' => ['apex-patterns-insert__name']],
        '#value' => $this->t('APEX Patterns'),
      ],
    ];
  }

  /**
   * Gives the APEX Patterns radio its attributes.
   *
   * @param array<string, mixed> $variables
   *   The template variables.
   */
  #[Hook('preprocess_apex_patterns_radio')]
  public function preprocessApexPatternsRadio(array &$variables): void {
    $variables['attributes'] = $variables['element']['#attributes'] ?? [];
  }

  /**
   * Every offered pattern as one card in one grid, one radio group.
   *
   * The families are not drawn as separate groups: each card carries its
   * family as a tag and in data-family, which the chips filter on. Single
   * `radio` elements sharing one #parents form the group;
   * PatternInsertForm::validate() checks the value against the offered list.
   *
   * @param array<string, array<string, mixed>> $offered
   *   Offered patterns keyed by id.
   * @param list<string> $choiceParents
   *   The #parents every radio shares.
   *
   * @return array<string, mixed>
   *   The fieldset holding the grid.
   */
  private function patterns(array $offered, array $choiceParents): array {
    $families = $this->registry->families();
    // One fixed-height box that scrolls, so the search, the chips and the
    // Insert button stay in view. The legend names the group for screen
    // readers only; the chips are its visible heading.
    $build = [
      '#type' => 'fieldset',
      '#title' => $this->t('Patterns'),
      '#title_display' => 'invisible',
      '#attributes' => ['class' => ['apex-patterns-insert__list']],
      'grid' => [
        '#type' => 'container',
        '#attributes' => ['class' => ['apex-patterns-insert__grid']],
      ],
    ];
    foreach ($offered as $id => $pattern) {
      if (!is_string($id)) {
        continue;
      }
      $familyId = (string) ($pattern['family'] ?? '');
      // One id per radio: radios sharing #parents would otherwise all get the
      // same id, and every label would point at the first radio.
      $radioId = Html::getId('apex-patterns-insert-' . $choiceParents[1] . '-' . $id);
      $summary = isset($pattern['summary']) ? $this->translator->translate((string) $pattern['summary']) : NULL;
      $familyName = $families[$familyId]['name'] ?? $familyId;
      $familyName = is_string($familyName) ? $this->translator->translate($familyName) : $familyId;
      $build['grid'][$id] = [
        '#type' => 'container',
        '#attributes' => [
          'class' => ['apex-patterns-insert__option'],
          'data-family' => $familyId,
        ],
        // The family, as a tag over the picture: the cards of every family
        // run together in one grid, so the tag says which kind each is.
        'tag' => [
          '#type' => 'html_tag',
          '#tag' => 'span',
          '#attributes' => [
            'id' => $radioId . '--family',
            'class' => ['apex-patterns-insert__tag'],
          ],
          '#value' => $familyName,
        ],
        'figure' => [
          '#type' => 'html_tag',
          '#tag' => 'div',
          '#attributes' => [
            'class' => ['apex-patterns-insert__figure'],
            'aria-hidden' => 'true',
          ],
          'picture' => $this->figure($id, $pattern),
        ],
        // Row 1: the radio and its label, the title (it wraps beside the
        // radio). The radio and label are drawn by this module, not by the
        // input and form_element templates, so the layout is the same in
        // every admin theme.
        'head' => [
          '#type' => 'container',
          '#attributes' => ['class' => ['apex-patterns-insert__head']],
          'radio' => [
            '#type' => 'radio',
            '#theme' => 'apex_patterns_radio',
            '#theme_wrappers' => [],
            '#id' => $radioId,
            '#return_value' => $id,
            '#parents' => $choiceParents,
            '#default_value' => NULL,
            '#attributes' => [
              'class' => ['apex-patterns-insert__radio'],
              'aria-describedby' => $radioId . '--family' . ($summary !== NULL ? ' ' . $radioId . '--description' : ''),
            ],
          ],
          'label' => [
            '#type' => 'html_tag',
            '#tag' => 'label',
            '#attributes' => [
              'for' => $radioId,
              'class' => ['apex-patterns-insert__title'],
            ],
            '#value' => $this->translator->translate((string) $pattern['name']),
          ],
        ],
        // Row 2: the description.
        'description' => $summary === NULL ? [] : [
          '#type' => 'html_tag',
          '#tag' => 'p',
          '#attributes' => [
            'id' => $radioId . '--description',
            'class' => ['apex-patterns-insert__description'],
          ],
          '#value' => $summary,
        ],
        // Hidden until the radio is checked (CSS). aria-hidden: the radio
        // already announces its checked state.
        'badge' => [
          '#type' => 'html_tag',
          '#tag' => 'span',
          '#attributes' => [
            'class' => ['apex-patterns-insert__badge'],
            'aria-hidden' => 'true',
          ],
          '#value' => $this->t('Selected'),
        ],
      ];
    }
    return $build;
  }

  /**
   * The pattern's photographed sample, or its wireframe when it has none.
   *
   * The photographs are written by scripts/capture-previews.py.
   *
   * @param string $id
   *   The pattern id.
   * @param array<string, mixed> $pattern
   *   The pattern.
   *
   * @return array<string, mixed>
   *   A render array.
   */
  private function figure(string $id, array $pattern): array {
    $path = $this->moduleList->getPath('apex_patterns') . '/images/previews/' . $id . '.webp';
    if (is_file($this->appRoot . '/' . $path)) {
      return [
        '#type' => 'html_tag',
        '#tag' => 'img',
        '#attributes' => [
          'src' => $this->fileUrlGenerator->generateString($path),
          'alt' => '',
          'loading' => 'lazy',
          'decoding' => 'async',
        ],
      ];
    }
    return ['#markup' => $this->wireframes->build($pattern)];
  }

  /**
   * The "Added ..." sentence after an insert in this request, else NULL.
   *
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state PatternInsertForm::submit() wrote to.
   * @param array<string, array<string, mixed>> $offered
   *   Offered patterns keyed by id.
   *
   * @return \Drupal\Core\StringTranslation\TranslatableMarkup|null
   *   The sentence, or NULL when nothing was just inserted.
   */
  private function addedSentence(FormStateInterface $form_state, array $offered): ?TranslatableMarkup {
    $inserted = $form_state->get(PatternInsertForm::INSERTED_KEY);
    $id = is_array($inserted) ? ($inserted['pattern'] ?? NULL) : NULL;
    if (!is_string($id) || !isset($offered[$id]['name'])) {
      return NULL;
    }
    // The link to the library is a render element beside this sentence, not
    // markup inside it (Apex.Semantics.NoMarkupInT).
    return $this->t('Added %name at the end. Change its sample words before you save. Made with APEX Patterns.', [
      '%name' => $this->translator->translate((string) $offered[$id]['name']),
    ]);
  }

}
