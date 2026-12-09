<?php

declare(strict_types=1);

namespace Drupal\apex_theme_settings\Feature;

use Drupal\apex\Service\Feature\ApexFeatureProviderInterface;

/**
 * Declares apex_theme_settings to the APEX Feature Registry.
 *
 * Apex_theme_settings is the theme settings form coordinator. It builds
 * the base form structure and dispatches the event that all other modules
 * subscribe to. It owns the theme_settings__* namespace for shared branding
 * settings (e.g. theme_settings__header_logo_alt).
 *
 * @package Drupal\apex_theme_settings\Feature
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class ApexThemeSettingsFeatureProvider implements ApexFeatureProviderInterface {

  /**
   * {@inheritdoc}
   */
  public function getModuleName(): string {
    return 'apex_theme_settings';
  }

  /**
   * {@inheritdoc}
   */
  public function getLabel(): string {
    return 'APEX Theme Settings';
  }

  /**
   * {@inheritdoc}
   */
  public function getDescription(): string {
    return 'Coordinator for APEX theme settings form and region structure.';
  }

  /**
   * {@inheritdoc}
   */
  public function getSettingsKeys(): array {
    return [
      'theme_settings__header_logo_alt',
      'theme_settings__front_site_name_h1_on',
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function getLibraries(): array {
    return ['apex_theme_settings/admin-form'];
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
    return 0;
  }

}
