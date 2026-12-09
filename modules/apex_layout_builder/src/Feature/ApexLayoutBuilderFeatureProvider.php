<?php

declare(strict_types=1);

namespace Drupal\apex_layout_builder\Feature;

use Drupal\apex\Service\Feature\ApexFeatureProviderInterface;

/**
 * Declares apex_layout_builder to the APEX Feature Registry.
 *
 * @package Drupal\apex_layout_builder\Feature
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ApexLayoutBuilderFeatureProvider implements ApexFeatureProviderInterface {

  /**
   * {@inheritdoc}
   */
  public function getModuleName(): string {
    return 'apex_layout_builder';
  }

  /**
   * {@inheritdoc}
   */
  public function getLabel(): string {
    return 'Layout Builder Layouts';
  }

  /**
   * {@inheritdoc}
   */
  public function getDescription(): string {
    return 'Pre-built CSS Grid layouts for Layout Builder with APEX design tokens.';
  }

  /**
   * {@inheritdoc}
   */
  public function getSettingsKeys(): array {
    return [
      'layout_builder__2col_collapse_breakpoint',
      'layout_builder__3col_collapse_breakpoint',
      'layout_builder__4col_collapse_breakpoint',
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function getLibraries(): array {
    return [
      'apex_layout_builder/layouts',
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
    return 60;
  }

}
