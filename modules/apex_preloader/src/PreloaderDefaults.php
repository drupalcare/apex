<?php

declare(strict_types=1);

namespace Drupal\apex_preloader;

/**
 * Canonical default values for every preloader theme setting.
 *
 * Single source of truth: the config schema default_value, the theme
 * settings form #default_value, the decision-service fallback, and the
 * SDC prop defaults all resolve to the constants declared here. The
 * schema YAML cannot reference PHP, so PreloaderDefaultsDriftTest asserts
 * each schema default_value equals the matching constant.
 *
 * @package Drupal\apex_preloader
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class PreloaderDefaults {

  /**
   * Whether the preloader runs at all.
   *
   * Ships FALSE.
   */
  public const ON = FALSE;

  /**
   * Hide below viewport width (px); 0 = show on all sizes.
   */
  public const HIDE_BELOW_WIDTH = 0;

  /**
   * Hide preloader for authenticated users.
   */
  public const DISABLE_AUTHENTICATED = FALSE;

  /**
   * Loader style (spinner, text, logo, logo_text).
   */
  public const STYLE = 'spinner';

  /**
   * Minimum display time (ms).
   */
  public const MIN_DISPLAY_TIME = 300;

  /**
   * Maximum display time (ms).
   */
  public const MAX_DISPLAY_TIME = 5000;

  /**
   * Background color (hex).
   */
  public const BACKGROUND_COLOR = '#ffffff';

  /**
   * Spinner/accent color (hex).
   */
  public const SPINNER_COLOR = '#1f2029';

  /**
   * Visibility scope (entire_site, front_only, except_front).
   */
  public const VISIBILITY = 'entire_site';

  /**
   * Path rules (one per line; empty = none).
   */
  public const PATH_RULES = '';

  /**
   * Animation variant (spinner, pulse, bar, fade_scale).
   */
  public const ANIMATION = 'spinner';

  /**
   * Exit transition.
   */
  public const TRANSITION = 'fade';

  /**
   * Hide trigger (load or dom_ready).
   */
  public const HIDE_ON = 'load';

  /**
   * Preloader text (used when style is text or logo_text).
   */
  public const TEXT_TEXT = '';

  /**
   * Text font size (px).
   */
  public const TEXT_FONT_SIZE = 24;

  /**
   * Use the logo supplied by the theme.
   */
  public const LOGO_USE_DEFAULT = TRUE;

  /**
   * Path to custom logo (empty = none).
   */
  public const LOGO_URL = '';

  /**
   * Logo width (px).
   */
  public const LOGO_WIDTH = 160;

  /**
   * Logo height (px).
   */
  public const LOGO_HEIGHT = 80;

  /**
   * Logo opacity (0-100).
   */
  public const LOGO_OPACITY = 100;

  /**
   * Progress display (none, bar, percentage, both).
   */
  public const PROGRESS = 'none';

  /**
   * Progress position (above or below).
   */
  public const PROGRESS_POSITION = 'below';

  /**
   * Welcome message (empty = hidden).
   */
  public const MESSAGE = '';

  /**
   * Welcome message text format.
   */
  public const MESSAGE_FORMAT = 'basic_html';

  /**
   * Background type (solid, gradient, transparent, image).
   */
  public const BACKGROUND_TYPE = 'solid';

  /**
   * Background opacity (0-100).
   */
  public const BACKGROUND_OPACITY = 100;

  /**
   * Background image path (empty = none).
   *
   * Deliberately absent from SCHEMA_DEFAULTS: the schema key is nullable
   * and defaults to `~`, which no form field can hold. This is the value
   * an empty textfield submits, and therefore the value the form's
   * #default_value and the revert handler both restore.
   */
  public const BACKGROUND_IMAGE_URL = '';

  /**
   * Gradient start color (hex).
   */
  public const GRADIENT_FROM = '#ffffff';

  /**
   * Gradient end color (hex).
   */
  public const GRADIENT_TO = '#e0e0e0';

  /**
   * Force show for 30 seconds (testing).
   */
  public const FORCE_SHOW_30S = FALSE;

  /**
   * Maps each config schema key to its canonical default value.
   *
   * The drift test iterates this map. The nullable
   * preloader__background_image_url key is intentionally omitted: it has no
   * meaningful non-null default (schema uses `~`).
   *
   * @var array<string, string|int|bool>
   */
  public const SCHEMA_DEFAULTS = [
    'preloader__on' => self::ON,
    'preloader__hide_below_width_value' => self::HIDE_BELOW_WIDTH,
    'preloader__disable_authenticated_on' => self::DISABLE_AUTHENTICATED,
    'preloader__style' => self::STYLE,
    'preloader__min_display_time_value' => self::MIN_DISPLAY_TIME,
    'preloader__max_display_time_value' => self::MAX_DISPLAY_TIME,
    'preloader__background_color' => self::BACKGROUND_COLOR,
    'preloader__spinner_color' => self::SPINNER_COLOR,
    'preloader__visibility' => self::VISIBILITY,
    'preloader__path_rules' => self::PATH_RULES,
    'preloader__animation' => self::ANIMATION,
    'preloader__transition' => self::TRANSITION,
    'preloader__hide_on' => self::HIDE_ON,
    'preloader__text_text' => self::TEXT_TEXT,
    'preloader__text_font_size_value' => self::TEXT_FONT_SIZE,
    'preloader__logo_use_default_on' => self::LOGO_USE_DEFAULT,
    'preloader__logo_url' => self::LOGO_URL,
    'preloader__logo_width_value' => self::LOGO_WIDTH,
    'preloader__logo_height_value' => self::LOGO_HEIGHT,
    'preloader__logo_opacity_value' => self::LOGO_OPACITY,
    'preloader__progress' => self::PROGRESS,
    'preloader__progress_position' => self::PROGRESS_POSITION,
    'preloader__message' => self::MESSAGE,
    'preloader__message_format' => self::MESSAGE_FORMAT,
    'preloader__background_type' => self::BACKGROUND_TYPE,
    'preloader__background_opacity_value' => self::BACKGROUND_OPACITY,
    'preloader__background_gradient_from' => self::GRADIENT_FROM,
    'preloader__background_gradient_to' => self::GRADIENT_TO,
    'preloader__force_show_30s_on' => self::FORCE_SHOW_30S,
  ];

}
