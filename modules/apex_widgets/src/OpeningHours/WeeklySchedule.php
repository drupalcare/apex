<?php

declare(strict_types=1);

namespace Drupal\apex_widgets\OpeningHours;

use Drupal\apex_widgets\ApexWidgetsDefaults;

/**
 * The site's weekly opening hours, read from apex_widgets.opening_hours.
 *
 * One source for the Opening hours block's two displays and for the
 * settings form's checks, so the "today" sentence and the week list cannot
 * disagree. A day is open from its open time to its close time on the same
 * day; hours past midnight are not supported (the form refuses a close time
 * that is not later than the open time). A day whose stored values are not
 * valid (config can arrive by import without passing the form) counts as
 * closed, so a bad value never shows as an opening.
 *
 * Pure value object: no services, no state beyond the stored data.
 *
 * @package Drupal\apex_widgets\OpeningHours
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class WeeklySchedule {

  /**
   * The day keys of the config object, indexed by PHP's date('w').
   *
   * 0 is Sunday, as in core's DateHelper::weekDays() and system.date's
   * first_day.
   */
  public const DAYS = [
    'sunday',
    'monday',
    'tuesday',
    'wednesday',
    'thursday',
    'friday',
    'saturday',
  ];

  /**
   * A stored time: HH:MM on the 24 hour clock.
   */
  public const TIME_PATTERN = '/^([01][0-9]|2[0-3]):[0-5][0-9]$/';

  /**
   * The state while the place is open and closing is not near.
   */
  public const STATE_OPEN = 'open';

  /**
   * The state in the last minutes before closing.
   */
  public const STATE_CLOSING = 'closing';

  /**
   * The state before today's opening time.
   */
  public const STATE_BEFORE = 'before';

  /**
   * The state after today's closing time.
   */
  public const STATE_AFTER = 'after';

  /**
   * The state on a day that is closed all day.
   */
  public const STATE_CLOSED_TODAY = 'closed_today';

  /**
   * Opening and closing minutes after midnight per day, NULL when closed.
   *
   * @var array<string, array{open: int, close: int}|null>
   */
  private array $days = [];

  /**
   * Builds the schedule from the config object's `days` mapping.
   *
   * @param array<mixed> $days
   *   The stored days, keyed by day name.
   */
  public function __construct(array $days) {
    foreach (self::DAYS as $key) {
      $day = $days[$key] ?? NULL;
      $this->days[$key] = is_array($day) ? self::hours($day) : NULL;
    }
  }

  /**
   * Whether no day of the week is open; then nothing should render.
   */
  public function isEmpty(): bool {
    return array_filter($this->days) === [];
  }

  /**
   * The opening and closing minutes of one day, or NULL when closed.
   *
   * @param string $day
   *   A key of self::DAYS.
   *
   * @return array{open: int, close: int}|null
   *   Minutes after midnight.
   */
  public function hoursFor(string $day): ?array {
    return $this->days[$day] ?? NULL;
  }

  /**
   * The state at a moment, and when it next changes.
   *
   * @param \DateTimeImmutable $now
   *   The moment, already in the timezone of the hours.
   * @param int $closesSoon
   *   Minutes before closing that "closing" starts; 0 turns it off.
   *
   * @return array{state: string, change: \DateTimeImmutable, at: \DateTimeImmutable, days_ahead: int}|null
   *   `state` is one of the STATE_* constants. `change` is the next moment
   *   the state can change. `at` is the time the sentence names: today's
   *   closing time while open or closing, otherwise the next opening time.
   *   `days_ahead` is how many days from today that opening is (0 today).
   *   NULL when no day is open.
   */
  public function stateAt(\DateTimeImmutable $now, int $closesSoon): ?array {
    if ($this->isEmpty()) {
      return NULL;
    }
    $today = $this->days[self::DAYS[(int) $now->format('w')]];
    if ($today !== NULL) {
      $open = self::at($now, $today['open']);
      $close = self::at($now, $today['close']);
      if ($now < $open) {
        return ['state' => self::STATE_BEFORE, 'change' => $open, 'at' => $open, 'days_ahead' => 0];
      }
      if ($now < $close) {
        $soon = $closesSoon > 0 ? $close->modify('-' . $closesSoon . ' minutes') : $close;
        if ($now < $soon) {
          return ['state' => self::STATE_OPEN, 'change' => $soon, 'at' => $close, 'days_ahead' => 0];
        }
        return ['state' => self::STATE_CLOSING, 'change' => $close, 'at' => $close, 'days_ahead' => 0];
      }
    }

    // Closed now: find the next opening, at most a week ahead. isEmpty()
    // is FALSE, so one is found by the seventh day at the latest.
    $midnight = $now->setTime(0, 0);
    for ($ahead = 1; $ahead <= 7; $ahead++) {
      $day = $midnight->modify('+' . $ahead . ' day');
      $hours = $this->days[self::DAYS[(int) $day->format('w')]];
      if ($hours !== NULL) {
        $opens = self::at($day, $hours['open']);
        return [
          'state' => $today === NULL ? self::STATE_CLOSED_TODAY : self::STATE_AFTER,
          'change' => $opens,
          'at' => $opens,
          'days_ahead' => $ahead,
        ];
      }
    }
    return NULL;
  }

  /**
   * Converts a stored HH:MM time to minutes after midnight.
   *
   * @param mixed $value
   *   The stored value.
   *
   * @return int|null
   *   The minutes, or NULL when the value is not a valid time.
   */
  public static function toMinutes(mixed $value): ?int {
    if (!is_string($value) || preg_match(self::TIME_PATTERN, $value) !== 1) {
      return NULL;
    }
    return ((int) substr($value, 0, 2)) * 60 + (int) substr($value, 3, 2);
  }

  /**
   * Whether a closes-soon value is a whole number in the allowed range.
   *
   * @param mixed $value
   *   The value.
   */
  public static function isValidClosesSoon(mixed $value): bool {
    return is_numeric($value)
      && (int) $value == $value
      && (int) $value >= 0
      && (int) $value <= ApexWidgetsDefaults::OPENING_HOURS_CLOSES_SOON_MAX;
  }

  /**
   * The valid hours of one stored day, or NULL when closed or not valid.
   *
   * @param array<mixed> $day
   *   The stored day: closed, open, close.
   *
   * @return array{open: int, close: int}|null
   *   Minutes after midnight.
   */
  private static function hours(array $day): ?array {
    if (!empty($day['closed'])) {
      return NULL;
    }
    $open = self::toMinutes($day['open'] ?? NULL);
    $close = self::toMinutes($day['close'] ?? NULL);
    if ($open === NULL || $close === NULL || $close <= $open) {
      return NULL;
    }
    return ['open' => $open, 'close' => $close];
  }

  /**
   * The moment on a given day at a number of minutes after midnight.
   *
   * @param \DateTimeImmutable $day
   *   Any moment on the day, in the hours' timezone.
   * @param int $minutes
   *   Minutes after midnight.
   */
  private static function at(\DateTimeImmutable $day, int $minutes): \DateTimeImmutable {
    return $day->setTime(intdiv($minutes, 60), $minutes % 60);
  }

}
