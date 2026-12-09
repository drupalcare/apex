<?php

declare(strict_types=1);

namespace Drupal\apex_off_canvas\Service\OffCanvas;

/**
 * Interface for off-canvas configuration service.
 *
 * Provides methods for retrieving off-canvas configuration settings
 * and generating CSS variables for the off-canvas navigation menu.
 *
 * @package Drupal\apex_off_canvas\Service\OffCanvas
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface OffCanvasConfigInterface {

  /**
   * Default off-canvas position.
   */
  public const DEFAULT_POSITION = 'right';

  /**
   * Default animation speed in milliseconds.
   */
  public const DEFAULT_ANIMATION_SPEED = 400;

  /**
   * Default z-index value.
   */
  public const DEFAULT_ZINDEX = 5001;

  /**
   * Default minimum width for small screens.
   */
  public const DEFAULT_WIDTH_SM_MIN = 288;

  /**
   * Default maximum width for small screens.
   */
  public const DEFAULT_WIDTH_SM_MAX = 352;

  /**
   * Default minimum width for large screens.
   */
  public const DEFAULT_WIDTH_LG_MIN = 400;

  /**
   * Default maximum width for large screens.
   */
  public const DEFAULT_WIDTH_LG_MAX = 576;

  /**
   * Gets the off-canvas position setting.
   *
   * @return string
   *   The position: 'left' or 'right'.
   */
  public function getPosition(): string;

  /**
   * Gets the animation speed setting.
   *
   * @return int
   *   The animation duration in milliseconds.
   */
  public function getAnimationSpeed(): int;

  /**
   * Gets the z-index setting.
   *
   * @return int
   *   The z-index value.
   */
  public function getZindex(): int;

  /**
   * Gets the minimum width for small screens.
   *
   * @return int
   *   The width in pixels.
   */
  public function getWidthSmMin(): int;

  /**
   * Gets the maximum width for small screens.
   *
   * @return int
   *   The width in pixels.
   */
  public function getWidthSmMax(): int;

  /**
   * Gets the minimum width for large screens.
   *
   * @return int
   *   The width in pixels.
   */
  public function getWidthLgMin(): int;

  /**
   * Gets the maximum width for large screens.
   *
   * @return int
   *   The width in pixels.
   */
  public function getWidthLgMax(): int;

  /**
   * Gets all off-canvas configuration as an array.
   *
   * @return array{
   *   position: string,
   *   animation_speed: int,
   *   zindex: int,
   *   width_sm_min: int,
   *   width_sm_max: int,
   *   width_lg_min: int,
   *   width_lg_max: int,
   *   }
   *   Configuration array with keys:
   *   - position: (string) 'left' or 'right'
   *   - animation_speed: (int) Duration in ms
   *   - zindex: (int) Z-index value
   *   - width_sm_min: (int) Min width small screens (px)
   *   - width_sm_max: (int) Max width small screens (px)
   *   - width_lg_min: (int) Min width large screens (px)
   *   - width_lg_max: (int) Max width large screens (px)
   */
  public function getAllSettings(): array;

}
