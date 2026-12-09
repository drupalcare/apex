<?php

declare(strict_types=1);

namespace Drupal\apex_widgets\Service\DateTiles;

use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\datetime\Plugin\Field\FieldType\DateTimeItemInterface;

/**
 * Turns a stored date or date range into day tiles and a month line.
 *
 * Up to DateTilesBuilderInterface::MAX_TILES days give one tile per day; a
 * longer range gives its first and last day only (the second tile is marked
 * `joined` so the template can say "to" to a screen reader). The month line
 * names the month and year, or both ends when the range crosses a month or
 * a year. Weekday and month names come from the date formatter, so they are
 * in the interface language.
 *
 * @package Drupal\apex_widgets\Service\DateTiles
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class DateTilesBuilder implements DateTilesBuilderInterface {

  use StringTranslationTrait;

  /**
   * Constructs the builder.
   *
   * @param \Drupal\Core\Datetime\DateFormatterInterface $dateFormatter
   *   Formats weekday, day and month names.
   */
  public function __construct(
    private readonly DateFormatterInterface $dateFormatter,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function build(string $start, ?string $end, bool $dateOnly): ?array {
    $first = $this->day($start, $dateOnly);
    if ($first === NULL) {
      return NULL;
    }
    $last = $end === NULL || $end === '' ? $first : $this->day($end, $dateOnly);
    // An unreadable end, or one before the start, is a single day.
    if ($last === NULL || $last < $first) {
      $last = $first;
    }

    $count = (int) $first->diff($last)->format('%a') + 1;
    $days = [$first];
    if ($count > 1 && $count <= self::MAX_TILES) {
      for ($offset = 1; $offset < $count; $offset++) {
        $days[] = $first->modify('+' . $offset . ' days');
      }
    }
    elseif ($count > self::MAX_TILES) {
      $days[] = $last;
    }

    $tiles = [];
    foreach ($days as $index => $day) {
      $tiles[] = [
        'day' => $this->dateFormatter->format($day->getTimestamp(), 'custom', 'j', 'UTC'),
        'weekday' => $this->dateFormatter->format($day->getTimestamp(), 'custom', 'l', 'UTC'),
        'datetime' => $day->format('Y-m-d'),
        // The first tile of a long range stands before a "to" tile.
        'joined' => $count > self::MAX_TILES && $index === 1,
      ];
    }

    return ['tiles' => $tiles, 'month' => $this->month($first, $last)];
  }

  /**
   * A stored value as a calendar day at midnight UTC.
   *
   * @param string $value
   *   The stored value.
   * @param bool $dateOnly
   *   Whether the field stores dates without a time.
   *
   * @return \DateTimeImmutable|null
   *   The day, or NULL when the value does not parse exactly.
   */
  private function day(string $value, bool $dateOnly): ?\DateTimeImmutable {
    $format = $dateOnly
      ? DateTimeItemInterface::DATE_STORAGE_FORMAT
      : DateTimeItemInterface::DATETIME_STORAGE_FORMAT;
    $utc = new \DateTimeZone(DateTimeItemInterface::STORAGE_TIMEZONE);
    $parsed = \DateTimeImmutable::createFromFormat('!' . $format, $value, $utc);
    if ($parsed === FALSE || $parsed->format($format) !== $value) {
      return NULL;
    }
    if (!$dateOnly) {
      // Move the moment into the viewer's timezone, then keep only its day.
      $parsed = $parsed->setTimezone(new \DateTimeZone(date_default_timezone_get()));
    }
    return new \DateTimeImmutable($parsed->format('Y-m-d'), $utc);
  }

  /**
   * The month and year line for a range.
   *
   * @param \DateTimeImmutable $first
   *   The first day.
   * @param \DateTimeImmutable $last
   *   The last day.
   *
   * @return string
   *   For example "September 2026", "September to October 2026" or
   *   "December 2026 to January 2027".
   */
  private function month(\DateTimeImmutable $first, \DateTimeImmutable $last): string {
    $name = fn (\DateTimeImmutable $d, string $format): string => $this->dateFormatter->format($d->getTimestamp(), 'custom', $format, 'UTC');
    if ($first->format('Y-m') === $last->format('Y-m')) {
      return $name($first, 'F Y');
    }
    if ($first->format('Y') === $last->format('Y')) {
      return (string) $this->t('@from to @to @year', [
        '@from' => $name($first, 'F'),
        '@to' => $name($last, 'F'),
        '@year' => $name($last, 'Y'),
      ]);
    }
    return (string) $this->t('@from to @to', [
      '@from' => $name($first, 'F Y'),
      '@to' => $name($last, 'F Y'),
    ]);
  }

}
