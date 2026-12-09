<?php

declare(strict_types=1);

namespace Drupal\apex_blueprint\Service\Blueprint;

/**
 * Lists what a region or container can do, from settings that really exist.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface RegionFeaturesInterface {

  /**
   * The features of one region.
   *
   * @param string $regionId
   *   The region machine name, e.g. 'highlight'.
   *
   * @return list<string>
   *   Translated feature lines, only for settings installed on this site.
   */
  public function forRegion(string $regionId): array;

  /**
   * The features of one grouped container.
   *
   * @param string $group
   *   The container group, e.g. 'top', 'main', 'bottom' or 'footer'.
   *
   * @return list<string>
   *   Translated feature lines, only for settings installed on this site.
   */
  public function forContainer(string $group): array;

  /**
   * Every setting-key pattern this service can claim, with its placeholder.
   *
   * @return list<string>
   *   Patterns such as 'display__{id}_visibility'.
   */
  public function patterns(): array;

}
