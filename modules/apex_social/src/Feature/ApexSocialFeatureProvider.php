<?php

declare(strict_types=1);

namespace Drupal\apex_social\Feature;

use Drupal\apex\Service\Feature\ApexFeatureProviderInterface;

/**
 * Declares apex_social to the APEX Feature Registry.
 *
 * Apex_social settings are stored in block plugin config
 * (block.settings.apex_social_icons), not theme settings keys.
 *
 * @package Drupal\apex_social\Feature
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class ApexSocialFeatureProvider implements ApexFeatureProviderInterface {

  /**
   * {@inheritdoc}
   */
  public function getModuleName(): string {
    return 'apex_social';
  }

  /**
   * {@inheritdoc}
   */
  public function getLabel(): string {
    return 'Social Icons';
  }

  /**
   * {@inheritdoc}
   */
  public function getDescription(): string {
    return 'Configure social icon links and block display.';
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
    // The icon and icons SDCs are attached by core at render time; the admin
    // library is attached from the block config form.
    return [];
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
    return 50;
  }

}
