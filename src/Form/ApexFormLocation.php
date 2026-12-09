<?php

declare(strict_types=1);

// phpcs:disable Drupal.NamingConventions.ValidEnumCase -- Case names mirror YAML config path segments.

namespace Drupal\apex\Form;

use Drupal\Component\Utility\Html;

/**
 * Defines form locations for APEX theme settings.
 *
 * This enum provides type-safe form paths to prevent path mismatch errors.
 * Sub-modules MUST use these locations instead of hardcoding paths.
 *
 * Usage in event subscribers:
 * @code
 * $form = $event->getForm();
 * $location = ApexFormLocation::GLOBAL_LAYOUT_DIMENSIONS;
 * if ($location->exists($form)) {
 *   $location->addField($form, 'my_field', $fieldDefinition);
 * }
 * @endcode
 *
 * @package Drupal\apex\Form
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
enum ApexFormLocation: string {

  // Global Settings tabs.
  case GLOBAL_LAYOUT_DIMENSIONS = 'apex_settings.global.layout_dimensions';
  case GLOBAL_BRANDING = 'apex_settings.global.branding';
  case GLOBAL_TYPOGRAPHY_CONTENT = 'apex_settings.global.typography_content';
  case GLOBAL_BLOCK_VISIBILITY = 'apex_settings.global.block_visibility';
  case GLOBAL_FORM_ELEMENTS = 'apex_settings.global.form_elements';
  case GLOBAL_INTERFACE_BEHAVIOR = 'apex_settings.global.interface_behavior';
  case GLOBAL_ACCESSIBILITY = 'apex_settings.global.accessibility';
  case GLOBAL_TABS = 'apex_settings.global.system_tabs';
  case GLOBAL_LIVE_COLORS = 'apex_settings.global.live_colors';

  // Back to Top (top-level accordion with vertical tabs).
  case BACK_TO_TOP = 'apex_settings.back_to_top';
  case BACK_TO_TOP_POSITION = 'apex_settings.back_to_top.position';
  case BACK_TO_TOP_APPEARANCE = 'apex_settings.back_to_top.appearance';
  case BACK_TO_TOP_BEHAVIOR = 'apex_settings.back_to_top.behavior';
  case BACK_TO_TOP_COLORS = 'apex_settings.back_to_top.colors';

  // Loading & Transitions (top-level accordion with vertical tabs).
  //
  // The array key stays 'preloader' deliberately: renaming it would move
  // every derived pane id ('edit-preloader-*') and '#default_tab' pointer.
  // The LOADING_* panes are cross-module; the PRELOADER_* panes are
  // apex_preloader's own.
  case PRELOADER = 'apex_settings.preloader';
  case LOADING_ON_CLICK = 'apex_settings.preloader.what_happens_on_click';
  case LOADING_TRANSITIONS = 'apex_settings.preloader.transitions_fades';
  case PRELOADER_BEHAVIOR = 'apex_settings.preloader.behavior';
  case PRELOADER_APPEARANCE = 'apex_settings.preloader.appearance';
  case PRELOADER_BACKGROUND = 'apex_settings.preloader.background';
  case PRELOADER_TIMING = 'apex_settings.preloader.timing';
  case PRELOADER_PROGRESS_MESSAGE = 'apex_settings.preloader.progress_message';

  // Performance (top-level accordion with vertical tabs).
  case PERFORMANCE = 'apex_settings.performance';
  case PERFORMANCE_RENDERING = 'apex_settings.performance.rendering_optimization';
  case PERFORMANCE_NAVIGATION = 'apex_settings.performance.navigation_optimization';
  case PERFORMANCE_RESOURCES = 'apex_settings.performance.resource_loading';
  case PERFORMANCE_FONTS = 'apex_settings.performance.font_performance';
  case PERFORMANCE_MEDIA = 'apex_settings.performance.media_optimization';

  // Share (top-level accordion with vertical tabs).
  case SHARE = 'apex_settings.share';
  case SHARE_PLATFORMS = 'apex_settings.share.platforms';
  case SHARE_CONTENT_TYPES = 'apex_settings.share.content_types';
  case SHARE_DISPLAY = 'apex_settings.share.display';
  case SHARE_BEHAVIOR = 'apex_settings.share.behavior';
  case SHARE_EFFECTS = 'apex_settings.share.effects';

  // Comments (top-level accordion with vertical tabs).
  case COMMENTS = 'apex_settings.comments';
  case COMMENTS_LAYOUT = 'apex_settings.comments.layout';
  case COMMENTS_VISIBILITY = 'apex_settings.comments.visibility';
  case COMMENTS_FORMATTING = 'apex_settings.comments.formatting';
  case MESSAGES_DESIGN = 'apex_settings.messages.design';
  case MESSAGES_TOAST = 'apex_settings.messages.toast';

  // Table Styling (top-level accordion with vertical tabs).
  case TABLE = 'apex_settings.table_styling';
  case TABLE_GLOBAL = 'apex_settings.table_styling.global_style';
  case TABLE_SYSTEM = 'apex_settings.table_styling.system_style';
  case TABLE_CONTENT = 'apex_settings.table_styling.content_style';

  // Libraries & Fonts Settings (top-level accordion with vertical tabs).
  case LIBRARIES_FONTS = 'apex_settings.libraries_fonts';
  case LIBRARIES_FONTS_FONT_AWESOME = 'apex_settings.libraries_fonts.font_awesome';
  case LIBRARIES_FONTS_MATERIAL_SYMBOLS = 'apex_settings.libraries_fonts.material_symbols';
  case LIBRARIES_FONTS_GLOBAL = 'apex_settings.libraries_fonts.global_fonts';
  case LIBRARIES_FONTS_HEADING = 'apex_settings.libraries_fonts.heading_fonts';
  case LIBRARIES_FONTS_SPECIAL = 'apex_settings.libraries_fonts.special_fonts';
  case LIBRARIES_FONTS_CUSTOM_IMPORT = 'apex_settings.libraries_fonts.custom_import';

  // Title region tabs.
  case TITLE_REGION_CONFIG = 'apex_settings.title.region_configuration';
  case TITLE_TYPOGRAPHY = 'apex_settings.title.typography_settings';

  // Highlight and hero region tabs. Both accordions are built by
  // RegionFormStructureBuilder::buildSingleRegion(), so they exist only once
  // the region holds a block — callers must still guard with exists().
  case HIGHLIGHT_REGION_CONFIG = 'apex_settings.highlight.region_configuration';
  case HERO_REGION_CONFIG = 'apex_settings.hero.region_configuration';

  // Predefined Color Schemes (top-level accordion for selecting color schemes).
  case PREDEFINED_COLOR_SCHEMES = 'apex_settings.predefined_color_schemes';

  // Code Injection (top-level accordion with vertical tabs for custom code
  // injection).
  case CODE_FUSION = 'apex_settings.code_fusion';
  case CODE_FUSION_CSS_INJECTOR = 'apex_settings.code_fusion.css_injector';
  case CODE_FUSION_CSS_DYNAMIC = 'apex_settings.code_fusion.css_dynamic';
  case CODE_FUSION_JS_DYNAMIC = 'apex_settings.code_fusion.js_dynamic';

  // Blueprint section.
  case BLUEPRINT = 'apex_settings.blueprint';

  // Apex Page tabs.
  case PAGE_WRAPPER_CSS = 'apex_settings.apex_page.css_classes_styling';

  // Header tabs.
  case HEADER_LAYOUT = 'apex_settings.header.header_layout_positioning';
  case HEADER_TYPOGRAPHY = 'apex_settings.header.typography_settings';
  case HEADER_ACCESSIBILITY = 'apex_settings.header.accessibility';

  // Copyright tabs.
  case COPYRIGHT_ACCESSIBILITY = 'apex_settings.copyright.accessibility';

  // Container region configuration tabs (first tab - includes CSS Classes and
  // Layout).
  case TOP_CONTAINER_LAYOUT = 'apex_settings.top_container.region_configuration';
  case MAIN_CONTAINER_LAYOUT = 'apex_settings.main_container.region_configuration';
  case BOTTOM_CONTAINER_LAYOUT = 'apex_settings.bottom_container.region_configuration';
  case FOOTER_CONTAINER_LAYOUT = 'apex_settings.footer_container.region_configuration';

  // Container styling tabs.
  case TOP_CONTAINER_STYLING = 'apex_settings.top_container.styling_design';
  case MAIN_CONTAINER_STYLING = 'apex_settings.main_container.styling_design';
  case BOTTOM_CONTAINER_STYLING = 'apex_settings.bottom_container.styling_design';
  case FOOTER_CONTAINER_STYLING = 'apex_settings.footer_container.styling_design';

  // Container accessibility tabs.
  case TOP_CONTAINER_A11Y = 'apex_settings.top_container.accessibility';
  case MAIN_CONTAINER_A11Y = 'apex_settings.main_container.accessibility';
  case BOTTOM_CONTAINER_A11Y = 'apex_settings.bottom_container.accessibility';
  case FOOTER_CONTAINER_A11Y = 'apex_settings.footer_container.accessibility';

  // phpcs:enable Drupal.NamingConventions.ValidEnumCase

  /**
   * Gets the path segments for this location.
   *
   * @return list<string>
   *   Array of path segments.
   */
  public function getPath(): array {
    return explode('.', $this->value);
  }

  /**
   * Checks if this location exists in the form array.
   *
   * @param array<string, mixed> $form
   *   The form array.
   *
   * @return bool
   *   TRUE if the location exists.
   */
  public function exists(array $form): bool {
    $current = $form;
    foreach ($this->getPath() as $key) {
      if (!isset($current[$key])) {
        return FALSE;
      }
      $current = $current[$key];
    }
    return TRUE;
  }

  /**
   * Gets a reference to the form element at this location.
   *
   * @param array<string, mixed> &$form
   *   The form array (passed by reference).
   *
   * @return array<string, mixed>|null
   *   Reference to the form element, or NULL if not found.
   */
  public function &getElement(array &$form): ?array {
    $null = NULL;
    $current = &$form;
    foreach ($this->getPath() as $key) {
      if (!isset($current[$key])) {
        return $null;
      }
      $current = &$current[$key];
    }
    return $current;
  }

  /**
   * Adds a field to this location in the form.
   *
   * @param array<string, mixed> &$form
   *   The form array.
   * @param string $fieldName
   *   The field machine name.
   * @param array<string, mixed> $fieldDefinition
   *   The field definition array.
   *
   * @return bool
   *   TRUE if the field was added, FALSE if location doesn't exist.
   */
  public function addField(array &$form, string $fieldName, array $fieldDefinition): bool {
    $element = &$this->getElement($form);
    if ($element === NULL) {
      return FALSE;
    }
    $element[$fieldName] = $fieldDefinition;
    return TRUE;
  }

  /**
   * Creates the location path if it doesn't exist.
   *
   * @param array<string, mixed> &$form
   *   The form array.
   * @param array<string, mixed> $defaults
   *   Default properties for created elements.
   *
   * @return bool
   *   TRUE if path was created or already exists.
   */
  public function ensureExists(array &$form, array $defaults = []): bool {
    $current = &$form;
    foreach ($this->getPath() as $key) {
      if (!isset($current[$key])) {
        $current[$key] = $defaults;
      }
      $current = &$current[$key];
    }
    return TRUE;
  }

  /**
   * Returns the form element name for a field at this location.
   *
   * Used for #states selectors so the controlling element is matched by the
   * same name as rendered in the HTML.
   *
   * @param string $fieldName
   *   The field machine name (array key).
   *
   * @return string
   *   The full form element name for use in :input[name="..."].
   */
  public function getFormElementName(string $fieldName): string {
    $path = $this->getPath();
    $prefix = $path[0];
    for ($i = 1; $i < count($path); $i++) {
      $prefix .= '[' . $path[$i] . ']';
    }
    return $prefix . '[' . $fieldName . ']';
  }

  /**
   * Returns a #states selector that matches a checkbox by name or by ID.
   *
   * When the form is inside vertical tabs, the rendered input name can be the
   * short key instead of the full tree path. This method returns a combined
   * selector so #states work in both cases.
   *
   * @param string $fieldName
   *   The field machine name (array key).
   *
   * @return string
   *   Selector string for use in #states.
   */
  public function getCheckboxSelector(string $fieldName): string {
    $name = $this->getFormElementName($fieldName);
    $id = self::fieldNameToId($fieldName);
    return ':input[name="' . $name . '"], :input[name="' . $fieldName . '"], :input[id="' . $id . '"]';
  }

  /**
   * Returns the typical HTML id for a form field (for #states fallback).
   *
   * @param string $fieldName
   *   The field machine name.
   *
   * @return string
   *   The full id including "edit-" prefix.
   */
  public static function fieldNameToId(string $fieldName): string {
    return 'edit-' . str_replace('__', '-', $fieldName);
  }

  /**
   * Returns a #states selector for a form element by full name and/or id.
   *
   * Combines full name, short name, and id so #states work in vertical
   * tabs / #tree forms.
   *
   * @param string $fullFormElementName
   *   The full form element name.
   * @param string $fieldName
   *   The field machine name for short name and id.
   *
   * @return string
   *   Selector string for use in #states.
   */
  public static function getElementSelector(string $fullFormElementName, string $fieldName): string {
    $id = self::fieldNameToId($fieldName);
    return ':input[name="' . $fullFormElementName . '"], :input[name="' . $fieldName . '"], :input[id="' . $id . '"]';
  }

  /**
   * Returns a collision-free HTML id for this location's tab pane.
   *
   * Set this as the pane's '#id' and point '#default_tab' at the same call.
   * Theme-settings accordions are built without '#tree', so core derives a
   * pane's id from its own key alone (FormBuilder.php:1117, :1043). Do not
   * call tabId() from a treed form (core then joins the whole parent chain).
   *
   * Pane keys are not unique across the suite ('behavior' recurs), so core
   * would hand out 'edit-behavior--2' etc. by module load order. A
   * '#default_tab' naming an id no element carries is silently ignored
   * (core/misc/vertical-tabs.js:104-119 falls back to the first pane).
   * Prefixing with the section makes the id unique by construction.
   *
   * @return string
   *   The HTML id, e.g. 'edit-preloader-behavior'.
   */
  public function tabId(): string {
    return self::paneId($this->getSection(), (string) $this->getTab());
  }

  /**
   * Builds a pane id from its parent key and its own key.
   *
   * The one construction rule, so a pane and the '#default_tab' pointing at
   * it cannot drift. tabId() is the enum-backed spelling.
   *
   * Use this wherever the parent is dynamic: apex_theme_settings builds one
   * accordion per region and container, so the same pane keys recur and core
   * would suffix them '--2', '--3'. A parent key is unique.
   *
   * @param string $parentKey
   *   The accordion key -- a region id, a container id, or a literal such as
   *   'global'.
   * @param string $paneKey
   *   The pane's own array key.
   *
   * @return string
   *   The HTML id, e.g. 'edit-header-region-configuration'.
   */
  public static function paneId(string $parentKey, string $paneKey): string {
    return Html::getId('edit-' . $parentKey . '-' . $paneKey);
  }

  /**
   * Gets the section name (first level under apex_settings).
   *
   * @return string
   *   The section name.
   */
  public function getSection(): string {
    $path = $this->getPath();
    return $path[1] ?? '';
  }

  /**
   * Gets the tab name (second level within section).
   *
   * @return string|null
   *   The tab name or NULL if no tab.
   */
  public function getTab(): ?string {
    $path = $this->getPath();
    return $path[2] ?? NULL;
  }

  /**
   * Gets the human-readable label for this location.
   *
   * Note: These labels are used for developer debugging and logging only.
   * They do not need translation as they are not displayed in the admin UI.
   *
   * @return string
   *   The label.
   */
  public function getLabel(): string {
    return match ($this) {
      self::GLOBAL_LAYOUT_DIMENSIONS => 'Global > Layout & Dimensions',
      self::GLOBAL_TYPOGRAPHY_CONTENT => 'Global > Typography & Content',
      self::GLOBAL_BLOCK_VISIBILITY => 'Global > Block & Visibility',
      self::GLOBAL_FORM_ELEMENTS => 'Global > Form Elements',
      self::GLOBAL_INTERFACE_BEHAVIOR => 'Global > Interface Behavior',
      self::GLOBAL_BRANDING => 'Global > Branding',
      self::GLOBAL_ACCESSIBILITY => 'Global > Accessibility',
      self::GLOBAL_TABS => 'Global > System Tabs',
      self::GLOBAL_LIVE_COLORS => 'Global > Edit Colors live',
      self::BACK_TO_TOP => 'Back to Top',
      self::BACK_TO_TOP_POSITION => 'Back to Top > Position',
      self::BACK_TO_TOP_APPEARANCE => 'Back to Top > Appearance',
      self::BACK_TO_TOP_BEHAVIOR => 'Back to Top > Visibility & behavior',
      self::BACK_TO_TOP_COLORS => 'Back to Top > Colors',
      self::PRELOADER => 'Loading & Transitions',
      self::LOADING_ON_CLICK => 'Loading & Transitions > What happens on click',
      self::LOADING_TRANSITIONS => 'Loading & Transitions > Transitions & fades',
      self::PRELOADER_BEHAVIOR => 'Loading & Transitions > Preloader - Visibility',
      self::PRELOADER_APPEARANCE => 'Loading & Transitions > Preloader - Appearance',
      self::PRELOADER_BACKGROUND => 'Loading & Transitions > Preloader - Colors',
      self::PRELOADER_TIMING => 'Loading & Transitions > Preloader - Timing',
      self::PRELOADER_PROGRESS_MESSAGE => 'Loading & Transitions > Preloader - Message',
      self::PERFORMANCE => 'Performance',
      self::PERFORMANCE_RENDERING => 'Performance > Rendering',
      self::PERFORMANCE_NAVIGATION => 'Performance > Navigation',
      self::PERFORMANCE_RESOURCES => 'Performance > Resource Loading',
      self::PERFORMANCE_FONTS => 'Performance > Font Performance',
      self::PERFORMANCE_MEDIA => 'Performance > Media',
      self::SHARE => 'Share',
      self::SHARE_PLATFORMS => 'Share > Platforms',
      self::SHARE_CONTENT_TYPES => 'Share > Content Types',
      self::SHARE_DISPLAY => 'Share > Display Settings',
      self::SHARE_BEHAVIOR => 'Share > Behavior',
      self::SHARE_EFFECTS => 'Share > Effects',
      self::COMMENTS => 'Comments',
      self::COMMENTS_LAYOUT => 'Comments > Layout & Order',
      self::COMMENTS_VISIBILITY => 'Comments > Element Visibility',
      self::COMMENTS_FORMATTING => 'Comments > Formatting',
      self::MESSAGES_DESIGN => 'Messages > Appearance',
      self::MESSAGES_TOAST => 'Messages > Toast Notifications',
      self::TABLE => 'Table Styling',
      self::TABLE_GLOBAL => 'Table Styling > Global Style',
      self::TABLE_SYSTEM => 'Table Styling > System Table Style',
      self::TABLE_CONTENT => 'Table Styling > Content Table Style',
      self::LIBRARIES_FONTS => 'Libraries & Fonts',
      self::LIBRARIES_FONTS_FONT_AWESOME => 'Libraries & Fonts > Font Awesome',
      self::LIBRARIES_FONTS_MATERIAL_SYMBOLS => 'Libraries & Fonts > Material Symbols',
      self::LIBRARIES_FONTS_GLOBAL => 'Libraries & Fonts > Global Site Fonts',
      self::LIBRARIES_FONTS_HEADING => 'Libraries & Fonts > Heading Fonts',
      self::LIBRARIES_FONTS_SPECIAL => 'Libraries & Fonts > Special Fonts',
      self::LIBRARIES_FONTS_CUSTOM_IMPORT => 'Libraries & Fonts > Custom Import',
      self::TITLE_REGION_CONFIG => 'Title > Region Configuration',
      self::TITLE_TYPOGRAPHY => 'Title > Typography',
      self::HIGHLIGHT_REGION_CONFIG => 'Highlight > Region Configuration',
      self::HERO_REGION_CONFIG => 'Hero > Region Configuration',
      self::PREDEFINED_COLOR_SCHEMES => 'Predefined Color Schemes',
      self::CODE_FUSION => 'Code Injection',
      self::CODE_FUSION_CSS_INJECTOR => 'Code Injection > CSS Injector',
      self::CODE_FUSION_CSS_DYNAMIC => 'Code Injection > CSS Dynamic',
      self::CODE_FUSION_JS_DYNAMIC => 'Code Injection > JavaScript Dynamic',
      self::BLUEPRINT => 'Blueprint',
      self::PAGE_WRAPPER_CSS => 'Apex Page > CSS Classes',
      self::HEADER_LAYOUT => 'Header > Layout',
      self::HEADER_TYPOGRAPHY => 'Header > Typography',
      self::HEADER_ACCESSIBILITY => 'Header > Accessibility',
      self::COPYRIGHT_ACCESSIBILITY => 'Copyright > Accessibility',
      self::TOP_CONTAINER_LAYOUT => 'Top Container > Layout',
      self::MAIN_CONTAINER_LAYOUT => 'Main Container > Layout',
      self::BOTTOM_CONTAINER_LAYOUT => 'Bottom Container > Layout',
      self::FOOTER_CONTAINER_LAYOUT => 'Footer Container > Layout',
      self::TOP_CONTAINER_STYLING => 'Top Container > Styling',
      self::MAIN_CONTAINER_STYLING => 'Main Container > Styling',
      self::BOTTOM_CONTAINER_STYLING => 'Bottom Container > Styling',
      self::FOOTER_CONTAINER_STYLING => 'Footer Container > Styling',
      self::TOP_CONTAINER_A11Y => 'Top Container > Accessibility',
      self::MAIN_CONTAINER_A11Y => 'Main Container > Accessibility',
      self::BOTTOM_CONTAINER_A11Y => 'Bottom Container > Accessibility',
      self::FOOTER_CONTAINER_A11Y => 'Footer Container > Accessibility',
    };
  }

}
