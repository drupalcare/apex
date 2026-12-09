<?php

declare(strict_types=1);

namespace Drupal\apex_form\Hook;

use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex_form\ApexFormDefaults;
use Drupal\apex_form\Service\Form\FieldDisplayClassBuilderInterface;
use Drupal\apex_form\Service\Form\FormClassBuilderInterface;
use Drupal\apex_form\Service\Form\FormElementsFormBuilderInterface;
use Drupal\apex_form\Service\Form\MessageColorAnalyzerInterface;
use Drupal\apex_form\Service\Form\RegionFilterBuilderInterface;
use Drupal\comment\CommentInterface;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Entity\EntityFormInterface;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Render\Element;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\apex\Service\Css\ApexInlineCssInjectorInterface;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\StringTranslation\TranslationInterface;

/**
 * Hook implementations for apex_form module.
 *
 * This class uses Drupal 11.1+ OOP hooks with autowired dependency injection.
 * Classes in src/Hook/ are auto-discovered - no service registration needed.
 *
 * Handles:
 * - Form element styling via CSS custom properties (page attachments).
 * - Message color CSS variable injection (page attachments).
 * - Views exposed form styling and field detection.
 * - Comment form label customization.
 * - Field display layout (label/items positioning) via preprocess.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class ApexFormHooks {

  use StringTranslationTrait;

  /**
   * The CKEditor 5 build every apex_form plugin registers under.
   *
   * Plugin names in apex_form.ckeditor5.yml are `{build}.{Class}`; the
   * classes register on `CKEditor5.apexForm`.
   */
  public const CKEDITOR5_BUILD = 'apexForm';

  /**
   * Constructs ApexFormHooks.
   *
   * @param \Drupal\apex\Service\ThemeDetectionServiceInterface $themeDetection
   *   The theme detection service.
   * @param \Drupal\apex_form\Service\Form\FormClassBuilderInterface $classBuilder
   *   The form class builder service.
   * @param \Drupal\apex_form\Service\Form\FieldDisplayClassBuilderInterface $fieldDisplayClassBuilder
   *   The field display class builder service.
   * @param \Drupal\apex_form\Service\Form\FormElementsFormBuilderInterface $formElementsBuilder
   *   The form elements form builder service.
   * @param \Drupal\apex_form\Service\Form\MessageColorAnalyzerInterface $messageColorAnalyzer
   *   The message color analyzer service.
   * @param \Drupal\apex\Service\Css\ApexInlineCssInjectorInterface $inlineCssInjector
   *   The inline CSS injector service.
   * @param \Drupal\Core\StringTranslation\TranslationInterface $stringTranslation
   *   The string translation service.
   * @param \Drupal\Core\Extension\ThemeSettingsProvider $themeSettingsProvider
   *   The theme settings provider.
   * @param \Drupal\apex_form\Service\Form\RegionFilterBuilderInterface $regionFilterBuilder
   *   Builds the "Filter links" box for the side navigation regions.
   */
  public function __construct(
    private readonly ThemeDetectionServiceInterface $themeDetection,
    private readonly FormClassBuilderInterface $classBuilder,
    private readonly FieldDisplayClassBuilderInterface $fieldDisplayClassBuilder,
    private readonly FormElementsFormBuilderInterface $formElementsBuilder,
    private readonly MessageColorAnalyzerInterface $messageColorAnalyzer,
    private readonly ApexInlineCssInjectorInterface $inlineCssInjector,
    TranslationInterface $stringTranslation,
    private readonly ThemeSettingsProvider $themeSettingsProvider,
    private readonly RegionFilterBuilderInterface $regionFilterBuilder,
  ) {
    $this->stringTranslation = $stringTranslation;
  }

  /**
   * Implements hook_library_info_alter().
   *
   * Makes `core/ckeditor5` depend on `apex_form/ckeditor5`, so the region
   * palette for CKEditor 5 loads exactly where an editor renders and nowhere
   * else. Only under an APEX theme (rule 12b): library definitions are cached
   * per active theme (LibraryDiscoveryCollector::getCid(),
   * core/lib/Drupal/Core/Asset/LibraryDiscoveryCollector.php:56), so this
   * check holds for the theme whose definitions are being built, and an admin
   * theme's CKEditor never receives the library.
   *
   * Also makes paragraphs_bundles/paragraphs-bundles depend on
   * `apex_form/pb-button-revert` under an APEX theme, when that library
   * exists, so a button inside a PB paragraph takes the theme's colors back
   * from PB's un-layered CSS.
   *
   * @param array<string, array<string, mixed>> $libraries
   *   The library definitions of one extension, passed by reference.
   * @param string $extension
   *   The extension the definitions belong to.
   *
   * @param-out array<mixed> $libraries
   */
  #[Hook('library_info_alter')]
  public function libraryInfoAlter(array &$libraries, string $extension): void {
    // Core precedent: ToolbarThemeHooks::libraryInfoAlter() branches on the
    // extension it alters.
    if ($extension === 'paragraphs_bundles' && isset($libraries['paragraphs-bundles'])) {
      if ($this->themeDetection->isApexTheme()) {
        $libraries['paragraphs-bundles']['dependencies'][] = 'apex_form/pb-button-revert';
      }
      return;
    }
    if ($extension !== 'core' || !isset($libraries['ckeditor5'])) {
      return;
    }
    if (!$this->themeDetection->isApexTheme()) {
      return;
    }

    $libraries['ckeditor5']['dependencies'][] = 'apex_form/ckeditor5';
  }

  /**
   * Implements hook_editor_js_settings_alter().
   *
   * The accessibility helper (apex_form.ckeditor5.yml) is an always-on
   * CKEditor 5 plugin, so core enables it on every CKEditor 5 format
   * (CKEditor5PluginManager::getEnabledDefinitions()). It belongs to APEX
   * pages only (owner, 2026-10-06: front end only; rule 12b), so under any
   * other theme every apex_form plugin is taken out of each editor's plugin
   * list here, after core built the settings (EditorManager::getAttachments()).
   * The library still loads with the editor and only defines the class.
   *
   * The settings reach the page through the form's attachments, which are
   * render-cached per theme: `theme` is one of the renderer's required cache
   * contexts.
   *
   * @param array<string, mixed> $settings
   *   The drupalSettings for every editor on the page, passed by reference.
   *
   * @param-out array<string, mixed> $settings
   */
  #[Hook('editor_js_settings_alter')]
  public function editorJsSettingsAlter(array &$settings): void {
    if ($this->themeDetection->isApexTheme()) {
      return;
    }
    if (!isset($settings['editor']) || !is_array($settings['editor'])
      || !isset($settings['editor']['formats']) || !is_array($settings['editor']['formats'])) {
      return;
    }

    $prefix = self::CKEDITOR5_BUILD . '.';
    foreach ($settings['editor']['formats'] as $formatId => $format) {
      if (!is_array($format) || ($format['editor'] ?? NULL) !== 'ckeditor5') {
        continue;
      }
      $plugins = $format['editorSettings']['plugins'] ?? NULL;
      if (!is_array($plugins)) {
        continue;
      }
      $settings['editor']['formats'][$formatId]['editorSettings']['plugins'] = array_values(array_filter(
        $plugins,
        static fn (mixed $plugin): bool => !is_string($plugin) || !str_starts_with($plugin, $prefix),
      ));
    }
  }

  /**
   * Implements hook_preprocess_page().
   *
   * Puts the "Filter links" box first in each side navigation region that
   * has it switched on. Only a region that already holds blocks gets one: a
   * box alone must not turn an empty sidebar into a visible column. The box
   * carries its own library and the theme settings cache tag.
   *
   * @param array<string, mixed> $variables
   *   The page template variables.
   */
  #[Hook('preprocess_page')]
  public function preprocessPage(array &$variables): void {
    if (!$this->themeDetection->isApexTheme()) {
      return;
    }
    $themeName = $this->themeDetection->getActiveThemeName();

    foreach (array_keys(ApexFormDefaults::FILTER_REGIONS) as $region) {
      if (!$this->regionFilterBuilder->isOn($region, $themeName)) {
        continue;
      }
      $content = $variables['page'][$region] ?? NULL;
      if (!is_array($content) || Element::children($content) === []) {
        continue;
      }
      // First in array order: the region's blocks arrive already sorted
      // (#sorted), so a #weight alone would leave the box after them.
      $variables['page'][$region] = ['apex_form_filter' => $this->regionFilterBuilder->build($region, $themeName)] + $content;
    }
    // No cache metadata here: preprocess variables do not bubble. Every APEX
    // page already carries config:THEME.settings from pageAttachments(), so
    // switching a box on or off invalidates the cached pages.
  }

  /**
   * Implements hook_page_attachments().
   *
   * Overrides the theme's form custom properties (--apex-form-border-width,
   * -border-style, -radius, -padding-x, -padding-y) via a <style> tag. With
   * auto mode on, nothing is injected and the theme's fluid tokens apply.
   *
   * @param array<string, mixed> &$attachments
   *   The page attachments array.
   *
   * @param-out array<mixed> $attachments
   */
  #[Hook('page_attachments')]
  public function pageAttachments(array &$attachments): void {
    if (!$this->themeDetection->isApexTheme()) {
      return;
    }

    $themeName = $this->themeDetection->getActiveThemeName();

    // Attach form element styles (inputs, checkboxes, buttons, etc.).
    $attachments['#attached']['library'][] = 'apex_form/form-elements';

    // Float labels: CSS + behavior, attached only when switched on.
    if ($this->formElementsBuilder->isFloatLabelOn($themeName)) {
      $attachments['#attached']['library'][] = 'apex_form/float-label';
    }

    // When auto is ON, skip injection — theme defaults (fluid tokens) apply.
    if (!$this->formElementsBuilder->isAutoOn($themeName)) {
      $values = $this->formElementsBuilder->resolveValues($themeName);

      // Only variable values on .apex-page; apex-base.css applies them.
      $css = '.apex-page{'
        . '--apex-form-border-width:' . $values['border_width'] . ';'
        . '--apex-form-border-style:' . $values['border_style'] . ';'
        . '--apex-form-radius:' . $values['border_radius'] . ';'
        . '--apex-form-padding-x:' . $values['padding_x'] . ';'
        . '--apex-form-padding-y:' . $values['padding_y']
        . '}';

      // Inject as <style> tag in <head>.
      // Values come from theme settings (admin-only inputs) — safe for
      // injection.
      $this->inlineCssInjector->inject($attachments, $css, 'apex_form', 'elements', 'components');
    }

    // Message color CSS variables — always injected (not gated by auto mode).
    //
    // Layered: the theme's default in apex-variables.css opens `@layer apex.tokens`,
    // and `apex.components` outranks it, so a stored setting still wins
    // without leaving the ladder. An un-layered block would beat every
    // layered rule.
    $messageCss = $this->messageColorAnalyzer->buildCss($themeName);
    if ($messageCss !== '') {
      $this->inlineCssInjector->inject($attachments, $messageCss, 'apex_form', 'msg-colors', 'components');
    }

    // Cache metadata for proper invalidation when theme settings change.
    $cacheMetadata = new CacheableMetadata();
    $cacheMetadata->addCacheTags(['config:' . $themeName . '.settings']);
    $cacheMetadata->addCacheContexts(['theme']);
    CacheableMetadata::createFromRenderArray($attachments)
      ->merge($cacheMetadata)
      ->applyTo($attachments);
  }

  /**
   * Implements hook_preprocess_status_messages().
   *
   * Passes variables only; it attaches nothing (APEX protocol: libraries
   * are lazy-loaded in Twig where the content exists).
   * - apex_msg_design_library: exactly one message design library
   *   (form__msg_design_value, default ApexFormDefaults::MSG_DESIGN).
   * - apex_msg_dark_library: the Dark add-on, set only when
   *   form__msg_dark_on is on.
   * status-messages.html.twig attaches them next to the shared base
   * `apex_theme/messages`, only when messages exist. The variables exist
   * only when this module runs, which is the template's module check.
   * Toasts carry the same classes, so they take the design too.
   *
   * @param array<string, mixed> $variables
   *   The preprocess variables.
   *
   * @param-out array<mixed> $variables
   */
  #[Hook('preprocess_status_messages')]
  public function preprocessStatusMessages(array &$variables): void {
    if (!$this->themeDetection->isApexTheme()) {
      return;
    }

    $themeName = $this->themeDetection->getActiveThemeName();

    // The choice depends on this theme's settings, whether or not a message
    // renders this time.
    $cacheMetadata = new CacheableMetadata();
    $cacheMetadata->addCacheTags(['config:' . $themeName . '.settings']);
    $cacheMetadata->addCacheContexts(['theme']);
    CacheableMetadata::createFromRenderArray($variables)
      ->merge($cacheMetadata)
      ->applyTo($variables);

    if (empty($variables['message_list'])) {
      return;
    }

    $variables['apex_msg_design_library'] = ApexFormDefaults::messageDesignLibrary(
      $this->themeSettingsProvider->getSetting('form__msg_design_value', $themeName)
    );

    if ((bool) $this->themeSettingsProvider->getSetting('form__msg_dark_on', $themeName)) {
      $variables['apex_msg_dark_library'] = ApexFormDefaults::MSG_DARK_LIBRARY;
    }
  }

  /**
   * Implements hook_form_FORM_ID_alter() for comment_form.
   *
   * Customizes comment form submit button labels.
   *
   * @param array<string, mixed> &$form
   *   The form render array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The current form state.
   * @param string $form_id
   *   The form ID.
   */
  #[Hook('form_comment_form_alter')]
  public function formCommentFormAlter(array &$form, FormStateInterface $form_state, string $form_id): void {
    if (!$this->themeDetection->isApexTheme()) {
      return;
    }

    $formObject = $form_state->getFormObject();
    if (!$formObject instanceof EntityFormInterface) {
      return;
    }

    $comment = $formObject->getEntity();

    if ($comment instanceof CommentInterface) {
      $form['actions']['submit']['#value'] = $comment->hasParentComment()
        ? $this->t('Reply to comment')
        : $this->t('Post comment');
    }
  }

  /**
   * Implements hook_form_FORM_ID_alter() for views_exposed_form.
   *
   * Adds APEX styling classes to Views exposed forms based on field types.
   *
   * @param array<string, mixed> &$form
   *   The form render array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The current form state.
   * @param string $form_id
   *   The form ID.
   *
   * @param-out array<mixed> $form
   */
  #[Hook('form_views_exposed_form_alter')]
  public function formViewsExposedFormAlter(array &$form, FormStateInterface $form_state, string $form_id): void {
    if (!$this->themeDetection->isApexTheme()) {
      return;
    }

    // Add inline form class.
    $form['#attributes']['class'][] = 'form--inline';

    // Use the class builder service to apply classes to containers.
    $this->classBuilder->applyClassesToContainers($form);

    // Attach the views exposed form library.
    $form['#attached']['library'][] = 'apex_form/views-exposed';
  }

  /**
   * Implements hook_preprocess_field().
   *
   * Applies field display classes for the 8 label-position x items-direction
   * combinations. Inline field types come from the theme setting
   * form__inline_field_types_list. The library is attached in
   * field.html.twig via the apex_modules flag, not here.
   *
   * @param array<string, mixed> &$variables
   *   The template variables array.
   */
  #[Hook('preprocess_field')]
  public function preprocessField(array &$variables): void {
    if (!$this->themeDetection->isApexTheme()) {
      return;
    }

    // Skip comment fields: apex_comment owns their template.
    $fieldType = $variables['field_type'] ?? '';
    if ($fieldType === 'comment') {
      return;
    }

    // Ensure class array exists.
    if (!isset($variables['attributes']['class'])) {
      $variables['attributes']['class'] = [];
    }

    // Always add the base APEX field class for consistent styling.
    if (!in_array(FieldDisplayClassBuilderInterface::CLASS_PREFIX, $variables['attributes']['class'], TRUE)) {
      $variables['attributes']['class'][] = FieldDisplayClassBuilderInterface::CLASS_PREFIX;
    }

    // Determine the label position from Drupal's standard variable.
    $labelPosition = $variables['label_display'] ?? FieldDisplayClassBuilderInterface::LABEL_ABOVE;

    // Determine items direction from theme setting + field type.
    $isMultiple = $variables['multiple'] ?? FALSE;
    $itemsDirection = FieldDisplayClassBuilderInterface::ITEMS_STACKED;

    if ($isMultiple && $fieldType !== '') {
      $themeName = $this->themeDetection->getActiveThemeName();
      $inlineTypes = $this->themeSettingsProvider
        ->getSetting('form__inline_field_types_list', $themeName);
      if (is_array($inlineTypes) && in_array($fieldType, $inlineTypes, TRUE)) {
        $itemsDirection = FieldDisplayClassBuilderInterface::ITEMS_INLINE;
      }
    }

    // Add field type classification classes (numeric, datetime, media, etc.).
    foreach ($this->fieldDisplayClassBuilder->getFieldTypeClasses($fieldType) as $typeClass) {
      $variables['attributes']['class'][] = $typeClass;
    }

    // Build and apply classes with deduplication.
    $classes = $this->fieldDisplayClassBuilder->buildClasses(
      $labelPosition,
      $itemsDirection,
    );

    foreach ($classes as $class) {
      if (!in_array($class, $variables['attributes']['class'], TRUE)) {
        $variables['attributes']['class'][] = $class;
      }
    }

    // Pass module availability flag for template lazy loading.
    $variables['apex_modules']['apex_form'] = TRUE;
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
    if ($route_name === 'help.page.apex_form') {
      return '<p>' . $this->t('Form styling and message colors for the APEX theme. Configures form element appearance and message region colors. Configure under Appearance → Settings → Global → Form Elements and Interface Behavior.')->render() . '</p>'
        . '<p>' . $this->t('It also adds an optional "Filter links" box to the off-canvas navigation and the two sidebars, which narrows the region to the links that match what is typed. Switch it on per region: Off-Canvas Navigation → Region Configuration, and Main Container → Layout for the sidebars.')->render() . '</p>';
    }
    return '';
  }

}
