<?php

declare(strict_types=1);

namespace Drupal\apex_injector\Feature;

use Drupal\apex\Service\Feature\ApexFeatureProviderInterface;

/**
 * Declares apex_injector to the APEX Feature Registry.
 *
 * @package Drupal\apex_injector\Feature
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class ApexInjectorFeatureProvider implements ApexFeatureProviderInterface {

  /**
   * {@inheritdoc}
   */
  public function getModuleName(): string {
    return 'apex_injector';
  }

  /**
   * {@inheritdoc}
   */
  public function getLabel(): string {
    return 'Custom Code';
  }

  /**
   * {@inheritdoc}
   */
  public function getDescription(): string {
    return 'Add custom CSS and JavaScript to the theme.';
  }

  /**
   * {@inheritdoc}
   */
  public function getSettingsKeys(): array {
    return [
      'injector__css_inline_on',
      'injector__css_dynamic_on',
      'injector__js_dynamic_on',
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function getLibraries(): array {
    return ['apex_injector/css-dynamic', 'apex_injector/js-dynamic'];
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
    return 65;
  }

}
