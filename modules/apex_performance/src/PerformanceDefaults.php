<?php

declare(strict_types=1);

namespace Drupal\apex_performance;

/**
 * Canonical default values for enum-valued performance theme settings.
 *
 * Single source of truth: the config schema default_value, the theme
 * settings form #default_value, and the PerformanceSettingsReader getString
 * fallbacks all resolve to the constants declared here. The schema YAML
 * cannot reference PHP, so PerformanceDefaultsDriftTest asserts each schema
 * default_value equals the matching constant.
 *
 * @package Drupal\apex_performance
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class PerformanceDefaults {

  /**
   * Speculation rules mode (prefetch or prerender).
   */
  public const SPECULATION_MODE = 'prefetch';

  /**
   * Speculation rules eagerness (conservative, moderate, eager).
   */
  public const SPECULATION_EAGERNESS = 'moderate';

  /**
   * Embed facade display mode (thumbnail, thumbnail_logo, logo, play).
   */
  public const EMBED_FACADES_DISPLAY = 'thumbnail';

  /**
   * Embed facade play button style (provider or minimal).
   */
  public const EMBED_FACADES_PLAY_STYLE = 'provider';

  /**
   * Maps each config schema key to its canonical default value.
   *
   * The drift test iterates this map.
   *
   * @var array<string, string>
   */
  public const SCHEMA_DEFAULTS = [
    'performance__speculation_rules_mode' => self::SPECULATION_MODE,
    'performance__speculation_rules_eagerness' => self::SPECULATION_EAGERNESS,
    'performance__embed_facades_display' => self::EMBED_FACADES_DISPLAY,
    'performance__embed_facades_play_style' => self::EMBED_FACADES_PLAY_STYLE,
  ];

  /**
   * Each gating toggle mapped to the settings it hides, and their defaults.
   *
   * A toggle must reset what it gates. '#states' is client-side only, so the
   * hidden inputs still POST and ThemeSettingsSubscriber restores these
   * values when the toggle is submitted off. The values are recoverable
   * theme configuration, so this resets rather than locks.
   *
   * The defaults match the schema's; PerformanceDefaultsDriftTest asserts
   * that key by key.
   *
   * @var array<string, array<string, string|bool>>
   */
  public const GATED_SETTINGS = [
    'performance__speculation_rules_on' => [
      'performance__speculation_rules_mode' => self::SPECULATION_MODE,
      'performance__speculation_rules_eagerness' => self::SPECULATION_EAGERNESS,
      'performance__speculation_rules_exclude' => '',
    ],
    'performance__resource_hints_on' => [
      'performance__resource_hints_origins' => '',
    ],
    'performance__embed_facades_on' => [
      'performance__embed_facades_youtube_on' => FALSE,
      'performance__embed_facades_vimeo_on' => FALSE,
      'performance__embed_facades_custom_selector' => '',
      'performance__embed_facades_display' => self::EMBED_FACADES_DISPLAY,
      'performance__embed_facades_play_style' => self::EMBED_FACADES_PLAY_STYLE,
    ],
  ];

}
