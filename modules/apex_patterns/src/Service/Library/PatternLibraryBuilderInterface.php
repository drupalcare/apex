<?php

declare(strict_types=1);

namespace Drupal\apex_patterns\Service\Library;

/**
 * Builds the model the library page prints.
 *
 * One concern: joins the registry's library groups, the availability answer
 * and the sample trees into groups of items. It owns no words of its own
 * beyond the page's labels, and writes nothing.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface PatternLibraryBuilderInterface {

  /**
   * The group index: every group with its item count.
   *
   * @return list<array<string, mixed>>
   *   Each entry has `id`, `name`, `count` and `url` (a string).
   */
  public function groups(): array;

  /**
   * One group with its items.
   *
   * @param string $groupId
   *   The library group id, such as `sections`.
   * @param string|null $region
   *   The region being shown, for items that measure it (contrast pairs).
   * @param string|null $only
   *   One item id: build only that item's sample, for its own page.
   *
   * @return array<string, mixed>|null
   *   `id`, `name`, `items` (render arrays of apex_patterns_library_item;
   *   sections come grouped by stage, each stage under a heading element)
   *   and `index` (every item of the group in the order shown, each `id` and
   *   `name`, for the item links), or NULL when the group does not exist or
   *   `$only` is not one of its items.
   */
  public function group(string $groupId, ?string $region = NULL, ?string $only = NULL): ?array;

  /**
   * The cache tags the library model depends on.
   *
   * @return list<string>
   *   The registry, availability and sample-content tags.
   */
  public function cacheTags(): array;

}
