<?php

declare(strict_types=1);

namespace Drupal\apex_blueprint\Service\Blueprint;

use Drupal\Core\Cache\CacheableMetadata;

/**
 * The data behind the public blueprint page: the page's regions, in order.
 *
 * Read-only and presentation-free. Region ids, labels and selectors come from
 * `RegionsProviderInterface`; purpose and examples from
 * `RegionDescriptionsInterface`; each container's collapse breakpoint from the
 * service that owns it. It carries no block placement state, because the
 * public page must not reveal which regions a site leaves empty.
 *
 * @package Drupal\apex_blueprint\Service\Blueprint
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface BlueprintModelInterface {

  /**
   * Builds the blueprint model for the active theme.
   *
   * @param \Drupal\Core\Cache\CacheableMetadata $cacheability
   *   Receives the cache tags and contexts of everything the model read; the
   *   caller applies it to whatever it renders from the model.
   *
   * @return array{theme: string, page: array{id: string, label: string, selectors: array<int, string>}, sections: list<array{id: string, kind: 'region'|'container', label: string, selectors: array<int, string>, purpose: \Drupal\Core\StringTranslation\TranslatableMarkup|string, examples: \Drupal\Core\StringTranslation\TranslatableMarkup|string, features: list<string>, breakpoint?: int, regions?: list<array{id: string, kind: 'region', label: string, selectors: array<int, string>, purpose: \Drupal\Core\StringTranslation\TranslatableMarkup|string, examples: \Drupal\Core\StringTranslation\TranslatableMarkup|string, features: list<string>}>}>}
   *   - theme: the active theme's machine name.
   *   - page: the cascade root that frames every region.
   *   - sections: the page's top-level regions and containers, in the order
   *     `page.html.twig` renders them. A container also carries `breakpoint`
   *     (px; below it the columns stack) and its `regions`.
   */
  public function build(CacheableMetadata $cacheability): array;

}
