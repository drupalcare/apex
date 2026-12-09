<?php

declare(strict_types=1);

namespace Drupal\apex_widgets\Service\DateTiles;

/**
 * The one owner of how a date or date range becomes day tiles.
 *
 * Used by the wg_date_tiles field formatter and by the event dates paragraph,
 * so the two can never disagree about which days show or how they read.
 *
 * @package Drupal\apex_widgets\Service\DateTiles
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface DateTilesBuilderInterface {

  /**
   * The most days shown as one tile each; a longer range shows two tiles.
   */
  public const MAX_TILES = 7;

  /**
   * Builds the tiles and the month line for one stored date or range.
   *
   * @param string $start
   *   The stored start value (Y-m-d, or Y-m-d\TH:i:s in UTC).
   * @param string|null $end
   *   The stored end value in the same form, or NULL for a single date.
   * @param bool $dateOnly
   *   TRUE when the field stores dates without a time. Such a day is the day
   *   stored, whatever the viewer's timezone; a date-and-time value is moved
   *   into the viewer's timezone first.
   *
   * @return array{tiles: list<array{day: string, weekday: string, datetime: string, joined: bool}>, month: string}|null
   *   The tiles and the month and year line, or NULL when $start is not a
   *   real stored date.
   */
  public function build(string $start, ?string $end, bool $dateOnly): ?array;

}
