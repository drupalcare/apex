<?php

declare(strict_types=1);

namespace Drupal\apex_menu\Feature;

use Drupal\apex\Service\Feature\ApexFeatureProviderInterface;

/**
 * Declares apex_menu to the APEX Feature Registry.
 *
 * Registers this module's settings key ownership, libraries, and form
 * ordering so the parent registry can expose a complete, accurate picture
 * of the APEX ecosystem without hardcoding sub-module knowledge.
 *
 * @package Drupal\apex_menu\Feature
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class ApexMenuFeatureProvider implements ApexFeatureProviderInterface {

  /**
   * {@inheritdoc}
   */
  public function getModuleName(): string {
    return 'apex_menu';
  }

  /**
   * {@inheritdoc}
   */
  public function getLabel(): string {
    return 'Menu Settings';
  }

  /**
   * {@inheritdoc}
   */
  public function getDescription(): string {
    return 'Configure menu animations and behavior.';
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
    // Representative public libraries; apex_menu has many (admin, menu-core,
    // type-*, etc.).
    return [
      'apex_menu/admin',
      'apex_menu/menu-core',
      'apex_menu/type-mega',
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function getDependencies(): array {
    // Menu settings appear after layout settings in the theme form.
    return ['apex_layout'];
  }

  /**
   * {@inheritdoc}
   */
  public function getFormWeight(): int {
    return 40;
  }

}
