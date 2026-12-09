<?php

declare(strict_types=1);

namespace Drupal\apex_block\Hook;

use Drupal\apex\Service\Security\CssClassValidatorInterface;
use Drupal\apex_block\BlockTitleOptions;
use Drupal\apex_block\Service\BlockTitleVisibility\BlockTitleVisibilityMigratorInterface;
use Drupal\block\BlockInterface;
use Drupal\Core\Entity\EntityFormInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\StringTranslation\TranslationInterface;
use Drupal\Core\Template\Attribute;

/**
 * Hook implementations for apex_block module.
 *
 * This class uses Drupal 11.1+ OOP hooks with autowired dependency injection.
 * Classes in src/Hook/ are auto-discovered - no service registration needed.
 *
 * Note: Entity builder callback remains in .module file as it's referenced
 * by string name in the form's #entity_builders array.
 */
final class ApexBlockHooks {

  use StringTranslationTrait;

  /**
   * Constructs ApexBlockHooks.
   *
   * @param \Drupal\apex_block\Service\BlockTitleVisibility\BlockTitleVisibilityMigratorInterface $titleVisibilityMigrator
   *   The title visibility migrator service.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   * @param \Drupal\Core\StringTranslation\TranslationInterface $stringTranslation
   *   The string translation service.
   * @param \Drupal\apex\Service\Security\CssClassValidatorInterface $cssClassValidator
   *   The suite's one owner of CSS class strings from config or user input.
   */
  public function __construct(
    private readonly BlockTitleVisibilityMigratorInterface $titleVisibilityMigrator,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    TranslationInterface $stringTranslation,
    private readonly CssClassValidatorInterface $cssClassValidator,
  ) {
    $this->stringTranslation = $stringTranslation;
  }

  /**
   * Implements hook_help().
   *
   * @param string $route_name
   *   The route name.
   * @param \Drupal\Core\Routing\RouteMatchInterface $route_match
   *   The current route match.
   *
   * @return string
   *   The help text, or empty string.
   */
  #[Hook('help')]
  public function help(string $route_name, RouteMatchInterface $route_match): string {
    if ($route_name === 'help.page.apex_block') {
      return '<h3>' . $this->t('About') . '</h3>'
        . '<p>' . $this->t('APEX Block provides block title visibility controls for the APEX theme and all its sub-themes, and a CSS classes field on every block in every theme.') . '</p>'
        . '<h3>' . $this->t('Features') . '</h3>'
        . '<dl>'
        . '<dt>' . $this->t('Block Title Visibility Modes') . '</dt>'
        . '<dd>' . $this->t('Configure each block title to be visible, visually hidden (for screen readers only), or completely removed from HTML output.') . '</dd>'
        . '<dt>' . $this->t('Custom Heading Tags') . '</dt>'
        . '<dd>' . $this->t('Choose the HTML heading tag (H1-H6 or DIV) for each block title to improve document structure and accessibility.') . '</dd>'
        . '<dt>' . $this->t('CSS classes') . '</dt>'
        . '<dd>' . $this->t('Add one or more CSS classes, separated by spaces, to any block wrapper in any theme. Leave the field empty to add none.') . '</dd>'
        . '</dl>';
    }
    return '';
  }

