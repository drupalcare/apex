<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_widgets\Unit;

use Drupal\apex_widgets\Service\DateStatus\DateStatusCalculator;
use Drupal\Core\Cache\Cache;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Every date-status boundary, and the max-age that expires exactly there.
 *
 * The wording is time-dependent: a max-age one second too long serves a
 * stale sentence, so each case pins state, day count and max-age.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(DateStatusCalculator::class)]
#[Group('apex_widgets')]
#[Group('apex')]
final class DateStatusCalculatorTest extends TestCase {

  private const DAY = 86400;

  /**
   * State, days and max-age at a given moment.
   *
   * @param int|null $start
   *   Opening, or NULL for a deadline.
   * @param int $end
   *   Closing.
   * @param int $now
   *   Now.
   * @param array{state: string, days: int, max_age: int} $expected
   *   The status.
   */
  #[DataProvider('moments')]
  public function testStatus(?int $start, int $end, int $now, array $expected): void {
    $this->assertSame($expected, (new DateStatusCalculator())->status($start, $end, $now, 7));
  }

  /**
   * Moments around each boundary. Range: opens at day 30, closes at day 60.
   *
   * @return array<string, array{int|null, int, int, array{state: string, days: int, max_age: int}}>
   *   Start, end, now, expected.
   */
  public static function moments(): array {
    $d = self::DAY;
    $start = 30 * $d;
    $end = 60 * $d;
    $e = static fn (string $state, int $days, int $maxAge): array => [
      'state' => $state,
      'days' => $days,
      'max_age' => $maxAge,
    ];
    return [
      'range: 23 days out, at a whole day' => [$start, $end, 7 * $d, $e('upcoming', 23, $d)],
      'range: 22.5 days out rounds up' => [$start, $end, 7 * $d + $d / 2, $e('upcoming', 23, $d / 2)],
      'range: one second before opening' => [$start, $end, $start - 1, $e('upcoming', 1, 1)],
      'range: just opened' => [$start, $end, $start, $e('open', 0, 23 * $d)],
      'range: window opens' => [$start, $end, $end - 7 * $d, $e('closing', 0, 7 * $d)],
      'range: last second' => [$start, $end, $end - 1, $e('closing', 0, 1)],
      'range: ended' => [$start, $end, $end, $e('ended', 0, Cache::PERMANENT)],
      'deadline: 20 days out' => [NULL, $end, 40 * $d, $e('due', 20, $d)],
      'deadline: 7.5 days out' => [NULL, $end, $end - 7 * $d - $d / 2, $e('due', 8, $d / 2)],
      'deadline: inside the window' => [NULL, $end, $end - 3 * $d, $e('closing', 0, 3 * $d)],
      'deadline: passed' => [NULL, $end, $end + 5, $e('ended', 0, Cache::PERMANENT)],
    ];
  }

}
