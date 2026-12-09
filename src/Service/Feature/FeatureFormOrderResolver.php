<?php

declare(strict_types=1);

namespace Drupal\apex\Service\Feature;

/**
 * Resolves feature provider order for form section and hook execution.
 *
 * Keeps form-ordering logic out of the registry (single responsibility).
 *
 * @package Drupal\apex\Service\Feature
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class FeatureFormOrderResolver implements FeatureFormOrderResolverInterface {

  /**
   * Constructs a FeatureFormOrderResolver.
   *
   * @param \Drupal\apex\Service\Feature\ApexFeatureRegistryInterface $registry
   *   The feature registry.
   */
  public function __construct(
    private readonly ApexFeatureRegistryInterface $registry,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function resolveFormOrder(): array {
    $providers = $this->registry->getAll();

    if ($providers === []) {
      return [];
    }

    return $this->topologicalSort($providers);
  }

  /**
   * Sorts providers using Kahn's topological algorithm.
   *
   * Dependencies declared via getDependencies() are placed before their
   * dependents. Within the same topological level, providers are sorted
   * ascending by getFormWeight().
   *
   * @param array<string, ApexFeatureProviderInterface> $providers
   *   All registered providers keyed by module name.
   *
   * @return ApexFeatureProviderInterface[]
   *   Topologically ordered list of providers.
   *
   * @throws \RuntimeException
   *   If a circular dependency is detected.
   */
  private function topologicalSort(array $providers): array {
    $inDegree = [];
    $dependents = [];

    foreach ($providers as $moduleName => $provider) {
      $inDegree[$moduleName] ??= 0;

      foreach ($provider->getDependencies() as $dependency) {
        // @phpstan-ignore function.alreadyNarrowedType
        if (!is_string($dependency) || !isset($providers[$dependency])) {
          continue;
        }

        $inDegree[$moduleName]++;
        $dependents[$dependency][] = $moduleName;
      }
    }

    $queue = $this->weighedQueue(
      array_keys(array_filter($inDegree, static fn(int $d): bool => $d === 0)),
      $providers,
    );

    $sorted = [];

    while ($queue !== []) {
      $current = array_shift($queue);
      $sorted[] = $providers[$current];

      foreach ($dependents[$current] ?? [] as $dependent) {
        $inDegree[$dependent]--;

        if ($inDegree[$dependent] === 0) {
          $queue[] = $dependent;
          usort($queue, fn(string $a, string $b): int =>
            $providers[$a]->getFormWeight() <=> $providers[$b]->getFormWeight()
          );
        }
      }
    }

    if (count($sorted) !== count($providers)) {
      throw new \RuntimeException(
        'Circular dependency detected in APEX feature providers. '
        . 'Check getDependencies() for cycles among: '
        . implode(', ', array_keys($providers))
      );
    }

    return $sorted;
  }

  /**
   * Returns module names sorted ascending by their provider's form weight.
   *
   * @param string[] $moduleNames
   *   Module names to sort.
   * @param array<string, ApexFeatureProviderInterface> $providers
   *   All providers keyed by module name.
   *
   * @return string[]
   *   Module names sorted by form weight ascending.
   */
  private function weighedQueue(array $moduleNames, array $providers): array {
    usort(
      $moduleNames,
      fn(string $a, string $b): int =>
        $providers[$a]->getFormWeight() <=> $providers[$b]->getFormWeight()
    );

    return $moduleNames;
  }

}
