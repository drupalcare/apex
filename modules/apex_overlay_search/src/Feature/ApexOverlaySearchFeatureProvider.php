<?php

declare(strict_types=1);

namespace Drupal\apex_overlay_search\Feature;

use Drupal\apex\Service\Feature\ApexFeatureProviderInterface;

/**
 * Declares apex_overlay_search to the APEX Feature Registry.
 *
 * @package Drupal\apex_overlay_search\Feature
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class ApexOverlaySearchFeatureProvider implements ApexFeatureProviderInterface {

  /**
   * {@inheritdoc}
   */
  public function getModuleName(): string {
    return 'apex_overlay_search';
  }

  /**
   * {@inheritdoc}
   */
  public function getLabel(): string {
    return 'Search Overlay';
  }

  /**
   * {@inheritdoc}
   */
  public function getDescription(): string {
    return 'Configure slide-down search overlay with triggers, animation, and accessibility options.';
  }

  /**
   * {@inheritdoc}
   */
  public function getSettingsKeys(): array {
    return [
      'overlay_search__use_default_trigger',
      'overlay_search__custom_triggers',
      'overlay_search__trigger_svg',
      'overlay_search__animation_duration',
      'overlay_search__close_on_escape',
      'overlay_search__close_on_outside_click',
      'overlay_search__focus_trap',
      'overlay_search__announce_to_screen_readers',
      'overlay_search__return_focus_on_close',
      'overlay_search__auto_focus_input',
      'overlay_search__content_max_width_value',
      'overlay_search__content_max_width_unit',
      'overlay_search__content_max_height_value',
      'overlay_search__content_max_height_unit',
      'overlay_search__content_margin_top_value',
      'overlay_search__content_margin_top_unit',
      'overlay_search__z_index',
      'overlay_search__background_opacity',
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function getLibraries(): array {
    // Admin behavior comes from apex/admin-settings (the shared dimension
    // field), so this module ships no admin library of its own.
    return ['apex_overlay_search/overlay'];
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
    return 36;
  }

}
