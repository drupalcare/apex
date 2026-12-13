<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_region_backgrounds\Unit\Service;

use PHPUnit\Framework\Attributes\Group;
use Drupal\apex_region_backgrounds\Service\RegionBackground\RegionBackgroundCssService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Pins the rgba() bytes of the region background service (H10).
 *
 * @group apex_region_backgrounds
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(RegionBackgroundCssService::class)]
#[Group('apex_region_backgrounds')]
class RegionBackgroundRgbaTest extends TestCase {

  /**
   * Valid values and their exact output.
   *
   * @return array<string, array{string, float, string}>
   *   Provider rows.
   */
  public static function validProvider(): array {
    return [
      'lower' => ['#aabbcc', 0.5, 'rgba(170, 187, 204, 0.5)'],
      'upper' => ['#AABBCC', 1.0, 'rgba(170, 187, 204, 1)'],
      'black' => ['#000000', 0.0, 'rgba(0, 0, 0, 0)'],
      'alpha 3 places' => ['#ff0000', 0.125, 'rgba(255, 0, 0, 0.125)'],
    ];
  }

  /**
   * Valid input renders byte-identically to before the delegation.
   */
  #[DataProvider('validProvider')]
  public function testValidBytes(string $hex, float $alpha, string $expected): void {
    $service = (new \ReflectionClass(RegionBackgroundCssService::class))
      ->newInstanceWithoutConstructor();
    $method = new \ReflectionMethod($service, 'rgba');
    self::assertSame($expected, $method->invoke($service, $hex, $alpha));
  }

}
