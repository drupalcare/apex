<?php

declare(strict_types=1);

namespace Drupal\apex_responsive_image\Feature;

use Drupal\apex\Service\Feature\ApexFeatureProviderInterface;

/**
 * Declares apex_responsive_image to the APEX Feature Registry.
 *
 * @package Drupal\apex_responsive_image\Feature
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ApexResponsiveImageFeatureProvider implements ApexFeatureProviderInterface {

  /**
   * {@inheritdoc}
   */
  public function getModuleName(): string {
    return 'apex_responsive_image';
  }

  /**
   * {@inheritdoc}
   */
  public function getLabel(): string {
    return 'Responsive Images';
  }

  /**
   * {@inheritdoc}
   */
  public function getDescription(): string {
    return 'Layout-aware responsive image sizing based on region slot widths.';
  }

  /**
   * {@inheritdoc}
   */
  public function getSettingsKeys(): array {
    return [];
  }

  /**
   * {@inheritdoc}
   */
  public function getLibraries(): array {
    return [];
  }

  /**
   * {@inheritdoc}
   */
  public function getDependencies(): array {
    return ['apex_layout', 'apex_width'];
  }

  /**
   * {@inheritdoc}
   */
  public function getFormWeight(): int {
    return 90;
  }

}
