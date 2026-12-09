<?php

declare(strict_types=1);

namespace Drupal\apex_ai_gateway\Feature;

use Drupal\apex\Service\Feature\ApexFeatureProviderInterface;

/**
 * Declares apex_ai_gateway to the APEX Feature Registry.
 *
 * Uses its own config object (apex_ai_gateway.settings) rather than theme
 * settings keys, and ships no CSS or JS, so both lists are empty.
 *
 * @package Drupal\apex_ai_gateway\Feature
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class ApexAiFeatureProvider implements ApexFeatureProviderInterface {

  /**
   * {@inheritdoc}
   */
  public function getModuleName(): string {
    return 'apex_ai_gateway';
  }

  /**
   * {@inheritdoc}
   */
  public function getLabel(): string {
    return 'AI Features';
  }

  /**
   * {@inheritdoc}
   */
  public function getDescription(): string {
    return 'A bring-your-own-key gateway to Claude or OpenAI. Other APEX '
      . 'modules offer their AI options when a provider is configured here.';
  }

  /**
   * {@inheritdoc}
   */
  public function getSettingsKeys(): array {
    return [];
  }

  /**
   * {@inheritdoc}
   *
   * Empty until this module ships an asset; a declared library that does not
   * exist would point at nothing. ApexAiFeatureProviderTest pins both
   * directions.
   */
  public function getLibraries(): array {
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
    return 20;
  }

}
