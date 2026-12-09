<?php

declare(strict_types=1);

namespace Drupal\apex_patterns\Feature;

use Drupal\apex\Service\Feature\ApexFeatureProviderInterface;

/**
 * Declares apex_patterns to the APEX Feature Registry.
 *
 * Apex_patterns owns a library of ready-made sections and the public page that
 * shows them. It stores no settings.
 *
 * @package Drupal\apex_patterns\Feature
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ApexPatternsFeatureProvider implements ApexFeatureProviderInterface {

  /**
   * {@inheritdoc}
   */
  public function getModuleName(): string {
    return 'apex_patterns';
  }

  /**
   * {@inheritdoc}
   */
  public function getLabel(): string {
    return 'Apex patterns';
  }

  /**
   * {@inheritdoc}
   */
  public function getDescription(): string {
    return 'A library of ready-made sections (patterns) built from Paragraphs Bundles, and the page that shows them.';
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
    return ['apex_patterns/book'];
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
    return 110;
  }

}
