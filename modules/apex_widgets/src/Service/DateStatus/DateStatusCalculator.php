<?php

declare(strict_types=1);

namespace Drupal\apex_widgets\Service\DateStatus;

use Drupal\Core\Cache\Cache;

/**
 * Computes a date status and how long its wording stays true.
 *
 * The max-age is the reason this exists as a service: the label is
 * time-dependent, so a render that does not expire at the next boundary
 * would say "Opens in 3 days" for a week. Every state returns the seconds to
 * its next change: the day count ticking down, the window opening, or the
 * end. Only "ended" is permanent.
 *
 * @package Drupal\apex_widgets\Service\DateStatus
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class DateStatusCalculator implements DateStatusCalculatorInterface {

  /**
   * Seconds in a day.
   */
  private const DAY = 86400;

  /**
   * {@inheritdoc}
   */
  public function status(?int $start, int $end, int $now, int $soonDays): array {
    if ($now >= $end) {
      return ['state' => 'ended', 'days' => 0, 'max_age' => Cache::PERMANENT];
    }

    $soonFrom = $end - $soonDays * self::DAY;

    if ($start !== NULL && $now < $start) {
      return $this->countdown('upcoming', $start - $now);
    }
    if ($now >= $soonFrom) {
      return ['state' => 'closing', 'days' => 0, 'max_age' => $end - $now];
    }
    if ($start !== NULL) {
      return ['state' => 'open', 'days' => 0, 'max_age' => $soonFrom - $now];
    }
    // No separate cap at $soonFrom is needed: the window is a whole number
    // of days before $end, so entering it coincides with the day count
    // ticking down, which is already this max-age (pinned by the
    // "deadline: 7.5 days out" case).
    return $this->countdown('due', $end - $now);
  }

  /**
   * A state that counts whole days down to a moment $left seconds away.
   *
   * @param string $state
   *   The state.
   * @param int $left
   *   Seconds to the moment; positive.
   *
   * @return array{state: string, days: int, max_age: int}
   *   The count rounds up, and it changes when $left next crosses a whole
   *   day, which is the max-age.
   */
  private function countdown(string $state, int $left): array {
    return [
      'state' => $state,
      'days' => intdiv($left + self::DAY - 1, self::DAY),
      'max_age' => (($left - 1) % self::DAY) + 1,
    ];
  }

}
