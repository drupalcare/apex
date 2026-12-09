<?php

declare(strict_types=1);

namespace Drupal\apex_animation\Service\Animation;

/**
 * Interface for Animation Attacher service.
 *
 * Handles attaching animation libraries based on theme settings with
 * smart deduplication to prevent the same gradient from being loaded twice.
 *
 * @package Drupal\apex_animation\Service\Animation
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface AnimationAttacherInterface {

  /**
   * Theme setting key for site name animation.
   */
  public const SETTING_SITE_NAME_ANIMATION = 'animation__site_name';

  /**
   * Theme setting key for page title animation.
   */
  public const SETTING_PAGE_TITLE_ANIMATION = 'animation__title';

  /**
   * Theme setting key prefix for region animations.
   */
  public const SETTING_REGION_PREFIX = 'animation__region_';

  /**
   * Theme setting key suffix for region border animation.
   */
  public const SETTING_REGION_BORDER_SUFFIX = '_border_on';

  /**
   * Theme setting key suffix for region hover animation.
   */
  public const SETTING_REGION_HOVER_SUFFIX = '_hover_on';

  /**
   * Theme setting key for page load animation.
   */
  public const SETTING_PAGE_LOAD = 'animation__page_load_on';

  /**
   * Theme setting key for scroll opacity animation.
   */
  public const SETTING_SCROLL_OPACITY = 'animation__scroll_opacity_on';

  /**
   * Theme setting key for view transitions.
   */
  public const SETTING_VIEW_TRANSITIONS = 'animation__view_transitions_on';

  /**
   * Attaches all animation libraries based on theme settings.
   *
   * @param array<string, mixed> $attachments
   *   The page attachments array to modify.
   */
  public function attachAnimations(array &$attachments): void;

  /**
   * Gets the list of unique gradient animations to attach.
   *
   * Prevents duplicate attachment when the same gradient is selected
   * for both site name and page title animations.
   *
   * @return array<string>
   *   Array of unique gradient names (e.g., 'aurora-wave', 'cosmic-drift').
   */
  public function getSelectedGradients(): array;

  /**
   * Returns the valid site-name and page-title animation classes.
   *
   * A stored value becomes a body class and names a library, so only an
   * `animate-site-<slug>` or `animate-title-<slug>` value whose slug is in
   * AnimationOptionsProviderInterface::ANIMATION_TYPES is returned; anything
   * else, including a value imported by config, is dropped.
   *
   * @return list<string>
   *   The classes to add to <body>, at most one per setting.
   */
  public function getAnimationClasses(): array;

  /**
   * Checks if region border animation is enabled.
   *
   * @return bool
   *   TRUE if any region has border animation enabled.
   */
  public function hasRegionBorderAnimation(): bool;

  /**
   * Checks if region hover animation is enabled.
   *
   * @return bool
   *   TRUE if any region has hover animation enabled.
   */
  public function hasRegionHoverAnimation(): bool;

  /**
   * Checks if page load animation is enabled.
   *
   * @return bool
   *   TRUE if page load animation is enabled.
   */
  public function hasPageLoadAnimation(): bool;

  /**
   * Checks if scroll opacity animation is enabled.
   *
   * @return bool
   *   TRUE if scroll opacity animation is enabled.
   */
  public function hasScrollOpacityAnimation(): bool;

  /**
   * Checks if view transitions are enabled.
   *
   * @return bool
   *   TRUE if view transitions are enabled.
   */
  public function hasViewTransitions(): bool;

}
