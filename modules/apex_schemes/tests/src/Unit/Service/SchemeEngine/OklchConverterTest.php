<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_schemes\Unit\Service\SchemeEngine;

use Drupal\apex_schemes\Service\SchemeEngine\OklchConverter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Tests the OKLCH color space converter.
 *
 * Verified against known OKLCH values from oklch.org and
 * bottosson.github.io/posts/oklab/.
 *
 * @group apex_schemes
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(OklchConverter::class)]
class OklchConverterTest extends TestCase {

  /**
   * The converter under test.
   */
  private OklchConverter $converter;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->converter = new OklchConverter();
  }

  // =========================================================
  // Hex → OKLCH conversion.
  // =========================================================

  /**
   * Tests black conversion.
   */
  public function testBlackToOklch(): void {
    $oklch = $this->converter->hexToOklch('#000000');

    self::assertEqualsWithDelta(0.0, $oklch['l'], 0.01);
    self::assertEqualsWithDelta(0.0, $oklch['c'], 0.01);
  }

  /**
   * Tests white conversion.
   */
  public function testWhiteToOklch(): void {
    $oklch = $this->converter->hexToOklch('#ffffff');

    self::assertEqualsWithDelta(1.0, $oklch['l'], 0.01);
    self::assertEqualsWithDelta(0.0, $oklch['c'], 0.01);
  }

  /**
   * Tests pure red conversion.
   */
  public function testRedToOklch(): void {
    $oklch = $this->converter->hexToOklch('#ff0000');

    // Red: L ~0.63, C ~0.26, H ~29°.
    self::assertEqualsWithDelta(0.63, $oklch['l'], 0.02);
    self::assertGreaterThan(0.2, $oklch['c']);
    self::assertEqualsWithDelta(29, $oklch['h'], 5);
  }

  /**
   * Tests pure green conversion.
   */
  public function testGreenToOklch(): void {
    $oklch = $this->converter->hexToOklch('#00ff00');

    // Green: L ~0.87, C ~0.29, H ~142°.
    self::assertEqualsWithDelta(0.87, $oklch['l'], 0.02);
    self::assertGreaterThan(0.2, $oklch['c']);
    self::assertEqualsWithDelta(142, $oklch['h'], 5);
  }

  /**
   * Tests pure blue conversion.
   */
  public function testBlueToOklch(): void {
    $oklch = $this->converter->hexToOklch('#0000ff');

    // Blue: L ~0.45, C ~0.31, H ~264°.
    self::assertEqualsWithDelta(0.45, $oklch['l'], 0.02);
    self::assertGreaterThan(0.2, $oklch['c']);
    self::assertEqualsWithDelta(264, $oklch['h'], 5);
  }

  /**
   * Tests mid-gray conversion (achromatic).
   */
  public function testMidGrayToOklch(): void {
    $oklch = $this->converter->hexToOklch('#808080');

    // Gray: L ~0.60, C ~0 (achromatic).
    self::assertEqualsWithDelta(0.60, $oklch['l'], 0.03);
    self::assertLessThan(0.01, $oklch['c']);
  }

  /**
   * Tests our navy seed color.
   */
  public function testNavySeedColor(): void {
    $oklch = $this->converter->hexToOklch('#1a5276');

    // Navy: should be dark (L < 0.5), moderate chroma, blue hue.
    self::assertLessThan(0.5, $oklch['l']);
    self::assertGreaterThan(0.03, $oklch['c']);
    self::assertGreaterThan(200, $oklch['h']);
    self::assertLessThan(270, $oklch['h']);
  }

  // =========================================================
  // OKLCH → Hex roundtrip.
  // =========================================================

  /**
   * Tests black roundtrip.
   */
  public function testBlackRoundtrip(): void {
    $hex = $this->converter->oklchToHex(0.0, 0.0, 0.0);
    self::assertSame('#000000', $hex);
  }

  /**
   * Tests white roundtrip.
   */
  public function testWhiteRoundtrip(): void {
    $hex = $this->converter->oklchToHex(1.0, 0.0, 0.0);
    self::assertSame('#ffffff', $hex);
  }

  /**
   * Tests hex roundtrip accuracy.
   */
  #[DataProvider('roundtripProvider')]
  public function testHexRoundtrip(string $input): void {
    $oklch = $this->converter->hexToOklch($input);
    $output = $this->converter->oklchToHex(
      $oklch['l'],
      $oklch['c'],
      $oklch['h'],
    );

    // Roundtrip should be within 1 step per channel.
    $inputR = (int) hexdec(substr(ltrim($input, '#'), 0, 2));
    $inputG = (int) hexdec(substr(ltrim($input, '#'), 2, 2));
    $inputB = (int) hexdec(substr(ltrim($input, '#'), 4, 2));

    $outputR = (int) hexdec(substr(ltrim($output, '#'), 0, 2));
    $outputG = (int) hexdec(substr(ltrim($output, '#'), 2, 2));
    $outputB = (int) hexdec(substr(ltrim($output, '#'), 4, 2));

    self::assertEqualsWithDelta(
      $inputR,
      $outputR,
      2,
      "Red channel roundtrip for {$input}",
    );
    self::assertEqualsWithDelta(
      $inputG,
      $outputG,
      2,
      "Green channel roundtrip for {$input}",
    );
    self::assertEqualsWithDelta(
      $inputB,
      $outputB,
      2,
      "Blue channel roundtrip for {$input}",
    );
  }

  /**
   * Provides hex colors for roundtrip testing.
   *
   * @return array<string, array{string}>
   *   Test cases.
   */
  public static function roundtripProvider(): array {
    return [
      'black' => ['#000000'],
      'white' => ['#ffffff'],
      'red' => ['#ff0000'],
      'green' => ['#00ff00'],
      'blue' => ['#0000ff'],
      'navy seed' => ['#1a5276'],
      'coral' => ['#ff6b6b'],
      'teal' => ['#2e8b8b'],
      'gold' => ['#f39c12'],
      'purple' => ['#6d28d9'],
      'mid gray' => ['#808080'],
      'dark gray' => ['#333333'],
      'light gray' => ['#cccccc'],
    ];
  }

  // =========================================================
  // Lightness adjustment.
  // =========================================================

  /**
   * Tests adjusting lightness to dark.
   */
  public function testAdjustLightnessDark(): void {
    $dark = $this->converter->adjustLightness('#1a5276', 0.15);
    $oklch = $this->converter->hexToOklch($dark);

    self::assertEqualsWithDelta(0.15, $oklch['l'], 0.02);
  }

  /**
   * Tests adjusting lightness to light.
   */
  public function testAdjustLightnessLight(): void {
    $light = $this->converter->adjustLightness('#1a5276', 0.90);
    $oklch = $this->converter->hexToOklch($light);

    self::assertEqualsWithDelta(0.90, $oklch['l'], 0.02);
  }

  /**
   * Tests lightness clamping at 0.
   */
  public function testAdjustLightnessClampLow(): void {
    $result = $this->converter->adjustLightness('#808080', -0.5);
    $oklch = $this->converter->hexToOklch($result);

    self::assertEqualsWithDelta(0.0, $oklch['l'], 0.02);
  }

  /**
   * Tests lightness clamping at 1.
   */
  public function testAdjustLightnessClampHigh(): void {
    $result = $this->converter->adjustLightness('#808080', 1.5);
    $oklch = $this->converter->hexToOklch($result);

    self::assertEqualsWithDelta(1.0, $oklch['l'], 0.02);
  }

  // =========================================================
  // Hue shifting.
  // =========================================================

  /**
   * Tests complementary hue shift (180 degrees).
   */
  public function testComplementaryHueShift(): void {
    $original = $this->converter->hexToOklch('#1a5276');
    $shifted = $this->converter->shiftHue('#1a5276', 180);
    $shiftedOklch = $this->converter->hexToOklch($shifted);

    // Hue should differ by ~180 degrees.
    $hueDiff = abs($shiftedOklch['h'] - $original['h']);
    if ($hueDiff > 180) {
      $hueDiff = 360 - $hueDiff;
    }
    self::assertEqualsWithDelta(180, $hueDiff, 5);

    // Lightness should be preserved.
    self::assertEqualsWithDelta(
      $original['l'],
      $shiftedOklch['l'],
      0.02,
    );
  }

  /**
   * Tests analogous hue shift (30 degrees).
   */
  public function testAnalogousHueShift(): void {
    $original = $this->converter->hexToOklch('#1a5276');
    $shifted = $this->converter->shiftHue('#1a5276', 30);
    $shiftedOklch = $this->converter->hexToOklch($shifted);

    $hueDiff = $shiftedOklch['h'] - $original['h'];
    if ($hueDiff < 0) {
      $hueDiff += 360;
    }
    self::assertEqualsWithDelta(30, $hueDiff, 5);
  }

  /**
   * Tests hue shift wraps around 360.
   */
  public function testHueShiftWraps(): void {
    // Color near 350° shifted by +30° should wrap to ~20°.
    $original = $this->converter->hexToOklch('#ff0000');
    // Red is ~29°; shifting by 340 should get us near 9°.
    $shifted = $this->converter->shiftHue('#ff0000', 340);
    $shiftedOklch = $this->converter->hexToOklch($shifted);

    // Hue should be in valid range.
    self::assertGreaterThanOrEqual(0, $shiftedOklch['h']);
    self::assertLessThan(360, $shiftedOklch['h']);
  }

  // =========================================================
  // Chroma scaling.
  // =========================================================

  /**
   * Tests reducing chroma (muting).
   */
  public function testScaleChromaDown(): void {
    $original = $this->converter->hexToOklch('#1a5276');
    $muted = $this->converter->scaleChroma('#1a5276', 0.5);
    $mutedOklch = $this->converter->hexToOklch($muted);

    self::assertLessThan($original['c'], $mutedOklch['c']);
  }

  /**
   * Tests increasing chroma (vivifying).
   */
  public function testScaleChromaUp(): void {
    $original = $this->converter->hexToOklch('#1a5276');
    $vivid = $this->converter->scaleChroma('#1a5276', 1.5);
    $vividOklch = $this->converter->hexToOklch($vivid);

    // Chroma should increase (may be clamped by gamut).
    self::assertGreaterThanOrEqual(
      $original['c'],
      $vividOklch['c'] + 0.01,
    );
  }

  /**
   * Tests zero chroma produces gray.
   */
  public function testZeroChromaIsGray(): void {
    $gray = $this->converter->scaleChroma('#1a5276', 0.0);
    $grayOklch = $this->converter->hexToOklch($gray);

    self::assertLessThan(0.01, $grayOklch['c']);
  }

  // =========================================================
  // Edge cases.
  // =========================================================

  /**
   * Tests 3-digit hex input.
   */
  public function testThreeDigitHex(): void {
    $oklch = $this->converter->hexToOklch('#f00');

    // Should work like #ff0000.
    self::assertEqualsWithDelta(0.63, $oklch['l'], 0.02);
  }

  /**
   * Tests perceptual uniformity — same L looks same brightness.
   */
  public function testPerceptualUniformity(): void {
    // Generate two colors with same L but different H.
    $color1 = $this->converter->oklchToHex(0.7, 0.1, 30);
    $color2 = $this->converter->oklchToHex(0.7, 0.1, 200);

    $oklch1 = $this->converter->hexToOklch($color1);
    $oklch2 = $this->converter->hexToOklch($color2);

    // Lightness should be nearly identical despite different hue.
    self::assertEqualsWithDelta(
      $oklch1['l'],
      $oklch2['l'],
      0.02,
      'Same OKLCH L should produce same perceived lightness.',
    );
  }

}
