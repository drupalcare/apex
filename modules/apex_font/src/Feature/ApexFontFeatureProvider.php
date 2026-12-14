<?php

declare(strict_types=1);

namespace Drupal\apex_font\Feature;

use Drupal\apex\Service\Feature\ApexFeatureProviderInterface;

/**
 * Declares apex_font to the APEX Feature Registry.
 *
 * @package Drupal\apex_font\Feature
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class ApexFontFeatureProvider implements ApexFeatureProviderInterface {

  /**
   * {@inheritdoc}
   */
  public function getModuleName(): string {
    return 'apex_font';
  }

  /**
   * {@inheritdoc}
   */
  public function getLabel(): string {
    return 'Libraries & Fonts';
  }

  /**
   * {@inheritdoc}
   */
  public function getDescription(): string {
    return 'Configure Google Fonts, Font Awesome, and custom font options.';
  }

  /**
   * {@inheritdoc}
   */
  public function getSettingsKeys(): array {
    return [
      'font__awesome',
      'font__global_local_on',
      'font__heading_local_on',
      'font__special_local_on',
      'font__site_name_local_on',
      'font__title_local_on',
      'font__global',
      'font__heading',
      'font__site_name',
      'font__title',
      'font__special',
      'font__import_url_1',
      'font__import_url_2',
      'font__import_url_3',
      'font__awesome_local_on',
      'font__material_symbols',
      'font__material_symbols_local_on',
      'font__awesome_preload_on',
      'font__material_symbols_preload_on',
      'font__global_preload_on',
      'font__heading_preload_on',
      'font__special_preload_on',
      'font__site_name_preload_on',
      'font__title_preload_on',
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function getLibraries(): array {
    return ['apex_font/base'];
  }

  /**
   * {@inheritdoc}
   */
  public function getDependencies(): array {
    return ['apex_typography'];
  }

  /**
   * {@inheritdoc}
   */
  public function getFormWeight(): int {
    return 65;
  }

}
