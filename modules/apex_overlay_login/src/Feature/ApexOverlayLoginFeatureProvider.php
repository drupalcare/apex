<?php

declare(strict_types=1);

namespace Drupal\apex_overlay_login\Feature;

use Drupal\apex\Service\Feature\ApexFeatureProviderInterface;

/**
 * Declares apex_overlay_login to the APEX Feature Registry.
 *
 * Apex_overlay_login has no theme settings keys and no form subscriber.
 * It is registered so templates can use apex_modules.apex_overlay_login
 * to conditionally attach its library.
 *
 * @package Drupal\apex_overlay_login\Feature
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class ApexOverlayLoginFeatureProvider implements ApexFeatureProviderInterface {

  /**
   * {@inheritdoc}
   */
  public function getModuleName(): string {
    return 'apex_overlay_login';
  }

  /**
   * {@inheritdoc}
   */
  public function getLabel(): string {
    return 'Login Overlay';
  }

  /**
   * {@inheritdoc}
   */
  public function getDescription(): string {
    return 'Slide-down login overlay for frontend user authentication.';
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
    return ['apex_overlay_login/overlay'];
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
