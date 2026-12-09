<?php

declare(strict_types=1);

namespace Drupal\apex_widgets\Service\Date;

use Drupal\Core\Datetime\DateFormatterInterface;

/**
 * Reads and shows widget calendar dates.
 *
 * A calendar date has no time and no zone, so it is read and formatted in
 * UTC: the day printed is the day stored, whatever the site timezone. The
 * visible form is the `wg_date` date format (config, translatable, editable
 * at Regional settings); core falls back to its medium format if that
 * config is absent.
 *
 * @package Drupal\apex_widgets\Service\Date
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class WidgetDate implements WidgetDateInterface {

  /**
   * The date format the visible date uses.
   */
  private const FORMAT = 'wg_date';

  /**
   * Constructs the service.
   *
   * @param \Drupal\Core\Datetime\DateFormatterInterface $dateFormatter
   *   Formats the visible date.
   */
  public function __construct(
    private readonly DateFormatterInterface $dateFormatter,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function isCalendarDate(string $date): bool {
    return $this->parse($date) !== NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function label(string $date): string {
    $parsed = $this->parse($date);
    return $parsed === NULL
      ? ''
      : $this->dateFormatter->format($parsed->getTimestamp(), self::FORMAT, '', 'UTC');
  }

  /**
   * The date at midnight UTC, or NULL when it is not a calendar day.
   *
   * @param string $date
   *   The stored value.
   *
   * @return \DateTimeImmutable|null
   *   The parsed day.
   */
  private function parse(string $date): ?\DateTimeImmutable {
    $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date, new \DateTimeZone('UTC'));
    // Round-trip check: createFromFormat rolls 2026-02-30 over to March.
    return $parsed !== FALSE && $parsed->format('Y-m-d') === $date ? $parsed : NULL;
  }

}
