<?php

declare(strict_types=1);

namespace Drupal\apex_overlay_login;

/**
 * Canonical defaults and bounds for every Login Overlay block setting.
 *
 * The form's `#min` / `#max`, the validator's comparison and its error
 * message all read these bounds. The schema YAML cannot reference PHP, so its
 * `Range` and `Length` stay a separate copy, pinned by
 * `OverlayLoginBlockFormTest::testTheSchemaDeclaresTheSameBoundsAsTheForm`.
 *
 * @package Drupal\apex_overlay_login
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ApexOverlayLoginDefaults {

  /**
   * Bind the block to any login link the site renders.
   */
  public const USE_MENU_LOGIN_LINK = TRUE;

  /**
   * The label applied to that link.
   */
  public const TRIGGER_TEXT = 'Login';

  /**
   * Extra selectors that should also open the overlay.
   */
  public const CUSTOM_TRIGGERS = '';

  /**
   * Open/close animation length, in milliseconds.
   */
  public const ANIMATION_DURATION = 300;

  /**
   * Whether Escape dismisses the overlay.
   */
  public const CLOSE_ON_ESCAPE = TRUE;

  /**
   * Whether a click on the backdrop dismisses the overlay.
   */
  public const CLOSE_ON_OUTSIDE_CLICK = TRUE;

  /**
   * Whether Tab is trapped inside the dialog.
   */
  public const FOCUS_TRAP = TRUE;

  /**
   * Whether open/close is announced to assistive technology.
   */
  public const ANNOUNCE_TO_SCREEN_READERS = TRUE;

  /**
   * Whether focus returns to the trigger on close.
   */
  public const RETURN_FOCUS_ON_CLOSE = TRUE;

  /**
   * Backdrop color, as a six-digit hex string.
   */
  public const OVERLAY_COLOR = '#000000';

  /**
   * Backdrop opacity, as a percentage.
   */
  public const OVERLAY_OPACITY = 50;

  /**
   * Panel width ceiling, in pixels.
   */
  public const PANEL_MAX_WIDTH = 450;

  /**
   * Inclusive min/max for every bounded numeric setting.
   *
   * Keyed by setting name.
   *
   * @var array<string, array{min: int, max: int}>
   */
  public const RANGES = [
    'animation_duration' => ['min' => 0, 'max' => 2000],
    'overlay_opacity' => ['min' => 0, 'max' => 100],
    'panel_max_width' => ['min' => 200, 'max' => 1200],
  ];

  /**
   * Maximum stored length for the bounded string settings.
   *
   * `overlay_color` is absent: the `color_hex` type already fixes its length.
   *
   * @var array<string, int>
   */
  public const MAX_LENGTHS = [
    'custom_triggers' => 512,
  ];

  /**
   * The inclusive minimum for a bounded setting.
   *
   * @param string $key
   *   The setting name.
   *
   * @return int
   *   The minimum.
   */
  public static function min(string $key): int {
    return self::RANGES[$key]['min'];
  }

  /**
   * The inclusive maximum for a bounded setting.
   *
   * @param string $key
   *   The setting name.
   *
   * @return int
   *   The maximum.
   */
  public static function max(string $key): int {
    return self::RANGES[$key]['max'];
  }

}
