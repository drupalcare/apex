<?php

declare(strict_types=1);

namespace Drupal\apex_style;

/**
 * Canonical default values for every apex_style theme setting.
 *
 * Single source of truth: the config schema default_value, the theme
 * settings form #default_value, and the service/preprocess fallbacks all
 * resolve to the constants declared here. The schema YAML cannot reference
 * PHP, so ApexStyleDefaultsDriftTest asserts each schema default_value (and
 * the numeric Range constraints) equals the matching constant.
 *
 * @package Drupal\apex_style
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ApexStyleDefaults {

  /**
   * Center the login, register, and password reset pages.
   */
  public const LOGIN_CENTERED = TRUE;

  /**
   * Display the primary menu before the header.
   */
  public const FLIP_HEADER_MENU = FALSE;

  /**
   * Display the breadcrumb before the page title.
   */
  public const BREADCRUMB_BEFORE_TITLE = FALSE;

  /**
   * Duo style — two background layers per region.
   */
  public const DUO_MODE = FALSE;

  /**
   * Sticky primary navigation.
   */
  public const NAV_STICKY = TRUE;

  /**
   * Sticky header; applies only while the Primary Navigation region is empty.
   */
  public const HEADER_STICKY = FALSE;

  /**
   * Add a page-node-{NID} body class.
   */
  public const BODY_CLASS_NODE_ID = TRUE;

  /**
   * Add a page-node-type-{TYPE} body class.
   */
  public const BODY_CLASS_NODE_TYPE = TRUE;

  /**
   * Add a page-view-{VIEW_ID} body class.
   */
  public const BODY_CLASS_VIEW_ID = TRUE;

  /**
   * Add a page-taxonomy-term-{TID} body class.
   */
  public const BODY_CLASS_TAXONOMY = TRUE;

  /**
   * Add a page-vocabulary-{VID} body class.
   */
  public const BODY_CLASS_VOCABULARY = TRUE;

  /**
   * Add a page-user-{UID} body class (off by default for privacy).
   */
  public const BODY_CLASS_USER_ID = FALSE;

  /**
   * Header layout preset.
   */
  public const HEADER_LAYOUT = 'default';

  /**
   * Valid header layout option keys.
   *
   * @var list<string>
   */
  public const HEADER_LAYOUT_OPTIONS = [
    'default', 'nav-center', 'flipped', 'center', 'stacked',
    'default-center', 'default-stacked',
  ];

  /**
   * Legacy header layout values mapped to their current equivalent.
   *
   * The single owner of the legacy-to-current map; the render path and the
   * settings form both go through self::normalizeHeaderLayout(), so they
   * cannot disagree.
   *
   * @var array<string, string>
   */
  public const HEADER_LAYOUT_LEGACY_MAP = [
    'end' => 'flipped',
    'stacked-responsive' => 'default-stacked',
    'flipped-stacked' => 'default-stacked',
    'center-stacked' => self::HEADER_LAYOUT,
  ];

  /**
   * Page title alignment.
   */
  public const TITLE_ALIGN = 'left';

  /**
   * Region block (horizontal) alignment.
   */
  public const REGION_ALIGN = 'region-left';

  /**
   * Region vertical alignment.
   */
  public const REGION_VALIGN = 'start';

  /**
   * Content types with reading mode on: none.
   *
   * @var list<string>
   */
  public const READING_MODE_LIST = [];

  /**
   * Reading mode width (ch units).
   */
  public const READING_MODE_WIDTH = 65;

  /**
   * Reading mode width minimum (ch units).
   */
  public const READING_MODE_WIDTH_MIN = 45;

  /**
   * Reading mode width maximum (ch units).
   */
  public const READING_MODE_WIDTH_MAX = 100;

  /**
   * Container border enabled.
   */
  public const BORDER_ON = FALSE;

  /**
   * Container border width (px).
   */
  public const BORDER_WIDTH = 1;

  /**
   * Container border width maximum (px).
   */
  public const BORDER_WIDTH_MAX = 20;

  /**
   * Container border style.
   */
  public const BORDER_STYLE = 'solid';

  /**
   * Container border radius (px).
   */
  public const BORDER_RADIUS = 0;

  /**
   * Container border radius maximum (px).
   */
  public const BORDER_RADIUS_MAX = 50;

  /**
   * Maps each config schema key to its canonical default value.
   *
   * The drift test iterates this map. Nullable keys (region *_classes and
   * container *_border_color, which use `~`) are intentionally omitted: they
   * have no meaningful non-null default. The reading mode list is here, as
   * the empty list, so its schema default is pinned like the rest.
   *
   * @var array<string, string|int|bool|list<string>>
   */
  public const SCHEMA_DEFAULTS = [
    // Interface behavior features.
    'style__login_centered_on' => self::LOGIN_CENTERED,
    'style__flip_header_menu_on' => self::FLIP_HEADER_MENU,
    'style__breadcrumb_before_title_on' => self::BREADCRUMB_BEFORE_TITLE,
    'style__duo_mode' => self::DUO_MODE,
    'style__nav_sticky_on' => self::NAV_STICKY,
    'style__header_sticky_on' => self::HEADER_STICKY,
    // Header + title.
    'style__header_layout' => self::HEADER_LAYOUT,
    'style__title_align' => self::TITLE_ALIGN,
    // Reading mode.
    'style__reading_mode_list' => self::READING_MODE_LIST,
    'style__reading_mode_width' => self::READING_MODE_WIDTH,
    // Entity body classes.
    'style__body_class_node_id_on' => self::BODY_CLASS_NODE_ID,
    'style__body_class_node_type_on' => self::BODY_CLASS_NODE_TYPE,
    'style__body_class_view_id_on' => self::BODY_CLASS_VIEW_ID,
    'style__body_class_taxonomy_on' => self::BODY_CLASS_TAXONOMY,
    'style__body_class_vocabulary_on' => self::BODY_CLASS_VOCABULARY,
    'style__body_class_user_id_on' => self::BODY_CLASS_USER_ID,
    // Container borders (top, main, bottom, footer).
    'style__top_border_on' => self::BORDER_ON,
    'style__top_border_width' => self::BORDER_WIDTH,
    'style__top_border_style' => self::BORDER_STYLE,
    'style__top_border_radius' => self::BORDER_RADIUS,
    'style__main_border_on' => self::BORDER_ON,
    'style__main_border_width' => self::BORDER_WIDTH,
    'style__main_border_style' => self::BORDER_STYLE,
    'style__main_border_radius' => self::BORDER_RADIUS,
    'style__bottom_border_on' => self::BORDER_ON,
    'style__bottom_border_width' => self::BORDER_WIDTH,
    'style__bottom_border_style' => self::BORDER_STYLE,
    'style__bottom_border_radius' => self::BORDER_RADIUS,
    'style__footer_border_on' => self::BORDER_ON,
    'style__footer_border_width' => self::BORDER_WIDTH,
    'style__footer_border_style' => self::BORDER_STYLE,
    'style__footer_border_radius' => self::BORDER_RADIUS,
    // Region horizontal alignment.
    'style__top_first_align' => self::REGION_ALIGN,
    'style__top_second_align' => self::REGION_ALIGN,
    'style__top_third_align' => self::REGION_ALIGN,
    'style__sidebar_first_align' => self::REGION_ALIGN,
    'style__content_align' => self::REGION_ALIGN,
    'style__sidebar_second_align' => self::REGION_ALIGN,
    'style__bottom_first_align' => self::REGION_ALIGN,
    'style__bottom_second_align' => self::REGION_ALIGN,
    'style__bottom_third_align' => self::REGION_ALIGN,
    'style__bottom_fourth_align' => self::REGION_ALIGN,
    'style__footer_first_align' => self::REGION_ALIGN,
    'style__footer_second_align' => self::REGION_ALIGN,
    'style__footer_third_align' => self::REGION_ALIGN,
    // Region vertical alignment.
    'style__top_first_valign' => self::REGION_VALIGN,
    'style__top_second_valign' => self::REGION_VALIGN,
    'style__top_third_valign' => self::REGION_VALIGN,
    'style__sidebar_first_valign' => self::REGION_VALIGN,
    'style__content_valign' => self::REGION_VALIGN,
    'style__sidebar_second_valign' => self::REGION_VALIGN,
    'style__bottom_first_valign' => self::REGION_VALIGN,
    'style__bottom_second_valign' => self::REGION_VALIGN,
    'style__bottom_third_valign' => self::REGION_VALIGN,
    'style__bottom_fourth_valign' => self::REGION_VALIGN,
    'style__footer_first_valign' => self::REGION_VALIGN,
    'style__footer_second_valign' => self::REGION_VALIGN,
    'style__footer_third_valign' => self::REGION_VALIGN,
  ];

  /**
   * Maps schema keys to their canonical numeric [min, max] Range constraint.
   *
   * @var array<string, array{int, int}>
   */
  public const SCHEMA_RANGES = [
    'style__reading_mode_width' => [
      self::READING_MODE_WIDTH_MIN,
      self::READING_MODE_WIDTH_MAX,
    ],
    'style__top_border_width' => [0, self::BORDER_WIDTH_MAX],
    'style__main_border_width' => [0, self::BORDER_WIDTH_MAX],
    'style__bottom_border_width' => [0, self::BORDER_WIDTH_MAX],
    'style__footer_border_width' => [0, self::BORDER_WIDTH_MAX],
    'style__top_border_radius' => [0, self::BORDER_RADIUS_MAX],
    'style__main_border_radius' => [0, self::BORDER_RADIUS_MAX],
    'style__bottom_border_radius' => [0, self::BORDER_RADIUS_MAX],
    'style__footer_border_radius' => [0, self::BORDER_RADIUS_MAX],
  ];

  /**
   * Normalizes a stored header layout value to a valid current option.
   *
   * Used by both the render path (StylePreprocessor) and the settings form
   * (ThemeSettingsSubscriber), via self::HEADER_LAYOUT_LEGACY_MAP.
   *
   * @param mixed $value
   *   Raw theme setting value.
   *
   * @return string
   *   A valid header layout option key.
   */
  public static function normalizeHeaderLayout(mixed $value): string {
    $v = is_string($value) ? trim($value) : '';
    if (isset(self::HEADER_LAYOUT_LEGACY_MAP[$v])) {
      return self::HEADER_LAYOUT_LEGACY_MAP[$v];
    }
    return in_array($v, self::HEADER_LAYOUT_OPTIONS, TRUE)
      ? $v
      : self::HEADER_LAYOUT;
  }

}
