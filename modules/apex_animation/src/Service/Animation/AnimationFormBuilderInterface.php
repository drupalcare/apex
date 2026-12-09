<?php

declare(strict_types=1);

namespace Drupal\apex_animation\Service\Animation;

/**
 * Interface for Animation Form Builder service.
 *
 * Provides form elements for text and region animation theme settings.
 *
 * @package Drupal\apex_animation\Service\Animation
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface AnimationFormBuilderInterface {

  /**
   * Builds the site name animation select element.
   *
   * @param mixed $defaultValue
   *   The current/default value for the field.
   *
   * @return array<string, mixed>
   *   A form element array for the select field.
   */
  public function buildSiteNameAnimationSelect(mixed $defaultValue = NULL): array;

  /**
   * Builds the page title animation select element.
   *
   * @param mixed $defaultValue
   *   The current/default value for the field.
   *
   * @return array<string, mixed>
   *   A form element array for the select field.
   */
  public function buildPageTitleAnimationSelect(mixed $defaultValue = NULL): array;

  /**
   * Builds the animation speed select element.
   *
   * @param mixed $defaultValue
   *   The current/default value for the field.
   *
   * @return array<string, mixed>
   *   A form element array for the select field.
   */
  public function buildAnimationSpeedSelect(mixed $defaultValue = NULL): array;

}
