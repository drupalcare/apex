<?php

declare(strict_types=1);

namespace Drupal\apex_schemes\Hook;

use Drupal\apex_schemes\Service\ColorScheme\SchemeFileGarbageCollectorInterface;
use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Hook\Attribute\Hook;

/**
 * Cron for generated scheme style sheets.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class SchemeFileHooks {

  /**
   * Constructs SchemeFileHooks.
   *
   * @param \Drupal\apex_schemes\Service\ColorScheme\SchemeFileGarbageCollectorInterface $garbageCollector
   *   Removes unused style sheets after the grace period.
   * @param \Drupal\Component\Datetime\TimeInterface $time
   *   The request time.
   */
  public function __construct(
    private readonly SchemeFileGarbageCollectorInterface $garbageCollector,
    private readonly TimeInterface $time,
  ) {}

  /**
   * Implements hook_cron().
   *
   * Unused generated style sheets are deleted on cron only, after core's
   * `aggregate_gc_threshold` (owner ruling Q1).
   */
  #[Hook('cron')]
  public function cron(): void {
    $this->garbageCollector->collect($this->time->getRequestTime());
  }

}
