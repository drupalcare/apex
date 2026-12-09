<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit\Service\Feature;

use Drupal\apex\Service\Feature\ApexFeatureProviderBase;

/**
 * Minimal concrete provider for testing ApexFeatureProviderBase defaults.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ConcreteFeatureProvider extends ApexFeatureProviderBase {

  /**
   * {@inheritdoc}
   */
  public function getModuleName(): string {
    return 'apex_example';
  }

  /**
   * {@inheritdoc}
   */
  public function getLabel(): string {
    return 'Example';
  }

  /**
   * {@inheritdoc}
   */
  public function getDescription(): string {
    return 'An example feature.';
  }

  /**
   * {@inheritdoc}
   */
  public function getSettingsKeys(): array {
    return ['example__on'];
  }

}
