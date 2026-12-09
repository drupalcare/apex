<?php

declare(strict_types=1);

namespace Drupal\apex\Service\Feature;

/**
 * Abstract base class for APEX feature providers.
 *
 * Provides sensible defaults for the three methods that most sub-modules
 * return identical values for: getDependencies(), getLibraries(), and
 * getFormWeight(). Sub-modules extend this and implement only the methods
 * that vary: getModuleName(), getLabel(), getDescription(), and
 * getSettingsKeys().
 *
 * Override getDependencies(), getLibraries(), or getFormWeight() when
 * the module needs non-default values.
 *
 * @api This class is part of the APEX public API.
 *
 * @package Drupal\apex\Service\Feature
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
abstract class ApexFeatureProviderBase implements ApexFeatureProviderInterface {

  /**
   * {@inheritdoc}
   */
  public function getDependencies(): array {
    return [];
  }

  /**
   * {@inheritdoc}
   */
  public function getLibraries(): array {
    return [];
  }

  /**
   * {@inheritdoc}
   */
  public function getFormWeight(): int {
    return 50;
  }

}