  /**
   * Implements hook_form_FORM_ID_alter() for block_form.
   *
   * @param array<string, mixed> &$form
   *   The form render array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The current form state.
   */
  #[Hook('form_block_form_alter')]
  public function formBlockFormAlter(array &$form, FormStateInterface $form_state): void {
    $formObject = $form_state->getFormObject();
    if (!$formObject instanceof EntityFormInterface) {
      return;
    }
    $block = $formObject->getEntity();
    if (!$block instanceof BlockInterface) {
      return;
    }

    // CSS classes are offered for every block in every theme, whatever the
    // title feature says, so they come before its early returns.
    $this->addCssClassesField($form, $block);

    if (!$this->titleVisibilityMigrator->isFeatureEnabled()) {
      return;
    }

    // isFeatureEnabled() asks about the default theme; this asks about the
    // block's own theme, so admin-theme blocks get no dead dropdowns.
    if (!$this->titleVisibilityMigrator->appliesToTheme($block->getTheme())) {
      return;
    }

    // If the block does NOT support 'label_display', do not alter the form.
    if (!isset($form['settings']['label_display'])) {
      return;
    }

    // Capture original label_display value and stored custom setting.
    $original = $form['settings']['label_display']['#default_value'] ?? NULL;
    $stored = $block->getThirdPartySetting('apex_block', 'block__title_visibility');

    // Precedence: the block's stored mode; else the site-wide default for a
    // new block; else derived from core's label_display for an existing one.
    $default = $stored ?? ($block->isNew()
      ? $this->titleVisibilityMigrator->getSiteDefaultVisibility()
      : $this->titleVisibilityMigrator->visibilityFromLabelDisplay($original));

    // Unset the core checkbox.
    unset($form['settings']['label_display']);

    // Create visibility dropdown.
    $dropdownVisibility = [
      '#type' => 'select',
      '#title' => $this->t('Block title visibility mode'),
      '#options' => BlockTitleOptions::visibility(),
      '#default_value' => $default,
      '#description' => $this->t('Controls how this block title is rendered in the HTML.'),
      '#parents' => ['settings', 'block__title_visibility'],
      '#element_validate' => [[self::class, 'syncLabelDisplayValidate']],
    ];

    // Core has no per-block title tag: a new block takes the site-wide
    // default, an existing one the fallback its output already uses.
    $headingLevel = $block->getThirdPartySetting('apex_block', 'block__title_tag') ?? ($block->isNew()
      ? $this->titleVisibilityMigrator->getSiteDefaultTag()
      : BlockTitleVisibilityMigratorInterface::DEFAULT_TAG);

    // Create heading tag dropdown.
    $dropdownTag = [
      '#type' => 'select',
      '#title' => $this->t('Block title tag'),
      '#options' => BlockTitleOptions::tags(),
      '#default_value' => $headingLevel,
      '#description' => $this->t('Choose an HTML wrapper for the block title. Use H2-H6 for headings. Use "Div" if you do not want to affect heading structure. Avoid H1 unless this is the primary page title.'),
      '#parents' => ['settings', 'block__title_tag'],
      '#states' => [
        'visible' => [
          ':input[name="settings[block__title_visibility]"]' => ['!value' => 'none'],
        ],
      ],
    ];

    // Insert both fields after the CSS classes field, which sits right
    // under the Title.
    $form['settings'] = self::insertAfter($form['settings'], isset($form['settings']['block__classes']) ? 'block__classes' : 'label', [
      'block__title_visibility' => $dropdownVisibility,
      'block__title_tag' => $dropdownTag,
    ]);

    // Attach entity builder (must remain procedural).
    $form['#entity_builders'][] = '_apex_block_form_entity_builder';
  }

  /**
   * Adds the "CSS classes" field under the block's Title.
   *
   * No default and no generated class: an empty field adds nothing, so the
   * block's markup only changes when an editor asks for it.
   *
   * @param array<string, mixed> &$form
   *   The block form.
   * @param \Drupal\block\BlockInterface $block
   *   The block being edited or placed.
   */
  private function addCssClassesField(array &$form, BlockInterface $block): void {
    if (!isset($form['settings']) || !is_array($form['settings'])) {
      return;
    }

    $field = [
      '#type' => 'textfield',
      '#title' => $this->t('CSS classes'),
      '#default_value' => (string) ($block->getThirdPartySetting('apex_block', 'block__classes') ?? ''),
      '#description' => $this->t('Classes added to the block wrapper. Separate several with spaces, for example %example. Each class starts with a letter, an underscore or a hyphen, and holds only letters, numbers, hyphens and underscores. Leave empty to add none.', ['%example' => 'blog-author card']),
      '#maxlength' => 255,
      '#parents' => ['settings', 'block__classes'],
      // service:method notation (CallableResolver), so the callback reaches
      // the injected validator and the form array stays serializable.
      '#element_validate' => [self::class . ':validateCssClasses'],
    ];

    $form['settings'] = isset($form['settings']['label'])
      ? self::insertAfter($form['settings'], 'label', ['block__classes' => $field])
      : ['block__classes' => $field] + $form['settings'];

    $form['#entity_builders'][] = [self::class, 'buildCssClasses'];
  }

