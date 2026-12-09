<?php

declare(strict_types=1);

namespace Drupal\apex_animation\Feature;

use Drupal\apex\Service\Feature\ApexFeatureProviderInterface;

/**
 * Declares apex_animation to the APEX Feature Registry.
 *
 * @package Drupal\apex_animation\Feature
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class ApexAnimationFeatureProvider implements ApexFeatureProviderInterface {

  /**
   * {@inheritdoc}
   */
  public function getModuleName(): string {
    return 'apex_animation';
  }

  /**
   * {@inheritdoc}
   */
  public function getLabel(): string {
    return 'Animation';
  }

  /**
   * {@inheritdoc}
   */
  public function getDescription(): string {
    return 'Configure page load, scroll fade-in, view transitions, and region animations.';
  }

  /**
   * {@inheritdoc}
   */
  public function getSettingsKeys(): array {
    return [
      'animation__site_name',
      'animation__title',
      'animation__site_name_speed',
      'animation__title_speed',
      'animation__page_load_on',
      'animation__page_load_duration_value',
      'animation__scroll_opacity_on',
      'animation__scroll_opacity_fade_in_value',
      'animation__scroll_opacity_fade_out_value',
      'animation__scroll_opacity_zone_value',
      'animation__view_transitions_on',
      'animation__view_transitions_duration_value',
      'animation__region_top_border_on',
      'animation__region_top_border_width',
      'animation__region_top_border_style',
      'animation__region_top_border_color',
      'animation__region_top_border_radius',
      'animation__region_bottom_border_on',
      'animation__region_bottom_border_width',
      'animation__region_bottom_border_style',
      'animation__region_bottom_border_color',
      'animation__region_bottom_border_radius',
      'animation__region_footer_border_on',
      'animation__region_footer_border_width',
      'animation__region_footer_border_style',
      'animation__region_footer_border_color',
      'animation__region_footer_border_radius',
      'animation__region_top_hover_on',
      'animation__region_bottom_hover_on',
      'animation__region_footer_hover_on',
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function getLibraries(): array {
    return [
      'apex_animation/text-animation-base',
      'apex_animation/region-border',
      'apex_animation/region-hover',
      'apex_animation/page-load',
      'apex_animation/scroll-opacity',
      'apex_animation/view-transitions',
    ];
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
    return 50;
  }

}
