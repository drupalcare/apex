<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_schemes\Unit\Service\SchemeEngine;

use PHPUnit\Framework\Attributes\Group;
use Drupal\apex_schemes\Service\SchemeEngine\OklchConverter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Pins how the OKLCH converter treats input that is not a hex color (H10).
 *
 * @group apex_schemes
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(OklchConverter::class)]
#[Group('apex_schemes')]
class OklchConverterInvalidHexTest extends TestCase {

  /**
   * Input that is not a 3- or 6-digit hex.
   *
   * @return array<string, array{string}>
   *   Provider rows.
   */
  public static function invalidProvider(): array {
    return [
      'keyword' => ['transparent'],
      'four digits' => ['#abcd'],
      'eight digits' => ['#aabbccdd'],
      'empty' => [''],
      'non-hex six' => ['zzzzzz'],
    ];
  }

  /**
   * Invalid input converts as black, with no exception and no deprecation.
   */
  #[DataProvider('invalidProvider')]
  public function testInvalidHexFailsSafeAsBlack(string $input): void {
    $converter = new OklchConverter();
    $errors = [];
    set_error_handler(static function (int $no, string $str) use (&$errors): bool {
      $errors[] = $str;
      return TRUE;
    });
    try {
      $result = $converter->hexToOklch($input);
    }
    finally {
      restore_error_handler();
    }
    self::assertSame([], $errors, 'No PHP error or deprecation is raised.');
    self::assertSame($converter->hexToOklch('#000000'), $result);
  }

  /**
   * Valid shapes still convert identically (shorthand, case, no hash).
   */
  public function testValidShapesAgree(): void {
    $converter = new OklchConverter();
    $expected = $converter->hexToOklch('#aabbcc');
    self::assertSame($expected, $converter->hexToOklch('AABBCC'));
    self::assertSame($expected, $converter->hexToOklch('aabbcc'));
    self::assertSame(
      $converter->hexToOklch('#ffeeaa'),
      $converter->hexToOklch('#fea'),
    );
    self::assertEqualsWithDelta(1.0, $converter->hexToOklch('#fff')['l'], 0.01);
  }

}
