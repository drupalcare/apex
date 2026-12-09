<?php

declare(strict_types=1);

namespace Drupal\apex\Service\Feature;

/**
 * Collects and exposes all registered APEX feature providers.
 *
 * Providers are collected via Symfony's tagged iterator pattern:
 * any service tagged with apex.feature_provider and implementing
 * ApexFeatureProviderInterface is automatically included.
 *
 * Because Drupal's container only instantiates services from enabled modules,
 * disabled sub-modules never appear in the iterator — the enabled feature
 * map is inherently correct with no additional moduleExists() checks.
 *
 * @package Drupal\apex\Service\Feature
 *
 * @copyright Copyright (c) 2025 Flash Web Center, LLC
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ApexFeatureRegistry implements ApexFeatureRegistryInterface {

  /**
   * Initialized provider map keyed by module name.
   *
   * NULL until first access (lazy initialization).
   *
   * @var array<string, ApexFeatureProviderInterface>|null
   */
  private ?array $providers = NULL;

  /**
   * Constructs an ApexFeatureRegistry.
   *
   * @param iterable<ApexFeatureProviderInterface> $taggedProviders
   *   All services tagged with apex.feature_provider, injected via
   *   Symfony's tagged iterator (!tagged_iterator apex.feature_provider).
   */
  public function __construct(
    private readonly iterable $taggedProviders,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function getAll(): array {
    return $this->initialize();
  }

  /**
   * {@inheritdoc}
   */
  public function getEnabledFeatures(): array {
    return $this->initialize();
  }

  /**
   * {@inheritdoc}
   */
  public function has(string $moduleName): bool {
    return isset($this->initialize()[$moduleName]);
  }

  /**
   * {@inheritdoc}
   */
  public function getSettingsOwnership(): array {
    $ownership = [];

    foreach ($this->initialize() as $moduleName => $provider) {
      foreach ($provider->getSettingsKeys() as $key) {
        // @phpstan-ignore function.alreadyNarrowedType
        if (!is_string($key)) {
          continue;
        }
        $ownership[$key] = $moduleName;
      }
    }

    return $ownership;
  }

  /**
   * Initializes the provider map on first access.
   *
   * @return array<string, ApexFeatureProviderInterface>
   *   Providers keyed by module machine name.
   */
  private function initialize(): array {
    if ($this->providers !== NULL) {
      return $this->providers;
    }

    $this->providers = [];

    foreach ($this->taggedProviders as $provider) {
      $moduleName = $provider->getModuleName();
      $this->providers[$moduleName] = $provider;
    }

    return $this->providers;
  }

}
