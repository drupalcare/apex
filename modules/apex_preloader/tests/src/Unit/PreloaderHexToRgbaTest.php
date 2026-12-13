<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_preloader\Unit;

use PHPUnit\Framework\Attributes\Group;
use Drupal\apex_preloader\Hook\ApexPreloaderHooks;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Pins the preloader background color conversion (H10).
 *
 * @group apex_preloader
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(ApexPreloaderHooks::class)]
#[Group('apex_preloader')]
class PreloaderHexToRgbaTest extends TestCase {

  /**
   * Input and expected output at alpha 0.8.
   *
   * @return array<string, array{string, string}>
   *   Provider rows.
   */
  public static function hexProvider(): array {
    $white = 'rgba(255,255,255,0.8)';
    return [
      'valid' => ['#aabbcc', 'rgba(170,187,204,0.8)'],
      'upper' => ['#AABBCC', 'rgba(170,187,204,0.8)'],
      'unhashed' => ['aabbcc', 'rgba(170,187,204,0.8)'],
      'shorthand expands' => ['#abc', 'rgba(170,187,204,0.8)'],
      'keyword' => ['transparent', $white],
      'four digits' => ['#abcd', $white],
      'eight digits' => ['#aabbccdd', $white],
      'empty' => ['', $white],
      'non-hex six' => ['zzzzzz', $white],
    ];
  }

  /**
   * Output is pinned and no PHP error is raised.
   */
  #[DataProvider('hexProvider')]
  public function testHexToRgba(string $hex, string $expected): void {
    $hooks = (new \ReflectionClass(ApexPreloaderHooks::class))
      ->newInstanceWithoutConstructor();
    $method = new \ReflectionMethod($hooks, 'hexToRgba');
    $errors = [];
    set_error_handler(static function (int $no, string $str) use (&$errors): bool {
      $errors[] = $str;
      return TRUE;
    });
    try {
      $result = $method->invoke($hooks, $hex, 0.8);
    }
    finally {
      restore_error_handler();
    }
    self::assertSame([], $errors);
    self::assertSame($expected, $result);
  }

}
