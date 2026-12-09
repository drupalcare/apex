<?php

declare(strict_types=1);

namespace Drupal\apex_tabs\Feature;

use Drupal\apex\Service\Feature\ApexFeatureProviderInterface;

/**
 * Declares apex_tabs to the APEX Feature Registry.
 *
 * @package Drupal\apex_tabs\Feature
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ApexTabsFeatureProvider implements ApexFeatureProviderInterface {

  /**
   * {@inheritdoc}
   */
  public function getModuleName(): string {
    return 'apex_tabs';
  }

  /**
   * {@inheritdoc}
   */
  public function getLabel(): string {
    return 'Tab Styles';
  }

  /**
   * {@inheritdoc}
   */
  public function getDescription(): string {
    return 'Eight visual styles for Drupal local task tabs with per-tab-type color coding and icons.';
  }

  /**
   * {@inheritdoc}
   */
  public function getSettingsKeys(): array {
    return [
      'tabs__style_value',
      'tabs__secondary_style_value',
      'tabs__align_value',
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function getLibraries(): array {
    return [
      'apex_tabs/base',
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
    return 55;
  }

}
