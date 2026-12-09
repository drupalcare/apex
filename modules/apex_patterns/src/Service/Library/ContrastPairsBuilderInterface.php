<?php

declare(strict_types=1);

namespace Drupal\apex_patterns\Service\Library;

use Drupal\Core\Cache\CacheableMetadata;

/**
 * Measures the active scheme's text-on-ground pairs inside one region.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface ContrastPairsBuilderInterface {

  /**
   * Whether the modules that own the pairs and the colors are installed.
   */
  public function isAvailable(): bool;

  /**
   * The pairs of a region with their measured ratios.
   *
   * @param string $region
   *   A region machine name.
   *
   * @return array{scheme: string|null, measured: bool, rows: list<array<string, mixed>>, cacheability: \Drupal\Core\Cache\CacheableMetadata}
   *   `measured` is FALSE when the scheme has no server-side colors (a
   *   signature scheme, or none active) or the region has none: then `rows`
   *   is empty and nothing is guessed. A row has text, ground (field ids),
   *   text_hex, ground_hex, ratio and min (strings, 2 decimals), pass (bool)
   *   and style (a CSS declaration of validated hex values).
   */
  public function pairs(string $region): array;

  /**
   * What the answer varies on.
   */
  public function cacheability(): CacheableMetadata;

}
