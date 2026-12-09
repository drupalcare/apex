<?php

declare(strict_types=1);

namespace Drupal\apex_patterns\Service\Library;

use Drupal\Core\Cache\CacheableMetadata;

/**
 * Says which regions the library page can show its samples on.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface RegionBandResolverInterface {

  /**
   * The regions offered, in display order.
   *
   * @return array<string, string>
   *   Region label keyed by region machine name.
   */
  public function offered(): array;

  /**
   * The wrapper classes of an offered region.
   *
   * @param string $region
   *   A region machine name.
   *
   * @return array{region: list<string>, inner: string|null}|null
   *   The classes from RegionsProviderInterface::getRegionWrapperClasses(),
   *   or NULL when the region is not offered.
   */
  public function wrapper(string $region): ?array;

  /**
   * Whether the active scheme paints a region light or dark.
   *
   * @param string $region
   *   A region machine name.
   *
   * @return string|null
   *   `light` or `dark`, or NULL when it cannot be known: no scheme module, a
   *   signature scheme, or a background that is not a hex color. Never a guess.
   */
  public function tone(string $region): ?string;

  /**
   * What tone() varies on; apply it wherever a tone is shown.
   */
  public function cacheability(): CacheableMetadata;

}
