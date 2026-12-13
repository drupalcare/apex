<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_preloader\Unit;

use PHPUnit\Framework\Attributes\Group;
use Drupal\apex_preloader\Service\Preloader\PreloaderDecisionService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Pins the preloader stored-color gate (H10).
 *
 * @group apex_preloader
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(PreloaderDecisionService::class)]
#[Group('apex_preloader')]
class PreloaderSanitizeHexTest extends TestCase {

  /**
   * Input and expected output, default being '#123456'.
   *
   * @return array<string, array{mixed, string}>
   *   Provider rows.
   */
  public static function hexProvider(): array {
    $d = '#123456';
    return [
      'hashed' => ['#aabbcc', '#aabbcc'],
      'unhashed' => ['aabbcc', '#aabbcc'],
      'upper' => ['#AABBCC', '#AABBCC'],
      'shorthand' => ['#abc', $d],
      'keyword' => ['transparent', $d],
      'empty' => ['', $d],
      'null' => [NULL, $d],
      'array' => [['x'], $d],
      'eight digits' => ['#aabbccdd', $d],
      'four digits' => ['#abcd', $d],
      'non-hex six' => ['zzzzzz', $d],
      'trailing newline' => ["aabbcc\n", $d],
    ];
  }

  /**
   * Valid six-digit values pass; everything else gets the default.
   */
  #[DataProvider('hexProvider')]
  public function testSanitizeHex(mixed $input, string $expected): void {
    $service = (new \ReflectionClass(PreloaderDecisionService::class))
      ->newInstanceWithoutConstructor();
    $method = new \ReflectionMethod($service, 'sanitizeHex');
    self::assertSame($expected, $method->invoke($service, $input, '#123456'));
  }

}
