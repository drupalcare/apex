<?php

declare(strict_types=1);

namespace Drupal\apex_widgets\Hook;

use Drupal\apex_widgets\Service\Paragraph\WidgetElementBuilderInterface;
use Drupal\Component\Utility\Html;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Field\FieldConfigInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Template\Attribute;
use Drupal\paragraphs\ParagraphInterface;

/**
 * Hook implementations for apex_widgets.
 *
 * Thin coordinators only; the element is built by WidgetElementBuilder.
 *
 * @package Drupal\apex_widgets\Hook
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ApexWidgetsHooks {

  /**
   * The paragraph types this module ships, each with its own template.
   */
  public const PARAGRAPH_TYPES = [
    'wg_figure_bundle',
    'wg_spec_bundle',
    'wg_compare_bundle',
    'wg_timeline_bundle',
    'wg_links_bundle',
    'wg_steps_bundle',
    'wg_tier_bundle',
    'wg_bars_bundle',
    'wg_search_bundle',
    'wg_frame_bundle',
    'wg_quote_bundle',
    'wg_dates_bundle',
  ];

  /**
   * The Paragraphs Bundles field that holds the author's extra classes.
   */
  private const CSS_CLASS_FIELD = 'pb_display_css_classes';

  /**
   * The most classes taken from one field value.
   */
  private const CSS_CLASS_MAX = 20;

  /**
   * The search form's query parameter fields, checked by wg_query_param.
   */
  private const SEARCH_PARAM_FIELDS = [
    'wg_content_search_keyword_param',
    'wg_content_search_select_param',
    'wg_content_search_chip_param',
  ];

  /**
   * Constructs the hooks.
   *
   * @param \Drupal\apex_widgets\Service\Paragraph\WidgetElementBuilderInterface $elementBuilder
   *   Builds the component element of a multi-field widget paragraph.
   */
  public function __construct(
    private readonly WidgetElementBuilderInterface $elementBuilder,
  ) {}

  /**
   * Implements hook_theme().
   *
   * Registers `paragraph__<type>` for this module's own paragraph types
   * only, so the templates in templates/ are found (the pattern
   * paragraphs_bundles uses, e.g. PbiThemeHook). A theme can still
   * override any of them.
   *
   * @return array<string, array<string, string>>
   *   The theme hooks.
   */
  #[Hook('theme')]
  public function theme(): array {
    $hooks = [];
    foreach (self::PARAGRAPH_TYPES as $type) {
      $hooks['paragraph__' . $type] = ['base hook' => 'paragraph'];
    }
    return $hooks;
  }

  /**
   * Implements hook_preprocess_HOOK() for paragraph__wg_spec_bundle.
   *
   * Scoped to this module's own theme hook, which no other theme renders.
   * Not theme-guarded on purpose: the content renders under every theme
   * (plan D5); the component's `styled` prop gates the CSS (rule 12b).
   *
   * @param array<string, mixed> $variables
   *   The template variables.
   */
  #[Hook('preprocess_paragraph__wg_spec_bundle')]
  public function preprocessSpecParagraph(array &$variables): void {
    $this->addWidget($variables);
  }

  /**
   * Implements hook_preprocess_HOOK() for paragraph__wg_compare_bundle.
   *
   * Scoped and unguarded for the same reasons as preprocessSpecParagraph().
   *
   * @param array<string, mixed> $variables
   *   The template variables.
   */
  #[Hook('preprocess_paragraph__wg_compare_bundle')]
  public function preprocessCompareParagraph(array &$variables): void {
    $this->addWidget($variables);
  }

  /**
   * Implements hook_preprocess_HOOK() for paragraph__wg_links_bundle.
   *
   * Scoped and unguarded for the same reasons as preprocessSpecParagraph().
   *
   * @param array<string, mixed> $variables
   *   The template variables.
   */
  #[Hook('preprocess_paragraph__wg_links_bundle')]
  public function preprocessLinksParagraph(array &$variables): void {
    $this->addWidget($variables);
  }

  /**
   * Implements hook_preprocess_HOOK() for paragraph__wg_steps_bundle.
   *
   * Scoped and unguarded for the same reasons as preprocessSpecParagraph().
   *
   * @param array<string, mixed> $variables
   *   The template variables.
   */
  #[Hook('preprocess_paragraph__wg_steps_bundle')]
  public function preprocessStepsParagraph(array &$variables): void {
    $this->addWidget($variables);
  }

  /**
   * Implements hook_preprocess_HOOK() for paragraph__wg_tier_bundle.
   *
   * Scoped and unguarded for the same reasons as preprocessSpecParagraph().
   *
   * @param array<string, mixed> $variables
   *   The template variables.
   */
  #[Hook('preprocess_paragraph__wg_tier_bundle')]
  public function preprocessTierParagraph(array &$variables): void {
    $this->addWidget($variables);
  }

  /**
   * Implements hook_preprocess_HOOK() for paragraph__wg_bars_bundle.
   *
   * Scoped and unguarded for the same reasons as preprocessSpecParagraph().
   *
   * @param array<string, mixed> $variables
   *   The template variables.
   */
  #[Hook('preprocess_paragraph__wg_bars_bundle')]
  public function preprocessBarsParagraph(array &$variables): void {
    $this->addWidget($variables);
  }

  /**
   * Implements hook_preprocess_HOOK() for paragraph__wg_search_bundle.
   *
   * Scoped and unguarded for the same reasons as preprocessSpecParagraph().
   *
   * @param array<string, mixed> $variables
   *   The template variables.
   */
  #[Hook('preprocess_paragraph__wg_search_bundle')]
  public function preprocessSearchParagraph(array &$variables): void {
    $this->addWidget($variables);
  }

  /**
   * Implements hook_preprocess_HOOK() for paragraph__wg_frame_bundle.
   *
   * Scoped and unguarded for the same reasons as preprocessSpecParagraph().
   *
   * @param array<string, mixed> $variables
   *   The template variables.
   */
  #[Hook('preprocess_paragraph__wg_frame_bundle')]
  public function preprocessFrameParagraph(array &$variables): void {
    $this->addWidget($variables);
  }

  /**
   * Implements hook_preprocess_HOOK() for paragraph__wg_quote_bundle.
   *
   * Scoped and unguarded for the same reasons as preprocessSpecParagraph().
   *
   * @param array<string, mixed> $variables
   *   The template variables.
   */
  #[Hook('preprocess_paragraph__wg_quote_bundle')]
  public function preprocessQuoteParagraph(array &$variables): void {
    $this->addWidget($variables);
  }

  /**
   * Implements hook_preprocess_HOOK() for paragraph__wg_dates_bundle.
   *
   * Scoped and unguarded for the same reasons as preprocessSpecParagraph().
   *
   * @param array<string, mixed> $variables
   *   The template variables.
   */
  #[Hook('preprocess_paragraph__wg_dates_bundle')]
  public function preprocessDatesParagraph(array &$variables): void {
    $this->addWidget($variables);
  }

  /**
   * Implements hook_preprocess_HOOK() for paragraph__wg_figure_bundle.
   *
   * Only adds the author's CSS classes: the figure is rendered by its field
   * formatter, not by the element builder.
   *
   * @param array<string, mixed> $variables
   *   The template variables.
   */
  #[Hook('preprocess_paragraph__wg_figure_bundle')]
  public function preprocessFigureParagraph(array &$variables): void {
    $this->addCustomClasses($variables);
  }

  /**
   * Implements hook_preprocess_HOOK() for paragraph__wg_timeline_bundle.
   *
   * Only adds the author's CSS classes, like preprocessFigureParagraph().
   *
   * @param array<string, mixed> $variables
   *   The template variables.
   */
  #[Hook('preprocess_paragraph__wg_timeline_bundle')]
  public function preprocessTimelineParagraph(array &$variables): void {
    $this->addCustomClasses($variables);
  }

  /**
   * Implements hook_entity_bundle_field_info_alter().
   *
   * Puts the search form's save-time checks on its configurable fields: the
   * action must be an internal page (wg_search_action) and every parameter
   * name a safe query key (wg_query_param). Field config cannot carry a
   * constraint in YAML, so this is where it is attached; it runs for every
   * writer (form, REST, JSON:API, migration).
   *
   * @param array<string, \Drupal\Core\Field\FieldDefinitionInterface> $fields
   *   The bundle's field definitions.
   * @param \Drupal\Core\Entity\EntityTypeInterface $entityType
   *   The entity type.
   * @param string $bundle
   *   The bundle.
   */
  #[Hook('entity_bundle_field_info_alter')]
  public function entityBundleFieldInfoAlter(array &$fields, EntityTypeInterface $entityType, string $bundle): void {
    if ($entityType->id() !== 'paragraph' || $bundle !== 'wg_search_bundle') {
      return;
    }
    $action = $fields['wg_content_search_action'] ?? NULL;
    if ($action instanceof FieldConfigInterface) {
      $action->addConstraint('wg_search_action', []);
    }
    foreach (self::SEARCH_PARAM_FIELDS as $name) {
      $param = $fields[$name] ?? NULL;
      if ($param instanceof FieldConfigInterface) {
        $param->addConstraint('wg_query_param', []);
      }
    }
  }

  /**
   * Puts the paragraph's component element in `wg_widget`.
   *
   * A render element, not props: printing it in the template bubbles its
   * cache metadata and the library the component attaches.
   *
   * @param array<string, mixed> $variables
   *   The template variables.
   */
  private function addWidget(array &$variables): void {
    $this->addCustomClasses($variables);
    $paragraph = $variables['paragraph'] ?? NULL;
    $variables['wg_widget'] = $paragraph instanceof ParagraphInterface
      ? $this->elementBuilder->build($paragraph)
      : [];
  }

  /**
   * Adds the author's `pb_display_css_classes` to the paragraph's wrapper.
   *
   * Paragraphs Bundles prints this field only on the bundles it owns, so a
   * widget type that carries the field needs this. Each class is a token of
   * letters, numbers, dashes and underscores; anything else is dropped, not
   * rewritten. The classes are added to the existing ones, never replacing
   * them. The value is paragraph field data, so the paragraph's own cache
   * tags already cover it.
   *
   * @param array<string, mixed> $variables
   *   The template variables.
   */
  private function addCustomClasses(array &$variables): void {
    $paragraph = $variables['paragraph'] ?? NULL;
    if (!$paragraph instanceof ParagraphInterface || !$paragraph->hasField(self::CSS_CLASS_FIELD)) {
      return;
    }
    $value = $paragraph->get(self::CSS_CLASS_FIELD)->value;
    if (!is_string($value) || trim($value) === '') {
      return;
    }
    $classes = [];
    foreach (preg_split('/\s+/', trim($value)) ?: [] as $token) {
      if (preg_match('/^[A-Za-z0-9_-]+$/', $token) === 1) {
        $classes[] = Html::cleanCssIdentifier($token);
      }
    }
    $classes = array_slice(array_values(array_unique($classes)), 0, self::CSS_CLASS_MAX);
    if ($classes === []) {
      return;
    }
    $attributes = $variables['attributes'] ?? NULL;
    if ($attributes instanceof Attribute) {
      $attributes->addClass($classes);
      return;
    }
    $attributes = is_array($attributes) ? $attributes : [];
    $existing = $attributes['class'] ?? [];
    $attributes['class'] = array_merge(is_array($existing) ? $existing : (array) $existing, $classes);
    $variables['attributes'] = $attributes;
  }

}
