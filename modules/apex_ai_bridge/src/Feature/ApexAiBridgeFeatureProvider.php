<?php

declare(strict_types=1);

namespace Drupal\apex_ai_bridge\Feature;

use Drupal\apex\Service\Feature\ApexFeatureProviderInterface;

/**
 * Declares apex_ai_bridge to the APEX Feature Registry.
 *
 * The parent hardcodes no sub-module names, so the registry is the only way
 * `apex` can learn that a site has re-routed its AI transport.
 *
 * @package Drupal\apex_ai_bridge\Feature
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ApexAiBridgeFeatureProvider implements ApexFeatureProviderInterface {

  /**
   * {@inheritdoc}
   */
  public function getModuleName(): string {
    return 'apex_ai_bridge';
  }

  /**
   * {@inheritdoc}
   */
  public function getLabel(): string {
    return 'AI Transport Bridge';
  }

  /**
   * {@inheritdoc}
   */
  public function getDescription(): string {
    return 'Routes APEX AI requests through the contrib AI module when a chat '
      . 'provider is configured there. Falls back to the APEX AI key when it '
      . 'is not, so both remain usable.';
  }

  /**
   * {@inheritdoc}
   *
   * Empty and must stay empty: which provider answers is owned by drupal/ai
   * (`ai.settings`) and apex_ai_gateway's settings.
   */
  public function getSettingsKeys(): array {
    return [];
  }

  /**
   * {@inheritdoc}
   *
   * Empty, pinned by ApexAiBridgeFeatureProviderTest: this module ships no CSS
   * or JS, and no runtime consumer reads getLibraries() to notice a false
   * statement (ApexAiFeatureProvider.php:56-63).
   */
  public function getLibraries(): array {
    return [];
  }

  /**
   * {@inheritdoc}
   *
   * Ordering only, not a module dependency (those are in the info.yml).
   */
  public function getDependencies(): array {
    return ['apex_ai_gateway'];
  }

  /**
   * {@inheritdoc}
   *
   * One past apex_ai_gateway's 20 (ApexAiFeatureProvider.php:82).
   */
  public function getFormWeight(): int {
    return 21;
  }

}
