<?php

declare(strict_types=1);

namespace Drupal\apex_table\Hook;

use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex_table\Render\ContentTableWrapper;
use Drupal\apex_table\Service\Table\TableStyleBuilderInterface;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\apex\Service\Css\ApexInlineCssInjectorInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;

/**
 * Hook implementations for apex_table module.
 *
 * Adds configurable style classes to tables based on context:
 *   - System tables: via preprocess_table.
 *   - Views tables: via preprocess_views_view_table.
 *   - Content tables: via preprocess_field on text field types.
 *
 * Libraries are lazy-loaded via preprocess hooks (only when tables exist
 * on the page) with weight 900 (set by library_info_alter) to override
 * theme CSS without !important.
 *
 * @package Drupal\apex_table\Hook
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ApexTableHooks {

  use StringTranslationTrait;

  /**
   * Libraries that should receive weight 900 for theme CSS override.
   *
   * @var string[]
   */
  private const FEATURE_LIBRARIES = ['global', 'system', 'content'];

  /**
   * Text field types that can contain raw HTML tables.
   *
   * @var string[]
   */
  private const TEXT_FIELD_TYPES = [
    'text_with_summary',
    'text_long',
    'text',
  ];

  /**
   * Constructs ApexTableHooks.
   *
   * @param \Drupal\apex_table\Service\Table\TableStyleBuilderInterface $styleBuilder
   *   The table style builder service.
   * @param \Drupal\apex\Service\ThemeDetectionServiceInterface $themeDetection
   *   The theme detection service.
   * @param \Drupal\apex\Service\Css\ApexInlineCssInjectorInterface $inlineCssInjector
   *   The inline CSS injector service.
   */
  public function __construct(
    private readonly TableStyleBuilderInterface $styleBuilder,
    private readonly ThemeDetectionServiceInterface $themeDetection,
    private readonly ApexInlineCssInjectorInterface $inlineCssInjector,
  ) {}

  /**
   * Implements hook_library_info_alter().
   *
   * Sets weight 900 on feature libraries so they override theme CSS
   * without needing !important declarations.
   *
   * @param array<string, array<string, mixed>> &$libraries
   *   The library definitions array.
   * @param string $extension
   *   The extension name (module or theme).
   */
  #[Hook('library_info_alter')]
  public function libraryInfoAlter(array &$libraries, string $extension): void {
    if ($extension !== 'apex_table') {
      return;
    }

    foreach (self::FEATURE_LIBRARIES as $libraryName) {
      if (!isset($libraries[$libraryName])) {
        continue;
      }

      foreach (['base', 'layout', 'component', 'state', 'theme'] as $category) {
        if (!isset($libraries[$libraryName]['css'][$category])) {
          continue;
        }

        foreach ($libraries[$libraryName]['css'][$category] as $file => $options) {
          unset($libraries[$libraryName]['css'][$category][$file]);
          $libraries[$libraryName]['css']['theme'][$file] = is_array($options)
            ? array_merge(array_diff_key($options, ['weight' => TRUE]), ['apex_weight' => 900])
            : ['apex_weight' => 900];
        }

        if (empty($libraries[$libraryName]['css'][$category])) {
          unset($libraries[$libraryName]['css'][$category]);
        }
      }
    }
  }

  /**
   * Attaches table libraries and CSS variables to a render context.
   *
   * Called from each preprocess hook so libraries load only when tables
   * exist on the page (lazy loading), instead of on every page globally.
   * Drupal deduplicates both libraries and html_head items by key.
   *
   * @param array<string, mixed> $variables
   *   The preprocess variables array (supports #attached and #cache).
   * @param string $themeName
   *   The active APEX theme machine name.
   * @param string $context
   *   The table context (system, views, or content).
   *
   * @param-out array<mixed> $variables
   */
  private function attachTableLibraries(array &$variables, string $themeName, string $context): void {
    // Base table library — shared by all table contexts.
    $variables['#attached']['library'][] = 'apex_table/global';

    // Colors are per context: content tables carry .apex-table-content on a
    // wrapper and never .apex-table. buildCssVariables() resolves each color
    // to the context's value or the global one.
    $cssVars = $this->styleBuilder->buildCssVariables($themeName, $context);
    if ($cssVars !== '') {
      $this->inlineCssInjector->inject($variables, $cssVars, 'apex_table', $context, 'components');
    }

    // Override style sheets carry the context's own rules, so they load
    // only when that override is switched on.
    if ($context !== TableStyleBuilderInterface::CONTEXT_VIEWS
      && $this->styleBuilder->isOverrideEnabled($themeName, $context)) {
      $variables['#attached']['library'][] = 'apex_table/' . $context;
    }

    // Cache metadata for theme settings invalidation.
    $cacheMetadata = new CacheableMetadata();
    $cacheMetadata->addCacheTags(['config:' . $themeName . '.settings']);
    $cacheMetadata->addCacheContexts(['theme']);
    CacheableMetadata::createFromRenderArray($variables)
      ->merge($cacheMetadata)
      ->applyTo($variables);
  }

  /**
   * Implements hook_preprocess_table().
   *
   * Adds .apex-table and .apex-table-system classes to system tables.
   *
   * @param array<string, mixed> $variables
   *   The preprocess variables.
   *
   * @param-out array<mixed> $variables
   */
  #[Hook('preprocess_table')]
  public function preprocessTable(array &$variables): void {
    // A module hook runs for every theme; isApexTheme() walks the full
    // ancestor chain, so sub-themes count and Gin/Claro are skipped.
    if (!$this->themeDetection->isApexTheme()) {
      return;
    }

    // Tells the templates the module is present so the theme's fallback
    // style sheet stands down (table.html.twig:45,
    // views-view-table.html.twig:38). The page-level `apex_modules` map cannot
    // supply it: `table` is a separate theme hook with its own $variables.
    $variables['apex_modules']['apex_table'] = TRUE;

    $themeName = $this->themeDetection->getActiveThemeName();
    $classes = $this->styleBuilder->buildClasses(
      $themeName,
      TableStyleBuilderInterface::CONTEXT_SYSTEM,
    );

    $variables['attributes']['class'] = array_merge(
      $variables['attributes']['class'] ?? [],
      $classes,
    );

    $variables['apex_table_responsive'] = $this->styleBuilder->isResponsive(
      $themeName,
      TableStyleBuilderInterface::CONTEXT_SYSTEM,
    );

    $this->attachTableLibraries($variables, $themeName, TableStyleBuilderInterface::CONTEXT_SYSTEM);
  }

  /**
   * Implements hook_preprocess_views_view_table().
   *
   * Adds .apex-table and .apex-table-views classes to Views tables.
   *
   * @param array<string, mixed> $variables
   *   The preprocess variables.
   *
   * @param-out array<mixed> $variables
   */
  #[Hook('preprocess_views_view_table')]
  public function preprocessViewsViewTable(array &$variables): void {
    // A module hook runs for every theme; isApexTheme() walks the full
    // ancestor chain, so sub-themes count and Gin/Claro are skipped.
    if (!$this->themeDetection->isApexTheme()) {
      return;
    }

    // Tells the templates the module is present so the theme's fallback
    // style sheet stands down (table.html.twig:45,
    // views-view-table.html.twig:38). The page-level `apex_modules` map cannot
    // supply it: `table` is a separate theme hook with its own $variables.
    $variables['apex_modules']['apex_table'] = TRUE;

    $themeName = $this->themeDetection->getActiveThemeName();
    $classes = $this->styleBuilder->buildClasses(
      $themeName,
      TableStyleBuilderInterface::CONTEXT_VIEWS,
    );

    $variables['attributes']['class'] = array_merge(
      $variables['attributes']['class'] ?? [],
      $classes,
    );

    // Read by views-view-table.html.twig:42.
    $variables['apex_table_responsive'] = $this->styleBuilder->isResponsive(
      $themeName,
      TableStyleBuilderInterface::CONTEXT_VIEWS,
    );

    $this->attachTableLibraries($variables, $themeName, TableStyleBuilderInterface::CONTEXT_VIEWS);
  }

  /**
   * Implements hook_preprocess_field().
   *
   * Adds .apex-table-content class to text field wrappers that contain
   * raw HTML tables from CKEditor content. Only applied when a <table>
   * tag is detected in the field value to avoid unnecessary classes.
   *
   * @param array<string, mixed> $variables
   *   The preprocess variables.
   *
   * @param-out array<mixed> $variables
   */
  #[Hook('preprocess_field')]
  public function preprocessField(array &$variables): void {
    // A module hook runs for every theme.
    if (!$this->themeDetection->isApexTheme()) {
      return;
    }

    $fieldType = $variables['field_type'] ?? '';
    if (!in_array($fieldType, self::TEXT_FIELD_TYPES, TRUE)) {
      return;
    }

    $themeName = $this->themeDetection->getActiveThemeName();
    if (!$this->fieldContainsTable($variables)) {
      return;
    }

    $classes = $this->styleBuilder->buildClasses(
      $themeName,
      TableStyleBuilderInterface::CONTEXT_CONTENT,
    );

    $existingClasses = $variables['attributes']['class'] ?? [];
    $variables['attributes']['class'] = array_merge($existingClasses, $classes);

    // "Responsive horizontal scroll" covers typed tables too: each one gets
    // the wrapper the table template prints (ContentTableWrapper). The
    // setting's cache tag is added by ::attachTableLibraries() below.
    if ($this->styleBuilder->isResponsive($themeName, TableStyleBuilderInterface::CONTEXT_CONTENT)) {
      foreach (array_keys($variables['items'] ?? []) as $delta) {
        $variables['items'][$delta]['content']['#post_render'][] = [ContentTableWrapper::class, 'postRender'];
      }
    }

    $this->attachTableLibraries($variables, $themeName, TableStyleBuilderInterface::CONTEXT_CONTENT);
  }

  /**
   * Implements hook_field_widget_complete_form_alter().
   *
   * Makes a text field's editor a content-table scope, so a table being
   * edited looks as it will on the page. On the page the field wrapper
   * carries the content classes (::preprocessField()); in the editor there
   * is no field wrapper, so the widget's wrapper carries the same classes
   * plus TableStyleBuilderInterface::EDITOR_CLASS, and the same libraries
   * and colors are attached. Every text widget gets it, not only one that
   * already holds a table: an author can insert one while editing.
   * CKEditor's own table rules are canceled in the editor by apex_form
   * (css/components/apex-form-ckeditor5-content.css), so these apply.
   *
   * @param array<string, mixed> $field_widget_complete_form
   *   The field widget form element.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   * @param array<string, mixed> $context
   *   The widget context; `items` is the field item list.
   *
   * @param-out array<mixed> $field_widget_complete_form
   */
  #[Hook('field_widget_complete_form_alter')]
  public function fieldWidgetCompleteFormAlter(array &$field_widget_complete_form, FormStateInterface $form_state, array $context): void {
    // A module hook runs for every theme; admin themes keep core's editor.
    if (!$this->themeDetection->isApexTheme()) {
      return;
    }
    $items = $context['items'] ?? NULL;
    if (!$items instanceof FieldItemListInterface
      || !in_array($items->getFieldDefinition()->getType(), self::TEXT_FIELD_TYPES, TRUE)) {
      return;
    }

    $themeName = $this->themeDetection->getActiveThemeName();
    $classes = $this->styleBuilder->buildClasses($themeName, TableStyleBuilderInterface::CONTEXT_CONTENT);
    $classes[] = TableStyleBuilderInterface::EDITOR_CLASS;
    $field_widget_complete_form['#attributes']['class'] = array_merge(
      $field_widget_complete_form['#attributes']['class'] ?? [],
      $classes,
    );

    $this->attachTableLibraries($field_widget_complete_form, $themeName, TableStyleBuilderInterface::CONTEXT_CONTENT);
  }

  /**
   * Implements hook_help().
   *
   * @param string $route_name
   *   The route name of the help page.
   * @param \Drupal\Core\Routing\RouteMatchInterface $route_match
   *   The current route match.
   *
   * @return array<string, mixed>|string
   *   The help render array, or an empty string for any other route.
   */
  #[Hook('help')]
  public function help(
    string $route_name,
    RouteMatchInterface $route_match,
  ): array|string {
    if ($route_name !== 'help.page.apex_table') {
      return '';
    }

    // A render array, so no markup is concatenated onto translated strings.
    return [
      'summary' => [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#value' => $this->t('Provides configurable table styles for the APEX theme with separate settings for Views, content, and system tables. Configure under Appearance &rarr; Settings.'),
      ],
      'features' => [
        '#type' => 'html_tag',
        '#tag' => 'ul',
        'styles' => [
          '#type' => 'html_tag',
          '#tag' => 'li',
          '#value' => $this->t('Striped rows, bordered cells, hover highlights, and compact mode'),
        ],
        'responsive' => [
          '#type' => 'html_tag',
          '#tag' => 'li',
          '#value' => $this->t('Responsive wrapper for horizontal scrolling on small screens'),
        ],
        'overrides' => [
          '#type' => 'html_tag',
          '#tag' => 'li',
          '#value' => $this->t('Independent style overrides for system tables and CKEditor content tables'),
        ],
        'variables' => [
          '#type' => 'html_tag',
          '#tag' => 'li',
          '#value' => $this->t('CSS variables injected per context for design-token consistency'),
        ],
      ],
    ];
  }

  /**
   * Checks whether any field item contains a <table> tag.
   *
   * Uses the FieldItemList API to access raw stored values, which is
   * formatter-independent and the standard Drupal way to inspect field data.
   *
   * @param array<string, mixed> $variables
   *   The preprocess variables from hook_preprocess_field.
   *
   * @return bool
   *   TRUE if at least one item contains a table.
   */
  private function fieldContainsTable(array $variables): bool {
    /** @var \Drupal\Core\Field\FieldItemListInterface<\Drupal\Core\Field\FieldItemInterface>|null $items */
    $items = $variables['element']['#items'] ?? NULL;
    if ($items === NULL) {
      return FALSE;
    }

    foreach ($items as $item) {
      $value = (string) ($item->value ?? '');
      if (str_contains($value, '<table')) {
        return TRUE;
      }
    }

    return FALSE;
  }

}
