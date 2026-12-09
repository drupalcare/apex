<?php

declare(strict_types=1);

namespace Drupal\apex_off_canvas\Service\OffCanvas;

/**
 * Interface for off-canvas form builder service.
 *
 * Provides methods for building theme settings form elements
 * for the off-canvas navigation menu configuration.
 *
 * @package Drupal\apex_off_canvas\Service\OffCanvas
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface OffCanvasFormBuilderInterface {

  /**
   * Builds the position select form element.
   *
   * @param string|null $defaultValue
   *   The default value.
   *
   * @return array<string, mixed>
   *   Form API render array.
   */
  public function buildPositionSelect(?string $defaultValue = NULL): array;

  /**
   * Builds the animation speed form element.
   *
   * @param int|null $defaultValue
   *   The default value in milliseconds.
   *
   * @return array<string, mixed>
   *   Form API render array.
   */
  public function buildAnimationSpeedField(?int $defaultValue = NULL): array;

  /**
   * Builds the z-index form element.
   *
   * @param int|null $defaultValue
   *   The default z-index value.
   *
   * @return array<string, mixed>
   *   Form API render array.
   */
  public function buildZindexField(?int $defaultValue = NULL): array;

  /**
   * Builds the width settings fieldset for small screens.
   *
   * @param int|null $minDefault
   *   Default minimum width.
   * @param int|null $maxDefault
   *   Default maximum width.
   *
   * @return array<string, mixed>
   *   Form API render array.
   */
  public function buildWidthSmallFieldset(?int $minDefault = NULL, ?int $maxDefault = NULL): array;

  /**
   * Builds the width settings fieldset for large screens.
   *
   * @param int|null $minDefault
   *   Default minimum width.
   * @param int|null $maxDefault
   *   Default maximum width.
   *
   * @return array<string, mixed>
   *   Form API render array.
   */
  public function buildWidthLargeFieldset(?int $minDefault = NULL, ?int $maxDefault = NULL): array;

}
