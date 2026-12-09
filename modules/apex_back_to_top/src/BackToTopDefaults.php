<?php

declare(strict_types=1);

namespace Drupal\apex_back_to_top;

/**
 * Canonical default values for every back-to-top theme setting.
 *
 * Single source of truth: the config schema default_value, the theme
 * settings form #default_value, the decision-service fallback, and the
 * SDC prop defaults all resolve to the constants declared here. The
 * schema YAML cannot reference PHP, so BackToTopDefaultsDriftTest asserts
 * each schema default_value equals the matching constant.
 *
 * @package Drupal\apex_back_to_top
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class BackToTopDefaults {

  /**
   * Enable scroll progress indicator.
   */
  public const PROGRESS_ON = TRUE;

  /**
   * Hide button for authenticated users.
   */
  public const DISABLE_AUTHENTICATED = FALSE;

  /**
   * Hide below viewport width (px); 0 = show on all sizes.
   */
  public const HIDE_BELOW_WIDTH = 0;

  /**
   * Scroll threshold before the button appears (px).
   */
  public const SCROLL_THRESHOLD = 400;

  /**
   * Button position (bottom-right, bottom-left, center).
   */
  public const POSITION = 'bottom-right';

  /**
   * Button shape (circle, square, rounded-square).
   */
  public const SHAPE = 'circle';

  /**
   * Button style (solid or outline).
   */
  public const STYLE = 'solid';

  /**
   * Icon type (arrow-up, chevron-up, arrow-minimal).
   */
  public const ICON = 'arrow-up';

  /**
   * Margin from bottom (px).
   */
  public const MARGIN_VERTICAL = 24;

  /**
   * Margin from side (px).
   */
  public const MARGIN_HORIZONTAL = 24;

  /**
   * Smooth-scroll duration (ms).
   */
  public const SCROLL_DURATION = 500;

  /**
   * Button size (px).
   */
  public const BUTTON_SIZE = 48;

  /**
   * Border size (px).
   */
  public const BORDER_SIZE = 2;

  /**
   * Icon size (px).
   */
  public const ICON_SIZE = 24;

  /**
   * Progress stroke size (px).
   */
  public const PROGRESS_SIZE = 3;

  /**
   * Background color (hex).
   */
  public const BACKGROUND_COLOR = '#1c1917';

  /**
   * Border color (hex).
   */
  public const BORDER_COLOR = '#1c1917';

  /**
   * Icon color (hex).
   */
  public const ICON_COLOR = '#ffffff';

  /**
   * Progress ring color (hex).
   */
  public const PROGRESS_COLOR = '#2563eb';

  /**
   * Hover color (hex).
   */
  public const HOVER_COLOR = '#2563eb';

  /**
   * The canonical vocabulary for every keyword setting.
   *
   * The decision service's render-time allowlist reads this map directly.
   * Three copies are pinned to it by `BackToTopVocabularyDriftTest` because
   * they cannot read a PHP constant: the config schema's `Choice.choices`,
   * the SDC metadata's `enum` and the settings form's `#options` keys (which
   * carry translatable labels).
   *
   * A member added to the schema and form but missing here is silently
   * rewritten to the default by `BackToTopDecisionService::sanitizeKeyword()`,
   * so the setting appears to do nothing. The SDC `enum` is validated only
   * when `zend.assertions=1`, so it cannot be relied on to catch that.
   *
   * Keyed by config key, so the map can be found from the schema and the form.
   *
   * @var array<string, list<string>>
   */
  public const VOCABULARIES = [
    'back_to_top__position' => ['bottom-right', 'bottom-left', 'center'],
    'back_to_top__shape' => ['circle', 'square', 'rounded-square'],
    'back_to_top__style' => ['solid', 'outline'],
    'back_to_top__icon' => ['arrow-up', 'chevron-up', 'arrow-minimal'],
  ];

  /**
   * The canonical bounds for every numeric setting.
   *
   * The settings form's `#min`/`#max`, the decision service's render clamp,
   * the help text and the config schema's `Range` all resolve here. YAML
   * cannot read a PHP constant, so the schema is pinned to this map by
   * `BackToTopBoundsDriftTest`.
   *
   * One owner matters because a schema-legal value outside the form's bounds
   * makes the HTML5 validation of the whole theme-settings form fail, and
   * unclamped values that become raw CSS lengths would paint as typed.
   *
   * `hide_below_width` is deliberately absent: it is floored at 0 and any
   * viewport width is legal.
   *
   * @var array<string, array{min: int, max: int}>
   */
  public const BOUNDS = [
    // Distance scrolled before the button appears (px).
    'back_to_top__scroll_threshold_value' => ['min' => 200, 'max' => 800],
    // Smooth-scroll animation length (ms).
    'back_to_top__scroll_duration_value' => ['min' => 100, 'max' => 1000],
    // Margins from the viewport edge (px).
    'back_to_top__margin_vertical_value' => ['min' => 0, 'max' => 200],
    'back_to_top__margin_horizontal_value' => ['min' => 0, 'max' => 200],
    // Button, border, icon and progress-ring dimensions (px).
    'back_to_top__button_size_value' => ['min' => 32, 'max' => 80],
    'back_to_top__border_size_value' => ['min' => 0, 'max' => 10],
    'back_to_top__icon_size_value' => ['min' => 12, 'max' => 48],
    'back_to_top__progress_size_value' => ['min' => 1, 'max' => 10],
  ];

  /**
   * Returns the inclusive bounds for a numeric setting.
   *
   * @param string $key
   *   A config key present in self::BOUNDS.
   *
   * @return array{min: int, max: int}
   *   The inclusive bounds.
   */
  public static function bounds(string $key): array {
    return self::BOUNDS[$key];
  }

  /**
   * Clamps a value into its setting's bounds.
   *
   * The render-side half of the contract. Config reaches
   * `apex_theme.settings` by routes that never touch the form — an import,
   * drush, a recipe — so this is the last word before a number becomes a CSS
   * length.
   *
   * @param string $key
   *   A config key present in self::BOUNDS.
   * @param int $value
   *   The raw stored value.
   *
   * @return int
   *   The value, clamped.
   */
  public static function clamp(string $key, int $value): int {
    $bounds = self::BOUNDS[$key];
    return max($bounds['min'], min($bounds['max'], $value));
  }

  /**
   * Maps each config schema key to its canonical default value.
   *
   * The drift test iterates this map.
   *
   * @var array<string, string|int|bool>
   */
  public const SCHEMA_DEFAULTS = [
    'back_to_top__progress_on' => self::PROGRESS_ON,
    'back_to_top__disable_authenticated_on' => self::DISABLE_AUTHENTICATED,
    'back_to_top__hide_below_width_value' => self::HIDE_BELOW_WIDTH,
    'back_to_top__scroll_threshold_value' => self::SCROLL_THRESHOLD,
    'back_to_top__position' => self::POSITION,
    'back_to_top__shape' => self::SHAPE,
    'back_to_top__style' => self::STYLE,
    'back_to_top__icon' => self::ICON,
    'back_to_top__margin_vertical_value' => self::MARGIN_VERTICAL,
    'back_to_top__margin_horizontal_value' => self::MARGIN_HORIZONTAL,
    'back_to_top__scroll_duration_value' => self::SCROLL_DURATION,
    'back_to_top__button_size_value' => self::BUTTON_SIZE,
    'back_to_top__border_size_value' => self::BORDER_SIZE,
    'back_to_top__icon_size_value' => self::ICON_SIZE,
    'back_to_top__progress_size_value' => self::PROGRESS_SIZE,
    'back_to_top__background_color' => self::BACKGROUND_COLOR,
    'back_to_top__border_color' => self::BORDER_COLOR,
    'back_to_top__icon_color' => self::ICON_COLOR,
    'back_to_top__progress_color' => self::PROGRESS_COLOR,
    'back_to_top__hover_color' => self::HOVER_COLOR,
  ];

}
