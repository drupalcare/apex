<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_schemes\Unit\Service\ColorScheme;

use PHPUnit\Framework\Attributes\Group;
use Drupal\apex\Service\Color\HexColor;
use Drupal\apex_color\Service\Color\ColorUtility;
use Drupal\apex_schemes\Service\ColorScheme\ColorSchemeAccessibilityValidator;
use Drupal\apex_schemes\Service\ColorScheme\ColorSchemeFormBuilder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Pins the hex handling of the form builder and accessibility validator (H10).
 *
 * @group apex_schemes
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(ColorSchemeFormBuilder::class)]
#[CoversClass(ColorSchemeAccessibilityValidator::class)]
#[Group('apex_schemes')]
class HexDelegationTest extends TestCase {

  /**
   * Input the form builder cannot classify.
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
      'rgb()' => ['rgb(1,2,3)'],
    ];
  }

  /**
   * Calls the private ::hexToHsl() on the form builder.
   *
   * @return array{0: float, 1: float, 2: float}|null
   *   The tuple or NULL.
   */
  private function hsl(string $hex): ?array {
    $builder = (new \ReflectionClass(ColorSchemeFormBuilder::class))
      ->newInstanceWithoutConstructor();
    $method = new \ReflectionMethod($builder, 'hexToHsl');
    return $method->invoke($builder, $hex);
  }

  /**
   * Invalid input keeps the NULL contract, with no PHP error.
   */
  #[DataProvider('invalidProvider')]
  public function testFormBuilderInvalidIsNull(string $input): void {
    $errors = [];
    set_error_handler(static function (int $no, string $str) use (&$errors): bool {
      $errors[] = $str;
      return TRUE;
    });
    try {
      $result = $this->hsl($input);
    }
    finally {
      restore_error_handler();
    }
    self::assertSame([], $errors);
    self::assertNull($result);
  }

  /**
   * Valid six-digit input is unchanged; shorthand is now accepted.
   */
  public function testFormBuilderValid(): void {
    $six = $this->hsl('#aabbcc');
    self::assertNotNull($six);
    self::assertEqualsWithDelta(210.0, $six[0], 0.01);
    self::assertEqualsWithDelta(0.25, $six[1], 0.001);
    self::assertEqualsWithDelta(0.7333, $six[2], 0.001);
    self::assertSame($six, $this->hsl('aabbcc'));
    self::assertSame($six, $this->hsl('AABBCC'));
    // H10: 'abc' used to return NULL (strict six digits); core accepts it.
    self::assertSame($this->hsl('#aabbcc'), $this->hsl('#abc'));
  }

  /**
   * Builds the validator with the real hex and color-utility services.
   */
  private function validator(): ColorSchemeAccessibilityValidator {
    return new ColorSchemeAccessibilityValidator(new HexColor(), new ColorUtility());
  }

  /**
   * Known pairs, a shorthand, a gradient and the white fallback (H22).
   *
   * The arithmetic lives in apex_color; this pins that the validator resolves
   * the stored value first and then delegates.
   */
  public function testValidatorContrastDelegates(): void {
    $validator = $this->validator();
    self::assertEqualsWithDelta(21.0, $validator->calculateContrastRatio('#000000', '#ffffff'), 1.0E-9);
    self::assertEqualsWithDelta(21.0, $validator->calculateContrastRatio('#fff', '#000'), 1.0E-9);
    self::assertEqualsWithDelta(4.48, $validator->calculateContrastRatio('#777777', '#ffffff'), 0.01);
    // A gradient resolves to its first hex (black), so it contrasts like black.
    self::assertEqualsWithDelta(
      21.0,
      $validator->calculateContrastRatio('linear-gradient(#000000, #ffffff)', '#ffffff'),
      1.0E-9,
    );
    // Not a color at all: the white fallback, so white against it is 1.0.
    self::assertEqualsWithDelta(1.0, $validator->calculateContrastRatio('transparent', '#ffffff'), 1.0E-9);
  }

}
