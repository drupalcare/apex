<?php

declare(strict_types=1);

namespace Drupal\apex_back_to_top\Feature;

use Drupal\apex\Service\Feature\ApexFeatureProviderInterface;

/**
 * Declares apex_back_to_top to the APEX Feature Registry.
 *
 * @package Drupal\apex_back_to_top\Feature
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class ApexBackToTopFeatureProvider implements ApexFeatureProviderInterface {

  /**
   * {@inheritdoc}
   */
  public function getModuleName(): string {
    return 'apex_back_to_top';
  }

  /**
   * {@inheritdoc}
   */
  public function getLabel(): string {
    return 'Back to Top';
  }

  /**
   * {@inheritdoc}
   */
  public function getDescription(): string {
    return 'Configure the back-to-top button with scroll progress and appearance.';
  }

  /**
   * {@inheritdoc}
   */
  public function getSettingsKeys(): array {
    return [
      'back_to_top__progress_on',
      'back_to_top__disable_authenticated_on',
      'back_to_top__hide_below_width_value',
      'back_to_top__scroll_threshold_value',
      'back_to_top__position',
      'back_to_top__shape',
      'back_to_top__style',
      'back_to_top__icon',
      'back_to_top__margin_vertical_value',
      'back_to_top__margin_horizontal_value',
      'back_to_top__scroll_duration_value',
      'back_to_top__button_size_value',
      'back_to_top__border_size_value',
      'back_to_top__icon_size_value',
      'back_to_top__progress_size_value',
      'back_to_top__background_color',
      'back_to_top__border_color',
      'back_to_top__icon_color',
      'back_to_top__progress_color',
      'back_to_top__hover_color',
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function getLibraries(): array {
    // The button asset is the SDC-generated library
    // core/components.apex_back_to_top--button.
    return [];
  }

  /**
   * {@inheritdoc}
   */
  public function getDependencies(): array {
    return [];
  }

  /**
   * {@inheritdoc}
   */
  public function getFormWeight(): int {
    return 37;
  }

}
