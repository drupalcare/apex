<?php

declare(strict_types=1);

namespace Drupal\apex_menu_icon\Feature;

use Drupal\apex\Service\Feature\ApexFeatureProviderInterface;

/**
 * Declares apex_menu_icon to the APEX Feature Registry.
 *
 * Registers this module's settings key ownership, libraries, and form
 * ordering so the parent registry can expose a complete, accurate picture
 * of the APEX ecosystem without hardcoding sub-module knowledge.
 *
 * @package Drupal\apex_menu_icon\Feature
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class ApexMenuIconFeatureProvider implements ApexFeatureProviderInterface {

  /**
   * {@inheritdoc}
   */
  public function getModuleName(): string {
    return 'apex_menu_icon';
  }

  /**
   * {@inheritdoc}
   */
  public function getLabel(): string {
    return 'Menu Icon Settings';
  }

  /**
   * {@inheritdoc}
   */
  public function getDescription(): string {
    return 'Configure SVG icons for menu items with position and size options.';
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
      'apex_menu_icon/icon-admin',
      'apex_menu_icon/icon-front',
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
    return 42;
  }

}
