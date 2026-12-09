<?php

declare(strict_types=1);

namespace Drupal\apex_layout\Feature;

use Drupal\apex\Service\Feature\ApexFeatureProviderInterface;

/**
 * Declares apex_layout to the APEX Feature Registry.
 *
 * @package Drupal\apex_layout\Feature
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class ApexLayoutFeatureProvider implements ApexFeatureProviderInterface {

  /**
   * {@inheritdoc}
   */
  public function getModuleName(): string {
    return 'apex_layout';
  }

  /**
   * {@inheritdoc}
   */
  public function getLabel(): string {
    return 'Layout Settings';
  }

  /**
   * {@inheritdoc}
   */
  public function getDescription(): string {
    return 'Configure column layouts and per-content-type layout overrides.';
  }

  /**
   * {@inheritdoc}
   */
  public function getSettingsKeys(): array {
    return [
      'layout__header_collapse_breakpoint',
      'layout__top_collapse_breakpoint',
      'layout__main_collapse_breakpoint',
      'layout__bottom_collapse_breakpoint',
      'layout__footer_collapse_breakpoint',
      'layout__collapse_on',
      'layout__mobile_order',
      'layout__top_2col',
      'layout__top_3col',
      'layout__main_2col',
      'layout__main_3col',
      'layout__bottom_2col',
      'layout__bottom_3col',
      'layout__bottom_4col',
      'layout__footer_2col',
      'layout__footer_3col',
      'layout__per_type_top_on',
      'layout__per_type_main_on',
      'layout__per_type_bottom_on',
      'layout__per_type_footer_on',
      'layout__sidebar_collapse_on',
      'layout__sidebar_scroll_toggle_on',
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function getLibraries(): array {
    return [
      'apex_layout/sidebar-collapse',
      'apex_layout/sidebar-scroll-toggle',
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
    return 70;
  }

}
