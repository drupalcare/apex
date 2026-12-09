<?php

declare(strict_types=1);

namespace Drupal\apex_off_canvas\Feature;

use Drupal\apex\Service\Feature\ApexFeatureProviderInterface;

/**
 * Declares apex_off_canvas to the APEX Feature Registry.
 *
 * @package Drupal\apex_off_canvas\Feature
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class ApexOffCanvasFeatureProvider implements ApexFeatureProviderInterface {

  /**
   * {@inheritdoc}
   */
  public function getModuleName(): string {
    return 'apex_off_canvas';
  }

  /**
   * {@inheritdoc}
   */
  public function getLabel(): string {
    return 'Off-Canvas Settings';
  }

  /**
   * {@inheritdoc}
   */
  public function getDescription(): string {
    return 'Configure off-canvas navigation position, animation, and width.';
  }

  /**
   * {@inheritdoc}
   */
  public function getSettingsKeys(): array {
    return [
      'off_canvas__position',
      'off_canvas__animation_speed',
      'off_canvas__zindex',
      'off_canvas__width_sm_min',
      'off_canvas__width_sm_max',
      'off_canvas__width_lg_min',
      'off_canvas__width_lg_max',
      'off_canvas__trigger_svg',
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function getLibraries(): array {
    return ['apex_off_canvas/offcanvas'];
  }

  /**
   * {@inheritdoc}
   */
  public function getDependencies(): array {
    return ['apex_menu'];
  }

  /**
   * {@inheritdoc}
   */
  public function getFormWeight(): int {
    return 35;
  }

}