  /**
   * Entity builder: saves the block's CSS classes.
   *
   * The value arrives normalized from ::validateCssClasses(). An empty field
   * removes the setting rather than storing an empty string, so a block nobody
   * gave classes exports nothing. Static because entity builders are called
   * through EntityForm::buildEntity() without the callable resolver, and the
   * form array is serialized.
   *
   * @param string $entity_type
   *   The entity type identifier.
   * @param \Drupal\block\BlockInterface $block
   *   The block entity being built.
   * @param array<string, mixed> $form
   *   The complete form array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The current state of the form.
   */
  public static function buildCssClasses(string $entity_type, BlockInterface $block, array &$form, FormStateInterface $form_state): void {
    $classes = $form_state->getValue(['settings', 'block__classes']);
    if (is_string($classes) && $classes !== '') {
      $block->setThirdPartySetting('apex_block', 'block__classes', $classes);
      return;
    }
    $block->unsetThirdPartySetting('apex_block', 'block__classes');
  }

  /**
   * Validates and normalizes the "CSS classes" value.
   *
   * CssClassValidatorInterface owns the rule: getRejectedClasses() names the
   * bad tokens for the message, and sanitize() trims and collapses spaces.
   *
   * @param array<string, mixed> $element
   *   The CSS classes element.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  public function validateCssClasses(array &$element, FormStateInterface $form_state): void {
    $value = $element['#value'] ?? '';
    if (!is_string($value)) {
      $value = '';
    }

    $invalid = $this->cssClassValidator->getRejectedClasses($value);
    if ($invalid !== []) {
      $form_state->setError($element, new TranslatableMarkup('%classes: a CSS class starts with a letter, an underscore or a hyphen, holds only letters, numbers, hyphens and underscores, and several are separated by spaces.', [
        '%classes' => implode(' ', $invalid),
      ]));
      return;
    }

    $form_state->setValueForElement($element, $this->cssClassValidator->sanitize($value));
  }

  /**
   * Inserts elements into a form array right after a given key.
   *
   * @param array<string, mixed> $elements
   *   The form elements, in order.
   * @param string $after
   *   The key to insert after.
   * @param array<string, mixed> $insert
   *   The elements to insert, in order.
   *
   * @return array<string, mixed>
   *   The elements with $insert placed after $after.
   */
  private static function insertAfter(array $elements, string $after, array $insert): array {
    $result = [];
    foreach ($elements as $key => $element) {
      $result[$key] = $element;
      if ($key === $after) {
        $result += $insert;
      }
    }
    return $result;
  }

