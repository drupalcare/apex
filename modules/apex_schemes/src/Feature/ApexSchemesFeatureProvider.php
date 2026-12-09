<?php

declare(strict_types=1);

namespace Drupal\apex_schemes\Feature;

use Drupal\apex\Service\Feature\ApexFeatureProviderInterface;

/**
 * Declares apex_schemes to the APEX Feature Registry.
 *
 * Apex_schemes uses config entities (apex_schemes.rule.*) for its primary
 * data, but also persists schemes__active to theme settings so the selected
 * scheme survives page loads.
 *
 * @package Drupal\apex_schemes\Feature
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class ApexSchemesFeatureProvider implements ApexFeatureProviderInterface {

  /**
   * {@inheritdoc}
   */
  public function getModuleName(): string {
    return 'apex_schemes';
  }

  /**
   * {@inheritdoc}
   */
  public function getLabel(): string {
    return 'Color Schemes';
  }

  /**
   * {@inheritdoc}
   */
  public function getDescription(): string {
    return 'Apply predefined or custom color schemes.';
  }

  /**
   * {@inheritdoc}
   */
  public function getSettingsKeys(): array {
    return [
      'schemes__active',
      'schemes__ground_set',
      'schemes__mode',
    ];
  }

  /**
   * {@inheritdoc}
   *
   * Scheme-specific libraries are built dynamically via
   * hook_library_info_build().
   */
  public function getLibraries(): array {
    // The picker ships as the apex_schemes:picker SDC, which core attaches
    // itself; apex_schemes/admin is the admin-only CSS. Per-scheme libraries
    // are built dynamically via hook_library_info_build().
    return ['apex_schemes/admin'];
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
    return 90;
  }

}
