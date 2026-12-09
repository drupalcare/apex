<?php

declare(strict_types=1);

namespace Drupal\apex_animation\Service\Animation;

/**
 * Interface for Animation Options Provider service.
 *
 * Provides all animation option definitions used in theme settings forms.
 * This centralizes animation configuration options for consistent use
 * across the APEX theme ecosystem.
 *
 * @package Drupal\apex_animation\Service\Animation
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface AnimationOptionsProviderInterface {

  /**
   * Animation types available.
   */
  public const ANIMATION_TYPES = [
    'aurora-wave',
    'cosmic-drift',
    'dreamy-bloom',
    'echo-pulse',
    'electric-surge',
    'gliding-letters',
    'gravity-defy',
    'holographic-spin',
    'moonlight-dance',
    'mystic-fade',
    'phoenix-rise',
    'quantum-leap',
    'rhythmic-slide',
    'sapphire-zoom',
    'serene-float',
    'shimmering-wave',
    'solar-flare',
    'starry-glide',
    'swirling-entrance',
    'timeless-flip',
    'velvet-slide',
    'whisper-fade',
    'whispering-shadows',
    'zen-rotation',
  ];

  /**
   * Grouped regions that support border and hover animations.
   *
   * The `main` container is excluded: border animation does not apply to
   * sidebars. The hook and the settings-form subscriber both consume this.
   *
   * @var array<int, string>
   */
  public const ANIMATED_REGIONS = ['top', 'bottom', 'footer'];

  /**
   * Border-style keywords the animated border accepts.
   *
   * Four of the nine CSS allows: `groove`, `ridge`, `inset` and `outset`
   * paint a 3D bevel the animated border replaces, and `hidden`/`none` leave
   * nothing to animate. The form's `#options` and the render hook's allowlist
   * both derive from this.
   *
   * @var list<string>
   */
  public const REGION_BORDER_STYLES = ['solid', 'dashed', 'dotted', 'double'];

  /**
   * Text-animation speeds the two speed selects accept.
   *
   * The stored value is concatenated into an `--apex-animation-*-speed`
   * custom property, so it is allowlisted at render against this set. The
   * default member is
   * {@see \Drupal\apex_animation\ApexAnimationDefaults::TEXT_ANIMATION_SPEED}.
   *
   * @var list<string>
   */
  public const ANIMATION_SPEEDS = ['15s', '10s', '5s', '3s'];

  /**
   * Gets site name animation options.
   *
   * @return array<string, string|\Drupal\Core\StringTranslation\TranslatableMarkup>
   *   An array of animation options with CSS class keys and labels.
   *   Example: ['animate-site-aurora-wave' => 'Aurora Wave'].
   */
  public function getSiteNameAnimationOptions(): array;

  /**
   * Gets page title animation options.
   *
   * @return array<string, string|\Drupal\Core\StringTranslation\TranslatableMarkup>
   *   An array of animation options with CSS class keys and labels.
   *   Example: ['animate-title-aurora-wave' => 'Aurora Wave'].
   */
  public function getPageTitleAnimationOptions(): array;

  /**
   * Gets animation speed options.
   *
   * @return array<string, string|\Drupal\Core\StringTranslation\TranslatableMarkup>
   *   An array of speed options with duration values as keys.
   */
  public function getAnimationSpeedOptions(): array;

  /**
   * Gets all animation type labels.
   *
   * @return array<string, string|\Drupal\Core\StringTranslation\TranslatableMarkup>
   *   An array with animation slug as key and human-readable label as value.
   */
  public function getAnimationLabels(): array;

  /**
   * Gets the CSS class prefix for site name animations.
   *
   * @return string
   *   The CSS class prefix.
   */
  public function getSiteNamePrefix(): string;

  /**
   * Gets the CSS class prefix for page title animations.
   *
   * @return string
   *   The CSS class prefix.
   */
  public function getPageTitlePrefix(): string;

}
