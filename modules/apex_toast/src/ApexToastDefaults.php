<?php

declare(strict_types=1);

namespace Drupal\apex_toast;

/**
 * The one owner of apex_toast's setting defaults, choices and bounds.
 *
 * The settings form and ToastSettingsBuilder read them from here, and
 * ApexToastDefaultsDriftTest ties the schema to this class; YAML cannot read
 * a PHP constant.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ApexToastDefaults {

  /**
   * Whether toasts replace the message area by default.
   */
  public const ENABLED_ON = FALSE;

  /**
   * Default screen corner.
   */
  public const POSITION = 'bottom-end';

  /**
   * Allowed screen corners, in form order.
   *
   * @var list<string>
   */
  public const POSITIONS = ['top-start', 'top-end', 'bottom-start', 'bottom-end'];

  /**
   * Default animation.
   */
  public const ANIMATION = 'slide';

  /**
   * Allowed animations.
   *
   * @var list<string>
   */
  public const ANIMATIONS = ['slide', 'fade'];

  /**
   * Default auto-dismiss delay in milliseconds; 0 means manual close only.
   */
  public const DELAY = 8000;

  /**
   * Bounds of the auto-dismiss delay, in milliseconds.
   *
   * @var array{min: int, max: int}
   */
  public const DELAY_RANGE = ['min' => 0, 'max' => 30000];

  /**
   * Default number of toasts visible at once.
   */
  public const MAX_VISIBLE = 5;

  /**
   * Bounds of the visible-toast count.
   *
   * @var array{min: int, max: int}
   */
  public const MAX_VISIBLE_RANGE = ['min' => 1, 'max' => 12];

  /**
   * Which settings each toggle gates, and the default each returns to.
   *
   * `#states` is client-side only: the gated inputs still POST, so switching
   * the toggle off would leave their values stored and bring them back on
   * re-check. The map lives here because defaults have one owner.
   *
   * @return array<string, array<string, scalar>>
   *   Toggle key => [gated setting key => the default to restore].
   */
  public static function gatedSettings(): array {
    return [
      'toast__enabled_on' => [
        'toast__position_value' => self::POSITION,
        'toast__animation_value' => self::ANIMATION,
        'toast__delay_value' => self::DELAY,
        'toast__max_visible_value' => self::MAX_VISIBLE,
      ],
    ];
  }

}
