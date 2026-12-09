<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_region_backgrounds\Unit\Service;

use Drupal\apex_region_backgrounds\Service\RegionBackground\RegionBackgroundSettings;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the region-background hex guard against injection payloads.
 *
 * ColorHex is interpolated into generated CSS only when hasColor() /
 * hasGradient() report TRUE, so those predicates are the trust boundary.
 * Validation delegates to core Color::validateHex() while keeping the
 * module's strict `#RRGGBB` contract: hostile or malformed values must be
 * rejected, well-formed 6-digit hex accepted.
 *
 * @group apex_region_backgrounds
 */
#[CoversClass(RegionBackgroundSettings::class)]
#[Group('apex_region_backgrounds')]
final class RegionBackgroundSettingsColorTest extends UnitTestCase {

  /**
   * Hostile / malformed hex values are rejected by hasColor().
   *
   * @param string $value
   *   The untrusted color value.
   */
  #[DataProvider('rejectedColorProvider')]
  public function testRejectedColors(string $value): void {
    $vo = new RegionBackgroundSettings(
      regionId: 'header',
      colorHex: $value,
    );
    self::assertFalse(
      $vo->hasColor(),
      'A hostile or malformed color must not be treated as configured.',
    );
  }

  /**
   * Provides values that must not be accepted as a background color.
   *
   * @return array<string, array{string}>
   *   Test cases keyed by description.
   */
  public static function rejectedColorProvider(): array {
    return [
      'rule breakout' => ['#000;}html{display:none'],
      'url exfiltration' => ['url(javascript:alert(1))'],
      'three digit hex' => ['#abc'],
      'missing hash' => ['abcdef'],
      'named color' => ['red'],
      'empty' => [''],
      'trailing junk' => ['#112233;'],
    ];
  }

  /**
   * A well-formed 6-digit hex is accepted as a configured color.
   *
   * @param string $value
   *   A valid `#RRGGBB` color.
   */
  #[DataProvider('validColorProvider')]
  public function testValidColors(string $value): void {
    $vo = new RegionBackgroundSettings(
      regionId: 'header',
      colorHex: $value,
    );
    self::assertTrue($vo->hasColor());
  }

  /**
   * Provides well-formed `#RRGGBB` colors that must be accepted.
   *
   * @return array<string, array{string}>
   *   Test cases keyed by description.
   */
  public static function validColorProvider(): array {
    return [
      'lowercase' => ['#3498db'],
      'uppercase' => ['#AABBCC'],
      'black' => ['#000000'],
      'white' => ['#ffffff'],
    ];
  }

  /**
   * A gradient requires both stops to be valid hex.
   */
  public function testGradientRequiresTwoValidStops(): void {
    $hostileStop2 = new RegionBackgroundSettings(
      regionId: 'hero',
      colorHex: '#112233',
      gradientOn: TRUE,
      gradientColor2: 'red;}html{}',
    );
    self::assertFalse($hostileStop2->hasGradient());

    $valid = new RegionBackgroundSettings(
      regionId: 'hero',
      colorHex: '#112233',
      gradientOn: TRUE,
      gradientColor2: '#445566',
    );
    self::assertTrue($valid->hasGradient());
  }

}
