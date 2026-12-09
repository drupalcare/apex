<?php

declare(strict_types=1);

namespace Drupal\apex_performance\Feature;

use Drupal\apex\Service\Feature\ApexFeatureProviderInterface;

/**
 * Declares apex_performance to the APEX Feature Registry.
 *
 * @package Drupal\apex_performance\Feature
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ApexPerformanceFeatureProvider implements ApexFeatureProviderInterface {

  /**
   * {@inheritdoc}
   */
  public function getModuleName(): string {
    return 'apex_performance';
  }

  /**
   * {@inheritdoc}
   */
  public function getLabel(): string {
    return 'Performance';
  }

  /**
   * {@inheritdoc}
   */
  public function getDescription(): string {
    return 'Centralized performance optimization: content visibility, speculation rules, resource hints, font metrics, embed facades.';
  }

  /**
   * {@inheritdoc}
   */
  public function getSettingsKeys(): array {
    return [
      'performance__content_visibility_on',
      'performance__sizes_auto_on',
      'performance__speculation_rules_on',
      'performance__speculation_rules_mode',
      'performance__speculation_rules_eagerness',
      'performance__speculation_rules_exclude',
      'performance__resource_hints_on',
      'performance__resource_hints_origins',
      'performance__font_metric_overrides_on',
      'performance__embed_facades_on',
      'performance__embed_facades_youtube_on',
      'performance__embed_facades_vimeo_on',
      'performance__embed_facades_custom_selector',
      'performance__embed_facades_display',
      'performance__embed_facades_play_style',
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function getLibraries(): array {
    return [
      'apex_performance/content-visibility',
      'apex_performance/embed-facade',
      'apex_performance/sizes-auto',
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
    return 39;
  }

}
