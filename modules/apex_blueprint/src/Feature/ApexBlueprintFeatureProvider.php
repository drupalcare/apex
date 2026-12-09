<?php

declare(strict_types=1);

namespace Drupal\apex_blueprint\Feature;

use Drupal\apex\Service\Feature\ApexFeatureProviderInterface;

/**
 * Declares apex_blueprint to the APEX Feature Registry.
 *
 * Apex_blueprint is the theme settings form coordinator. It builds the base
 * form structure and dispatches the event that other modules subscribe to.
 * It owns no settings keys of its own.
 *
 * @package Drupal\apex_blueprint\Feature
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class ApexBlueprintFeatureProvider implements ApexFeatureProviderInterface {

  /**
   * {@inheritdoc}
   */
  public function getModuleName(): string {
    return 'apex_blueprint';
  }

  /**
   * {@inheritdoc}
   */
  public function getLabel(): string {
    return 'Visual Page Blueprint';
  }

  /**
   * {@inheritdoc}
   */
  public function getDescription(): string {
    return 'Interactive visual map of theme regions and page structure.';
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
    return ['apex_blueprint/blueprint'];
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
    return 100;
  }

}
