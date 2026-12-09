<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_copyright\Unit\Plugin\Block;

use Drupal\apex_copyright\Plugin\Block\CopyrightBlock;
use Drupal\Component\Datetime\TimeInterface;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * The copyright block's cache expires when the printed year does.
 *
 * WHY THIS EXISTS. The block prints the current year and was cached with no
 * max-age, so from January 1 it showed last year until something else cleared
 * the cache (DEFECTS.md apex_copyright, verified 2026-09-27).
 */
#[Group('apex_copyright')]
final class CopyrightYearMaxAgeTest extends UnitTestCase {

  /**
   * The timezone the expectations are written in.
   */
  private string $timezone;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->timezone = date_default_timezone_get();
    date_default_timezone_set('UTC');
  }

  /**
   * {@inheritdoc}
   */
  protected function tearDown(): void {
    date_default_timezone_set($this->timezone);
    parent::tearDown();
  }

  /**
   * Mid-year, the max-age runs to midnight on the next January 1.
   */
  public function testMaxAgeEndsAtTheNextNewYear(): void {
    $now = gmmktime(12, 0, 0, 9, 27, 2026);
    self::assertSame(gmmktime(0, 0, 0, 1, 1, 2027) - $now, $this->maxAge($now));
  }

  /**
   * One second before midnight on December 31, one second is left.
   */
  public function testTheLastSecondOfTheYearLeavesOneSecond(): void {
    self::assertSame(1, $this->maxAge(gmmktime(23, 59, 59, 12, 31, 2026)));
  }

  /**
   * Returns the block's max-age at a given request time.
   */
  private function maxAge(int $requestTime): int {
    $time = $this->createMock(TimeInterface::class);
    $time->method('getRequestTime')->willReturn($requestTime);

    $block = (new \ReflectionClass(CopyrightBlock::class))
      ->newInstanceWithoutConstructor();
    (new \ReflectionProperty($block, 'time'))->setValue($block, $time);

    return (new \ReflectionMethod($block, 'secondsUntilNextYear'))
      ->invoke($block);
  }

}