  /**
   * Keeps core's `label_display` in step with the chosen visibility mode.
   *
   * This module replaces core's "Display title" checkbox with a three-way
   * select, but `BlockPluginTrait::submitConfigurationForm()`
   * (`BlockPluginTrait.php:232`) still writes
   * `$form_state->getValue('label_display')` on save, which is then NULL.
   * Core's schema requires `'0'` or `'visible'`, NotBlank
   * (`core/config/schema/core.data_types.schema.yml:458-466`), and block
   * preprocess blanks the label for any falsy value
   * (`core/modules/block/src/Hook/BlockHooks.php:101`). A NULL would drop the
   * title on uninstall and under any non-APEX theme.
   *
   * A validate handler is used rather than the entity builder because
   * `BlockForm::submitForm()` runs the plugin submit handler after the entity
   * builders (`BlockForm.php:336`) and would overwrite the value.
   *
   * Static because '#element_validate' callbacks are serialized with the form
   * array; a bound object would drag the hook class and its services along.
   *
   * @param array<string, mixed> $element
   *   The visibility select element being validated.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  public static function syncLabelDisplayValidate(array &$element, FormStateInterface $form_state): void {
    $mode = $element['#value'] ?? NULL;
    $map = BlockTitleVisibilityMigratorInterface::LABEL_DISPLAY_BY_VISIBILITY;

    if (!is_string($mode) || !isset($map[$mode])) {
      return;
    }

    $form_state->setValue(['settings', 'label_display'], $map[$mode]);
  }

  /**
   * Implements hook_preprocess_block().
   *
   * @param array<string, mixed> &$variables
   *   The template variables array.
   */
  #[Hook('preprocess_block')]
  public function preprocessBlock(array &$variables): void {
    $this->addCssClasses($variables);

    // Set a flag for Twig templates to check.
    $variables['block__title_visibility_enabled'] = $this->titleVisibilityMigrator->isFeatureEnabled();

    if (!$variables['block__title_visibility_enabled']) {
      return;
    }

    $id = $variables['elements']['#id'] ?? NULL;
    if (!$id) {
      return;
    }

    /** @var \Drupal\block\BlockInterface|null $block */
    $block = $this->entityTypeManager
      ->getStorage('block')
      ->load($id);

    if (!$block instanceof BlockInterface) {
      return;
    }

    // Same per-block theme check as the form alter, so non-APEX themes'
    // titles are left alone.
    if (!$this->titleVisibilityMigrator->appliesToTheme($block->getTheme())) {
      return;
    }

    $settings = $block->get('settings') ?? [];

    // The migrator owns the label_display mapping. The two APEX values are
    // third-party settings; label_display is core's own plugin setting.
    $customMode = $block->getThirdPartySetting('apex_block', 'block__title_visibility');
    $mode = $customMode ?? $this->titleVisibilityMigrator
      ->visibilityFromLabelDisplay($settings['label_display'] ?? NULL);

    // Store for use in Twig.
    $variables['configuration']['block__title_visibility'] = $mode;

    // Ensure title_attributes is always safe.
    if (!isset($variables['title_attributes']) || !($variables['title_attributes'] instanceof Attribute)) {
      $variables['title_attributes'] = new Attribute($variables['title_attributes'] ?? []);
    }

    // Ensure label is available if missing.
    if (empty($variables['label']) && empty($variables['configuration']['label'])) {
      $label = $variables['elements']['#configuration']['label'] ?? NULL;
      if (!$label && !empty($settings['label'])) {
        $label = $settings['label'];
      }

      // Clean fallback for plugin ID.
      if (!$label && !empty($variables['plugin_id'])) {
        if (str_starts_with($variables['plugin_id'], 'views_block:')) {
          $pluginParts = explode(':', $variables['plugin_id']);
          $viewParts = explode('-', $pluginParts[1] ?? '');
          if (count($viewParts) >= 2) {
            [$viewId, $displayId] = $viewParts;
            $label = ucwords(str_replace('_', ' ', $viewId)) . ' - ' . ucwords(str_replace('_', ' ', $displayId));
          }
        }
        else {
          $label = ucwords(str_replace(['_', ':'], [' ', ' '], $variables['plugin_id']));
        }
      }

      $variables['label'] = $label;
      $variables['configuration']['label'] = $label;
    }

    // Apply final visibility behavior.
    match ($mode) {
      'none' => (function () use (&$variables) {
        unset($variables['label']);
      })(),
      'visually_hidden' => $variables['title_attributes']->addClass('visually-hidden'),
      default => NULL,
    };

    // Get and validate heading tag.
    $tag = $block->getThirdPartySetting('apex_block', 'block__title_tag')
      ?? BlockTitleVisibilityMigratorInterface::DEFAULT_TAG;
    $tag = in_array(
      $tag,
      BlockTitleVisibilityMigratorInterface::ALLOWED_TAGS,
      TRUE,
    ) ? $tag : BlockTitleVisibilityMigratorInterface::DEFAULT_TAG;
    $variables['configuration']['block__title_tag'] = $tag;
  }

  /**
   * Prints the block's saved CSS classes on its outer wrapper.
   *
   * Runs for every theme. Attribute escapes the names when the wrapper
   * renders, and the block entity's cache tags are already on the render
   * array (BlockViewBuilder::buildPreRenderableBlock()), so saving the block
   * invalidates the output.
   *
   * @param array<string, mixed> &$variables
   *   The block template variables.
   */
  private function addCssClasses(array &$variables): void {
    $id = $variables['elements']['#id'] ?? NULL;
    if (!is_string($id) || $id === '') {
      return;
    }

    $block = $this->entityTypeManager->getStorage('block')->load($id);
    if (!$block instanceof BlockInterface) {
      return;
    }

    $value = $block->getThirdPartySetting('apex_block', 'block__classes');
    if (!is_string($value) || $value === '') {
      return;
    }

    // A value imported from config bypassed the form, so it is sanitized
    // again before it reaches markup.
    $classes = $this->cssClassValidator->sanitize($value);
    if ($classes === '') {
      return;
    }

    $variables['attributes']['class'] = array_merge(
      (array) ($variables['attributes']['class'] ?? []),
      explode(' ', $classes),
    );
  }

}
