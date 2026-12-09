<?php

declare(strict_types=1);

namespace Drupal\apex_widgets\Service\DateStatus;

/**
 * Decides where "now" stands against an opening and a closing moment.
 *
 * Pure arithmetic on Unix timestamps, so every boundary is unit-tested
 * without a clock.
 *
 * @package Drupal\apex_widgets\Service\DateStatus
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface DateStatusCalculatorInterface {

  /**
   * The status at $now.
   *
   * @param int|null $start
   *   When it opens, or NULL for a plain deadline.
   * @param int $end
   *   When it closes (exclusive).
   * @param int $now
   *   The current time.
   * @param int $soonDays
   *   How many days before $end count as "closing soon".
   *
   * @return array{state: string, days: int, max_age: int}
   *   - state: upcoming (before $start), open (no deadline wording yet),
   *     due (a deadline more than $soonDays away), closing (inside the
   *     window), ended (at or after $end).
   *   - days: whole days left to the moment the wording counts down to
   *     (rounded up); 0 when the wording has no count.
   *   - max_age: seconds until the wording changes (its day count or its
   *     state); \Drupal\Core\Cache\Cache::PERMANENT once ended.
   */
  public function status(?int $start, int $end, int $now, int $soonDays): array;

}
