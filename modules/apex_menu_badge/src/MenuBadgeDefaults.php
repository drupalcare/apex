<?php

declare(strict_types=1);

namespace Drupal\apex_menu_badge;

/**
 * Canonical default values for menu badge settings.
 *
 * Every fallback (manager, normalizer, form builder, settings form,
 * auto-badge service) and the auto-badge reset derive from these constants.
 * The shipped `config/install/apex_menu_badge.settings.yml` cannot reference
 * PHP, so MenuBadgeDefaultsDriftTest asserts each installed value equals its
 * constant.
 *
 * @package Drupal\apex_menu_badge
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class MenuBadgeDefaults {

  /**
   * Default badge text size in pixels.
   *
   * The per-item fallback; mirrors the badge SDC's CSS font-size baseline.
   */
  public const TEXT_SIZE = 11;

  /**
   * The shipped value of the site-wide `default_style` setting.
   *
   * The fallback for the setting, not a badge: only an absent or unrecognized
   * `default_style` falls back here. See ::resolveStyle().
   */
  public const DEFAULT_STYLE = 'default';

  /**
   * Every style the badge SDC declares, in its `enum` order.
   *
   * The allowlist exists because `default_style` reaches the class
   * `apex-menu__badge--style-{style}`; an unrecognized value would emit a
   * class no style sheet defines. MenuBadgeDefaultsDriftTest compares it to the
   * `style` enum in `components/badge/badge.component.yml`.
   */
  public const STYLES = ['default', 'pill', 'square', 'outline', 'dot'];

  /**
   * Resolves a stored `default_style` value to a style the CSS defines.
   *
   * @param mixed $stored
   *   The raw `default_style` config value, which may be absent or, on a site
   *   whose config was hand-edited, anything at all.
   *
   * @return string
   *   One of ::STYLES.
   */
  public static function resolveStyle(mixed $stored): string {
    return is_string($stored) && in_array($stored, self::STYLES, TRUE)
      ? $stored
      : self::DEFAULT_STYLE;
  }

  /**
   * Automatic badges are off on a fresh install.
   *
   * The module's one feature toggle: MenuItemProcessor::processAutoBadge(),
   * the sole caller of AutoBadgeService, returns early while it is FALSE.
   */
  public const ENABLE_AUTO_BADGES = FALSE;

  /**
   * Days a node stays "new" after creation.
   */
  public const NEW_CONTENT_DAYS = 7;

  /**
   * Days a node stays "updated" after being changed.
   */
  public const UPDATED_CONTENT_DAYS = 3;

  /**
   * Which badge wins when a link has both a manual and an automatic badge.
   */
  public const AUTO_BADGE_PRIORITY = 'manual';

  /**
   * Maps the gating toggle to the settings it gates and their defaults.
   *
   * When the toggle is unchecked the values behind it are deleted and the
   * defaults restored; the settings form's submit handler walks this map.
   * `#states` only hides the fields, so their inputs still POST.
   *
   * Deliberately absent:
   * - `default_style` gates nothing and is gated by nothing; it is an ungated
   *   display setting read by AutoBadgeService.
   * - `enabled_menus` is a per-menu opt-in, not a feature toggle. Turning a
   *   menu off must not delete anything: the badges it hides are per-link
   *   editor content that no config export can restore
   *   (ApexMenuBadgeHooks::formMenuEditFormAlter() documents the same).
   *
   * @return array<string, array<string, scalar>>
   *   Toggle setting name => [gated setting name => canonical default].
   */
  public static function gatedSettings(): array {
    return [
      'enable_auto_badges' => [
        'new_content_days' => self::NEW_CONTENT_DAYS,
        'updated_content_days' => self::UPDATED_CONTENT_DAYS,
        'auto_badge_priority' => self::AUTO_BADGE_PRIORITY,
      ],
    ];
  }

  /**
   * Returns the auto-badge settings this class owns, keyed by config name.
   *
   * The toggle plus everything it gates; ungated display settings keep
   * whatever `config/install` ships.
   *
   * @return array<string, scalar>
   *   Config key => canonical default value.
   */
  public static function autoBadgeDefaults(): array {
    return [
      'enable_auto_badges' => self::ENABLE_AUTO_BADGES,
    ] + self::gatedSettings()['enable_auto_badges'];
  }

}
