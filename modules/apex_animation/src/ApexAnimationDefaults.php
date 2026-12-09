<?php

declare(strict_types=1);

namespace Drupal\apex_animation;

use Drupal\apex_animation\Service\Animation\AnimationOptionsProviderInterface;

/**
 * Canonical defaults for every toggle-gated apex_animation theme setting.
 *
 * Single source of truth for the three page-level animation fieldsets and the
 * per-region animated border: the config schema `default_value`, the `??`
 * fallbacks in
 * {@see \Drupal\apex_animation\EventSubscriber\ThemeSettingsSubscriber} and
 * the toggle reset all resolve to the constants here.
 * ApexAnimationDefaultsDriftTest asserts each schema `default_value` equals
 * the matching constant.
 *
 * The gated settings and the two text-animation speeds are owned here;
 * `apex_theme`'s install config must agree with this class. The two animation
 * selections (`animation__site_name`, `animation__title`) are not owned: their
 * default is the empty string, the absence of a value.
 *
 * @package Drupal\apex_animation
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ApexAnimationDefaults {

  /**
   * The cycle time of both text-gradient animations.
   *
   * Also the value the render hook falls back to when the stored speed is
   * outside AnimationOptionsProviderInterface::ANIMATION_SPEEDS, so it has to
   * be a member of that allowlist — ApexAnimationDefaultsDriftTest asserts it.
   */
  public const TEXT_ANIMATION_SPEED = '10s';

  /**
   * Smooth page-load fade-in is off.
   */
  public const PAGE_LOAD_ON = FALSE;

  /**
   * Page-load fade-in duration, in milliseconds.
   */
  public const PAGE_LOAD_DURATION = 800;

  /**
   * Scroll fade-in animation is off.
   */
  public const SCROLL_OPACITY_ON = FALSE;

  /**
   * Scroll fade-in duration, in milliseconds.
   */
  public const SCROLL_OPACITY_FADE_IN = 1000;

  /**
   * Scroll fade-out duration, in milliseconds.
   */
  public const SCROLL_OPACITY_FADE_OUT = 500;

  /**
   * Scroll animation zone, as a percentage of viewport height.
   */
  public const SCROLL_OPACITY_ZONE = 15;

  /**
   * Cross-document view transitions are off.
   */
  public const VIEW_TRANSITIONS_ON = FALSE;

  /**
   * View transition duration, in milliseconds.
   */
  public const VIEW_TRANSITIONS_DURATION = 300;

  /**
   * A region's animated border is off.
   */
  public const REGION_BORDER_ON = FALSE;

  /**
   * Animated border width, in pixels.
   */
  public const REGION_BORDER_WIDTH = 2;

  /**
   * Animated border style.
   */
  public const REGION_BORDER_STYLE = 'solid';

  /**
   * Animated border color.
   *
   * NULL means "no explicit color": the CSS falls back to var(--r-border),
   * so the region border follows its region palette.
   */
  public const REGION_BORDER_COLOR = NULL;

  /**
   * Animated border radius, in pixels.
   */
  public const REGION_BORDER_RADIUS = 0;

  /**
   * A region's hover scale effect is off.
   *
   * Gates no other setting, so it is deliberately absent from
   * self::gatedSettings().
   */
  public const REGION_HOVER_ON = FALSE;

  /**
   * Maps each gating toggle to the settings it gates and their defaults.
   *
   * The reset submit handler walks this map when a toggle is unchecked. The
   * per-region entries derive from
   * AnimationOptionsProviderInterface::ANIMATED_REGIONS.
   *
   * @return array<string, array<string, mixed>>
   *   Toggle setting key => gated setting key => canonical default value.
   */
  public static function gatedSettings(): array {
    $map = [
      'animation__page_load_on' => [
        'animation__page_load_duration_value' => self::PAGE_LOAD_DURATION,
      ],
      'animation__scroll_opacity_on' => [
        'animation__scroll_opacity_fade_in_value' => self::SCROLL_OPACITY_FADE_IN,
        'animation__scroll_opacity_fade_out_value' => self::SCROLL_OPACITY_FADE_OUT,
        'animation__scroll_opacity_zone_value' => self::SCROLL_OPACITY_ZONE,
      ],
      'animation__view_transitions_on' => [
        'animation__view_transitions_duration_value' => self::VIEW_TRANSITIONS_DURATION,
      ],
    ];

    foreach (AnimationOptionsProviderInterface::ANIMATED_REGIONS as $region) {
      $map["animation__region_{$region}_border_on"] = [
        "animation__region_{$region}_border_width" => self::REGION_BORDER_WIDTH,
        "animation__region_{$region}_border_style" => self::REGION_BORDER_STYLE,
        "animation__region_{$region}_border_color" => self::REGION_BORDER_COLOR,
        "animation__region_{$region}_border_radius" => self::REGION_BORDER_RADIUS,
      ];
    }

    return $map;
  }

  /**
   * Maps every animation feature toggle to its default state.
   *
   * Includes the hover toggles, which gate nothing and so never appear in
   * self::gatedSettings().
   *
   * @return array<string, bool>
   *   Toggle setting key => canonical default state.
   */
  public static function toggleDefaults(): array {
    $map = [
      'animation__page_load_on' => self::PAGE_LOAD_ON,
      'animation__scroll_opacity_on' => self::SCROLL_OPACITY_ON,
      'animation__view_transitions_on' => self::VIEW_TRANSITIONS_ON,
    ];

    foreach (AnimationOptionsProviderInterface::ANIMATED_REGIONS as $region) {
      $map["animation__region_{$region}_border_on"] = self::REGION_BORDER_ON;
      $map["animation__region_{$region}_hover_on"] = self::REGION_HOVER_ON;
    }

    return $map;
  }

  /**
   * Maps each text-animation speed setting to its default.
   *
   * Ungated, so not in self::gatedSettings() and never reset.
   *
   * @return array<string, string>
   *   Setting key => canonical default speed.
   */
  public static function textAnimationDefaults(): array {
    return [
      'animation__site_name_speed' => self::TEXT_ANIMATION_SPEED,
      'animation__title_speed' => self::TEXT_ANIMATION_SPEED,
    ];
  }

  /**
   * Flattens every default this class owns into one key => default lookup.
   *
   * The drift test iterates this.
   *
   * @return array<string, mixed>
   *   Setting key => canonical default value.
   */
  public static function schemaDefaults(): array {
    $defaults = self::toggleDefaults() + self::textAnimationDefaults();

    foreach (self::gatedSettings() as $gated) {
      $defaults += $gated;
    }

    return $defaults;
  }

}
