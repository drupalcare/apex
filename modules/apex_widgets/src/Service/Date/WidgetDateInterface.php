<?php

declare(strict_types=1);

namespace Drupal\apex_widgets\Service\Date;

/**
 * The one owner of how widgets read and show a calendar date (YYYY-MM-DD).
 *
 * Used by the figure source date and the timeline milestones, at validation
 * and at render, so "is this a real date" and "how is it shown" have one
 * answer each.
 *
 * @package Drupal\apex_widgets\Service\Date
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface WidgetDateInterface {

  /**
   * Whether a string is an existing calendar day in YYYY-MM-DD form.
   *
   * @param string $date
   *   The stored value.
   *
   * @return bool
   *   TRUE for an existing day; 2026-02-30 and "yesterday" are refused.
   */
  public function isCalendarDate(string $date): bool;

  /**
   * The date as a reader sees it, through the `wg_date` date format.
   *
   * @param string $date
   *   The stored YYYY-MM-DD value.
   *
   * @return string
   *   The formatted date, or '' when $date is not a calendar date.
   */
  public function label(string $date): string;

}
