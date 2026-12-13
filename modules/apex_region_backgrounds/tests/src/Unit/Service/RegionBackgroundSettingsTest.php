<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_region_backgrounds\Unit\Service;

use PHPUnit\Framework\Attributes\Group;
use Drupal\apex_region_backgrounds\Service\RegionBackground\RegionBackgroundSettings;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests the RegionBackgroundSettings value object predicates.
 *
 * @group apex_region_backgrounds
 */
#[CoversClass(RegionBackgroundSettings::class)]
#[Group('apex_region_backgrounds')]
final class RegionBackgroundSettingsTest extends UnitTestCase {

  /**
   * An empty VO has no configured layers.
   */
  public function testEmptyVoHasNothing(): void {
    $vo = new RegionBackgroundSettings(regionId: 'header');
    self::assertFalse($vo->hasAny());
    self::assertFalse($vo->hasColor());
    self::assertFalse($vo->hasImage());
    self::assertFalse($vo->hasGradient());
  }

  /**
   * A valid hex is detected as a configured color.
   */
  public function testSolidVsOverlayColor(): void {
    $solid = new RegionBackgroundSettings(
      regionId: 'header',
      colorHex: '#112233',
      colorOpacity: 100,
    );
    self::assertTrue($solid->hasColor());
    self::assertTrue($solid->hasSolidColor());
    self::assertFalse($solid->hasColorOverlay());

    $overlay = new RegionBackgroundSettings(
      regionId: 'header',
      colorHex: '#112233',
      colorOpacity: 40,
    );
    self::assertTrue($overlay->hasColor());
    self::assertFalse($overlay->hasSolidColor());
    self::assertTrue($overlay->hasColorOverlay());
  }

  /**
   * A half-configured gradient is NOT a gradient.
   */
  public function testHalfGradientIsNotAGradient(): void {
    $vo = new RegionBackgroundSettings(
      regionId: 'hero',
      colorHex: '#aaaaaa',
      gradientOn: TRUE,
      gradientColor2: '',
    );
    self::assertFalse($vo->hasGradient());
  }

  /**
   * A fully configured gradient reports as a gradient.
   */
  public function testFullGradient(): void {
    $vo = new RegionBackgroundSettings(
      regionId: 'hero',
      colorHex: '#aaaaaa',
      gradientOn: TRUE,
      gradientAngle: 90,
      gradientColor2: '#bbbbbb',
    );
    self::assertTrue($vo->hasGradient());
    self::assertTrue($vo->hasAny());
    // When gradient is on, the base color is absorbed into stop 1
    // and should NOT report as a standalone overlay or solid.
    self::assertFalse($vo->hasSolidColor());
    self::assertFalse($vo->hasColorOverlay());
  }

  /**
   * A non-empty image file URI marks the image layer configured.
   */
  public function testImagePresence(): void {
    $withImage = new RegionBackgroundSettings(
      regionId: 'header',
      imageFileUri: 'public://apex-region-backgrounds/header.jpg',
    );
    $withoutImage = new RegionBackgroundSettings(
      regionId: 'header',
      imageFileUri: '',
    );
    self::assertTrue($withImage->hasImage());
    self::assertFalse($withoutImage->hasImage());
  }

  /**
   * Opacity integers are mapped to 0..1 alpha decimals.
   */
  public function testAlphaAccessors(): void {
    $vo = new RegionBackgroundSettings(
      regionId: 'hero',
      colorOpacity: 50,
      gradientOpacity2: 75,
    );
    self::assertSame(0.5, $vo->colorAlpha());
    self::assertSame(0.75, $vo->gradientAlpha2());
  }

  /**
   * Invalid hex strings are rejected by hasColor().
   */
  public function testInvalidHexRejected(): void {
    $short = new RegionBackgroundSettings(
      regionId: 'x',
      colorHex: '#abc',
    );
    $noHash = new RegionBackgroundSettings(
      regionId: 'x',
      colorHex: 'abcdef',
    );
    $empty = new RegionBackgroundSettings(
      regionId: 'x',
      colorHex: '',
    );
    self::assertFalse($short->hasColor());
    self::assertFalse($noHash->hasColor());
    self::assertFalse($empty->hasColor());
  }

}
