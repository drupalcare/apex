<?php

declare(strict_types=1);

namespace Drupal\apex\Service\Feature;

/**
 * Resolves feature provider order for form and UI presentation.
 *
 * Form section ordering is a presentation concern; the registry holds feature
 * metadata. This service depends on the registry and applies topological sort
 * (dependencies + getFormWeight()) so form weights can be assigned without
 * the registry taking on UI responsibility.
 *
 * @package Drupal\apex\Service\Feature
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface FeatureFormOrderResolverInterface {

  /**
   * Returns providers sorted for form section and hook execution order.
   *
   * Ordering: topological sort by getDependencies(), then ascending by
   * getFormWeight() within the same level.
   *
   * @return \Drupal\apex\Service\Feature\ApexFeatureProviderInterface[]
   *   Ordered list of providers.
   *
   * @throws \RuntimeException
   *   If a circular dependency is detected between providers.
   */
  public function resolveFormOrder(): array;

}
