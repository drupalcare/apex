<?php

declare(strict_types=1);

namespace Drupal\apex_schemes\Service\ColorScheme;

/**
 * Removes generated scheme style sheets nothing uses any more, after a grace.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface SchemeFileGarbageCollectorInterface {

  /**
   * Tombstones unused generated style sheets and deletes expired ones.
   *
   * A generated file (`public://apex/schemes/*.css`,
   * `public://apex/custom-*.css`) that no selection in use links is recorded
   * with the time it was first seen unused, and deleted only once core's
   * `aggregate_gc_threshold` has passed since then: a cached page or a CDN can
   * still link it until then, as core reasons for its own aggregates. A file in
   * use again loses its record. Signature style sheets ship in the module and
   * are never looked at.
   *
   * @param int $now
   *   The current time, as a Unix timestamp.
   *
   * @return array{deleted: list<string>, tombstoned: list<string>}
   *   The files deleted now, and the files waiting out the grace period.
   */
  public function collect(int $now): array;

}
