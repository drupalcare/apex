<?php

declare(strict_types=1);

namespace Drupal\apex_share;

use Drupal\apex_social\ApexSocialDefaults;

/**
 * Canonical default values for apex_share theme settings.
 *
 * Size, shape and fill are derived from ApexSocialDefaults, not restated:
 * both modules render the same icon set, which apex_social owns.
 *
 * Every other default is declared once here; the config schema mirrors the
 * same literals and a drift unit test keeps schema and constants in sync.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ApexShareDefaults {

  /**
   * Enabled share platforms: none.
   *
   * @var list<string>
   */
  public const PLATFORMS_LIST = [];

  /**
   * Content types that show share buttons: none.
   *
   * @var list<string>
   */
  public const CONTENT_TYPES_LIST = [];

  /**
   * The checkboxes settings, normalized to a sequence before the drop.
   *
   * ThemeSettingsSubscriber::dropDefaultsSubmit() walks this list.
   *
   * @var list<string>
   */
  public const LIST_SETTINGS = [
    'share__platforms_list',
    'share__content_types_list',
  ];

  /**
   * Share button display style: icon_only, icon_label, label_only.
   */
  public const STYLE = 'icon_only';

  /**
   * Share icon size: small, medium, large.
   *
   * Derived from apex_social (see class docblock).
   */
  public const SIZE = ApexSocialDefaults::SIZE;

  /**
   * Share button color mode: brand, custom.
   */
  public const COLOR_MODE = 'brand';

  /**
   * Custom share button color hex value (empty = use brand colors).
   */
  public const CUSTOM_COLOR = '';

  /**
   * Optional heading text above share buttons (empty = no heading).
   */
  public const HEADING = '';

  /**
   * Open share links in a new window.
   */
  public const NEW_WINDOW_ON = TRUE;

  /**
   * Show the copy-link button.
   */
  public const COPY_LINK_ON = TRUE;

  /**
   * Enable the Web Share API button.
   */
  public const WEB_SHARE_ON = TRUE;

  /**
   * Share buttons position: inline, float_left, float_right, bottom_bar.
   */
  public const POSITION = 'inline';

  /**
   * Share button shape: circle, rounded, square, pill.
   *
   * Derived from apex_social.
   */
  public const SHAPE = ApexSocialDefaults::SHAPE;

  /**
   * Share button fill style: none, solid, outline.
   *
   * Derived from apex_social; the vocabularies are identical, `none` included.
   */
  public const FILL = ApexSocialDefaults::FILL;

  /**
   * Show CSS tooltips on icon-only buttons.
   */
  public const TOOLTIP_ON = FALSE;

  /**
   * Show separator between platform links and utility buttons.
   */
  public const SEPARATOR_ON = FALSE;

  /**
   * Show the print button.
   */
  public const PRINT_ON = FALSE;

  /**
   * Show the QR code button.
   */
  public const QRCODE_ON = FALSE;

  /**
   * Entrance animation: none, fade, slide.
   */
  public const ENTRANCE = 'none';

  /**
   * Hover effect: scale, bounce, lift, glow.
   */
  public const HOVER = 'scale';

  /**
   * Auto-hide on scroll (floating/bottom positions only).
   */
  public const SCROLL_TOGGLE_ON = FALSE;

  /**
   * Max visible buttons in float positions before the "more" toggle.
   */
  public const FLOAT_VISIBLE_COUNT = 5;

  /**
   * Mobile breakpoint for float positions (px).
   */
  public const FLOAT_BREAKPOINT_VALUE = 768;

  /**
   * Whether the float mobile breakpoint is active.
   */
  public const FLOAT_BREAKPOINT_ON = TRUE;

  /**
   * Maps each gating toggle to the settings it gates and their defaults.
   *
   * The reset submit handler walks this map when a toggle is unchecked.
   * `share__float_breakpoint_on` is the only checkbox with values behind it;
   * ShareFixedLayoutCss::buildCss() reads the value only after its guard.
   *
   * Deliberately absent:
   * - Every other checkbox is a plain on/off with no values behind it.
   * - The SELECT-driven `#states` gates (`share__position`,
   *   `share__color_mode`, `share__style`) have no "off" state; resetting
   *   would delete a setup merely for previewing another option, and the
   *   readers already gate correctly.
   *
   * @return array<string, array<string, mixed>>
   *   Toggle setting key => gated setting key => canonical default value.
   */
  public static function gatedSettings(): array {
    return [
      'share__float_breakpoint_on' => [
        'share__float_breakpoint_value' => self::FLOAT_BREAKPOINT_VALUE,
      ],
    ];
  }

  /**
   * Every fixed-choice setting mapped to its allowed values, in form order.
   *
   * The schema Choice constraints and the form's option keys are both pinned
   * to these lists by ApexShareVocabularyDriftTest.
   *
   * @var array<string, list<string>>
   */
  public const VOCABULARIES = [
    'share__style' => ['icon_only', 'icon_label', 'label_only'],
    'share__color_mode' => ['brand', 'custom'],
    'share__position' => ['inline', 'float_left', 'float_right', 'bottom_bar'],
    'share__entrance' => ['none', 'fade', 'slide'],
    'share__hover' => ['scale', 'bounce', 'lift', 'glow'],
  ];

}
