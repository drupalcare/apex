<?php

declare(strict_types=1);

namespace Drupal\apex_display\Feature;

use Drupal\apex\Service\Feature\ApexFeatureProviderInterface;

/**
 * Declares apex_display to the APEX Feature Registry.
 *
 * @package Drupal\apex_display\Feature
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class ApexDisplayFeatureProvider implements ApexFeatureProviderInterface {

  /**
   * {@inheritdoc}
   */
  public function getModuleName(): string {
    return 'apex_display';
  }

  /**
   * {@inheritdoc}
   */
  public function getLabel(): string {
    return 'Region Visibility';
  }

  /**
   * {@inheritdoc}
   */
  public function getDescription(): string {
    return 'Control when regions are displayed (all pages, home only, etc.).';
  }

  /**
   * {@inheritdoc}
   */
  public function getSettingsKeys(): array {
    return [
      'display__top_visibility',
      'display__bottom_visibility',
      'display__footer_visibility',
      'display__highlight_visibility',
      'display__hero_visibility',
      'display__file_extensions_on',
      'display__clickable_images_on',
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function getLibraries(): array {
    // Region visibility is settings-only; the display enhancements each ship
    // a library, lazily attached in the theme when their setting is on.
    return [
      'apex_display/file-extensions',
      'apex_display/clickable-images',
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
    return 45;
  }

}
