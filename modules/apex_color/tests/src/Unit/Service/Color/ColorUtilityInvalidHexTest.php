<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_color\Unit\Service\Color;

use PHPUnit\Framework\Attributes\Group;
use Drupal\apex_color\Service\Color\ColorUtility;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Pins the neutral fallback for non-hex input (H10).
 *
 * @group apex_color
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(ColorUtility::class)]
#[Group('apex_color')]
class ColorUtilityInvalidHexTest extends TestCase {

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
   * Invalid input behaves exactly like the #666666 fallback.
   */
  #[DataProvider('invalidProvider')]
  public function testInvalidUsesNeutralFallback(string $input): void {
    $utility = new ColorUtility();
    self::assertSame('#666666', $utility->normalizeHexColor($input));
    self::assertSame($utility->hexToHsl('#666666'), $utility->hexToHsl($input));
    self::assertSame(
      $utility->getRelativeLuminance('#666666'),
      $utility->getRelativeLuminance($input),
    );
  }

  /**
   * Valid values are unchanged across shapes.
   */
  public function testValidShapes(): void {
    $utility = new ColorUtility();
    self::assertEqualsWithDelta(1.0, $utility->getRelativeLuminance('#FFF'), 1.0E-9);
    self::assertEqualsWithDelta(0.0, $utility->getRelativeLuminance('000000'), 1.0E-9);
    self::assertSame(
      $utility->hexToHsl('#aabbcc'),
      $utility->hexToHsl('AABBCC'),
    );
  }

}
