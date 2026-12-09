<?php

declare(strict_types=1);

namespace Drupal\apex_toast\Feature;

use Drupal\apex\Service\Feature\ApexFeatureProviderInterface;

/**
 * Declares apex_toast to the APEX Feature Registry.
 *
 * @package Drupal\apex_toast\Feature
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ApexToastFeatureProvider implements ApexFeatureProviderInterface {

  /**
   * {@inheritdoc}
   */
  public function getModuleName(): string {
    return 'apex_toast';
  }

  /**
   * {@inheritdoc}
   */
  public function getLabel(): string {
    return 'Toast Notifications';
  }

  /**
   * {@inheritdoc}
   */
  public function getDescription(): string {
    return 'Converts status messages into auto-dismissing toast notifications.';
  }

  /**
   * {@inheritdoc}
   */
  public function getSettingsKeys(): array {
    return [
      'toast__enabled_on',
      'toast__position_value',
      'toast__delay_value',
      'toast__max_visible_value',
      'toast__animation_value',
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function getLibraries(): array {
    return [
      'apex_toast/toast',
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
    return 55;
  }

}
