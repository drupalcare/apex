<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit\Service\Color;

use Drupal\apex\Service\Color\HexColor;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Pins what counts as a stored APEX hex color.
 *
 * The stored form reaches style attributes and generated CSS, so anything
 * after the six digits, a trailing newline included, must be refused.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(HexColor::class)]
#[Group('apex')]
final class HexColorTest extends UnitTestCase {

  /**
   * Values and whether each is a stored hex color.
   *
   * @return array<string, array{0: mixed, 1: bool}>
   *   Case name => [value, expected].
   */
  public static function storedHexCases(): array {
    return [
      'lowercase' => ['#ff0000', TRUE],
      'uppercase' => ['#FF00AA', TRUE],
      'trailing newline' => ["#ff0000\n", FALSE],
      'trailing declaration' => ['#ff0000;background:url(x)', FALSE],
      'short form' => ['#f00', FALSE],
      'no hash' => ['ff0000', FALSE],
      'named color' => ['red', FALSE],
      'not a string' => [16711680, FALSE],
    ];
  }

  /**
   * Accepts exactly a hash and six hex digits.
   *
   * @param mixed $value
   *   The value to test.
   * @param bool $expected
   *   Whether it is a stored hex color.
   */
  #[DataProvider('storedHexCases')]
  public function testIsStoredHex(mixed $value, bool $expected): void {
    $this->assertSame($expected, (new HexColor())->isStoredHex($value));
  }

}
