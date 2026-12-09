<?php

declare(strict_types=1);

namespace Drupal\apex_copyright\Feature;

use Drupal\apex\Service\Feature\ApexFeatureProviderInterface;

/**
 * Declares apex_copyright to the APEX Feature Registry.
 *
 * Apex_copyright settings are stored in block plugin config
 * (block.settings.apex_copyright_block), not theme settings keys.
 *
 * @package Drupal\apex_copyright\Feature
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class ApexCopyrightFeatureProvider implements ApexFeatureProviderInterface {

  /**
   * {@inheritdoc}
   */
  public function getModuleName(): string {
    return 'apex_copyright';
  }

  /**
   * {@inheritdoc}
   */
  public function getLabel(): string {
    return 'Copyright';
  }

  /**
   * {@inheritdoc}
   */
  public function getDescription(): string {
    return 'Configure copyright block text and year display.';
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
    // Block styling ships as SDC, which core attaches at render time; the
    // admin library is attached from the block config form.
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
