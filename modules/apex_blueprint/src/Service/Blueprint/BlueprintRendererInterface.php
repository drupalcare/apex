<?php

declare(strict_types=1);

namespace Drupal\apex_blueprint\Service\Blueprint;

/**
 * Builds the page-structure blueprint shown on the theme settings form.
 *
 * The roster is derived: names, labels and selectors come from
 * `apex.regions.yml` via `RegionsProviderInterface`; this service adds only
 * the container grouping, each region's live state, and the teaching prose.
 *
 * @package Drupal\apex_blueprint\Service\Blueprint
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface BlueprintRendererInterface {

  /**
   * Builds the blueprint render array.
   *
   * @param string $themeName
   *   The theme whose settings form shows it; region states are for it.
   *
   * @return array<string, mixed>
   *   A render array for the `apex_blueprint` theme hook.
   */
  public function build(string $themeName): array;

  /**
   * Gets the region roster, grouped as the page lays it out.
   *
   * Two shapes share the returned array. A plain group is a list of region
   * entries; a container group additionally carries its own `id`, `label` and
   * `selectors`, with its children under `regions`.
   *
   * Every entry's `selectors` is the list `RegionsProvider` builds, the same
   * selectors the scheme engine emits.
   *
   * @return array<string, mixed>
   *   Group key => either a list of region entries, or a container array with
   *   `id`, `label`, `selectors` and `regions` keys. A region entry has `id`,
   *   `label`, `selectors`, `type`, `purpose` and `examples`.
   */
  public function getRegions(): array;

}
