<?php

declare(strict_types=1);

namespace Drupal\apex_typography\Feature;

use Drupal\apex\Service\Feature\ApexFeatureProviderInterface;

/**
 * Declares apex_typography to the APEX Feature Registry.
 *
 * @package Drupal\apex_typography\Feature
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class ApexTypographyFeatureProvider implements ApexFeatureProviderInterface {

  /**
   * {@inheritdoc}
   */
  public function getModuleName(): string {
    return 'apex_typography';
  }

  /**
   * {@inheritdoc}
   */
  public function getLabel(): string {
    return 'Typography';
  }

  /**
   * {@inheritdoc}
   */
  public function getDescription(): string {
    return 'Configure font sizes, Google Fonts, and reading mode.';
  }

  /**
   * {@inheritdoc}
   */
  public function getSettingsKeys(): array {
    return [
      'typography__base_size_value',
      'typography__base_size_unit',
      'typography__line_height',
      'typography__site_name_font_size_sm',
      'typography__site_name_font_size_lg',
      'typography__site_name_unit',
      'typography__title_font_size_sm',
      'typography__title_font_size_lg',
      'typography__title_unit',
      'typography__fluid_auto_on',
      'typography__site_name_auto_on',
      'typography__title_auto_on',
      'typography__date_format',
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function getLibraries(): array {
    // None: the dimension fields are driven by the shared admin behavior in
    // apex/admin-settings, so this module ships no admin library of its own.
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
    return 55;
  }

}
