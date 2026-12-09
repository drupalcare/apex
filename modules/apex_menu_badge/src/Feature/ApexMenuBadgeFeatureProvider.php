<?php

declare(strict_types=1);

namespace Drupal\apex_menu_badge\Feature;

use Drupal\apex\Service\Feature\ApexFeatureProviderInterface;

/**
 * Declares apex_menu_badge to the APEX Feature Registry.
 *
 * Registers this module's settings key ownership, libraries, and form
 * ordering so the parent registry can expose a complete, accurate picture
 * of the APEX ecosystem without hardcoding sub-module knowledge.
 *
 * @package Drupal\apex_menu_badge\Feature
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class ApexMenuBadgeFeatureProvider implements ApexFeatureProviderInterface {

  /**
   * {@inheritdoc}
   */
  public function getModuleName(): string {
    return 'apex_menu_badge';
  }

  /**
   * {@inheritdoc}
   */
  public function getLabel(): string {
    return 'Menu Badge Settings';
  }

  /**
   * {@inheritdoc}
   */
  public function getDescription(): string {
    return 'Configure menu item badges with automatic expiration and styling.';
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
    return [
      'apex_menu_badge/badge-admin',
      'apex_menu_badge/badge-front',
    ];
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
    return 41;
  }

}
