<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_overlay_login\Unit\Plugin\Block;

use PHPUnit\Framework\Attributes\Group;
use Drupal\apex_overlay_login\Plugin\Block\OverlayLoginBlock;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Pins the overlay backdrop color handling (H10).
 *
 * @group apex_overlay_login
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(OverlayLoginBlock::class)]
#[Group('apex_overlay_login')]
class OverlayLoginBlockHexTest extends TestCase {

  /**
   * Input and expected output.
   *
   * @return array<string, array{string, int, string}>
   *   Provider rows.
   */
  public static function hexProvider(): array {
    $fallback = 'rgba(0, 0, 0, 0.5)';
    return [
      'valid hashed' => ['#aabbcc', 50, 'rgba(170, 187, 204, 0.50)'],
      'valid upper' => ['#AABBCC', 100, 'rgba(170, 187, 204, 1.00)'],
      'valid unhashed' => ['aabbcc', 25, 'rgba(170, 187, 204, 0.25)'],
      'clamped' => ['#000000', 400, 'rgba(0, 0, 0, 1.00)'],
      'shorthand degrades (documented)' => ['#abc', 50, $fallback],
      'keyword' => ['transparent', 50, $fallback],
      'four digits' => ['#abcd', 50, $fallback],
      'eight digits' => ['#aabbccdd', 50, $fallback],
      'empty' => ['', 50, $fallback],
      'non-hex six' => ['zzzzzz', 50, $fallback],
    ];
  }

  /**
   * Output is pinned and no PHP error is raised.
   */
  #[DataProvider('hexProvider')]
  public function testHexToRgba(string $hex, int $opacity, string $expected): void {
    $block = (new \ReflectionClass(OverlayLoginBlock::class))
      ->newInstanceWithoutConstructor();
    $method = new \ReflectionMethod($block, 'hexToRgba');
    $errors = [];
    set_error_handler(static function (int $no, string $str) use (&$errors): bool {
      $errors[] = $str;
      return TRUE;
    });
    try {
      $result = $method->invoke($block, $hex, $opacity);
    }
    finally {
      restore_error_handler();
    }
    self::assertSame([], $errors);
    self::assertSame($expected, $result);
  }

}
