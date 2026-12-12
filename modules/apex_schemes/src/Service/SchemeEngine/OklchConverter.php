<?php

declare(strict_types=1);

namespace Drupal\apex_schemes\Service\SchemeEngine;

use Drupal\Component\Utility\Color;

/**
 * OKLCH color space converter.
 *
 * Converts between hex (sRGB) and OKLCH using the math from
 * Bjorn Ottosson's OKLAB specification. The conversion chain:
 *
 *   Hex -> sRGB -> Linear RGB -> XYZ (D65) -> OKLAB -> OKLCH
 *   OKLCH -> OKLAB -> XYZ (D65) -> Linear RGB -> sRGB -> Hex
 *
 * No external dependencies — pure math implementation.
 *
 * @see https://bottosson.github.io/posts/oklab/
 *
 * @package Drupal\apex_schemes\Service\SchemeEngine
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class OklchConverter implements OklchConverterInterface {

  /**
   * {@inheritdoc}
   */
  public function hexToOklch(string $hex): array {
    [$r, $g, $b] = $this->hexToSrgb($hex);
    [$lr, $lg, $lb] = $this->srgbToLinear($r, $g, $b);
    [$okl, $oka, $okb] = $this->linearRgbToOklab($lr, $lg, $lb);
    return $this->oklabToOklch($okl, $oka, $okb);
  }

  /**
   * {@inheritdoc}
   */
  public function oklchToHex(
    float $l,
    float $c,
    float $h,
  ): string {
    [$okl, $oka, $okb] = $this->oklchToOklab($l, $c, $h);
    [$lr, $lg, $lb] = $this->oklabToLinearRgb($okl, $oka, $okb);
    [$r, $g, $b] = $this->linearToSrgb($lr, $lg, $lb);
    return $this->srgbToHex($r, $g, $b);
  }

  /**
   * {@inheritdoc}
   */
  public function adjustLightness(
    string $hex,
    float $targetL,
  ): string {
    $oklch = $this->hexToOklch($hex);
    return $this->oklchToHex(
      max(0.0, min(1.0, $targetL)),
      $oklch['c'],
      $oklch['h'],
    );
  }

  /**
   * {@inheritdoc}
   */
  public function shiftHue(
    string $hex,
    float $degrees,
  ): string {
    $oklch = $this->hexToOklch($hex);
    $newHue = fmod($oklch['h'] + $degrees + 360, 360);
    return $this->oklchToHex(
      $oklch['l'],
      $oklch['c'],
      $newHue,
    );
  }

  /**
   * {@inheritdoc}
   */
  public function maxChroma(
    float $l,
    float $h,
  ): float {
    // Bisection rather than an analytic solve: the sRGB gamut boundary in
    // OKLCH has no closed form, and 40 halvings of a 0.45 span land within
    // 4e-13 — far below the 1/255 that a hex channel can express.
    $lo = 0.0;
    $hi = 0.45;
    for ($i = 0; $i < 40; $i++) {
      $mid = ($lo + $hi) / 2;
      if ($this->isInGamut($l, $mid, $h)) {
        $lo = $mid;
      }
      else {
        $hi = $mid;
      }
    }
    return $lo;
  }

  /**
   * Whether an OKLCH triple has an sRGB representation.
   *
   * The tolerance absorbs float error at the boundary; without it a color
   * that rounds to a valid hex is reported out of gamut.
   *
   * @param float $l
   *   OKLCH lightness (0-1).
   * @param float $c
   *   OKLCH chroma.
   * @param float $h
   *   OKLCH hue in degrees.
   *
   * @return bool
   *   TRUE when every linear channel lies within [0, 1].
   */
  private function isInGamut(float $l, float $c, float $h): bool {
    [$okl, $oka, $okb] = $this->oklchToOklab($l, $c, $h);
    foreach ($this->oklabToLinearRgb($okl, $oka, $okb) as $channel) {
      if ($channel < -0.0005 || $channel > 1.0005) {
        return FALSE;
      }
    }
    return TRUE;
  }

  /**
   * {@inheritdoc}
   */
  public function scaleChroma(
    string $hex,
    float $scale,
  ): string {
    $oklch = $this->hexToOklch($hex);
    return $this->oklchToHex(
      $oklch['l'],
      max(0.0, $oklch['c'] * $scale),
      $oklch['h'],
    );
  }

  /**
   * Converts hex to sRGB (0-1 range).
   *
   * @param string $hex
   *   Hex color string. Anything that is not a 3- or 6-digit hex converts as
   *   black.
   *
   * @return array{float, float, float}
   *   sRGB values (0-1).
   */
  private function hexToSrgb(string $hex): array {
    // trim() first: core's regex accepts a trailing newline that hexToRgb()
    // then mis-parses.
    $hex = ltrim(trim($hex), '#');
    // Core owns hex validity and parsing. Input that is not a 3- or 6-digit
    // hex (a keyword such as 'transparent', an alpha form) is not a color we
    // can convert; it yields black rather than an exception on a render path.
    if (!Color::validateHex($hex)) {
      return [0.0, 0.0, 0.0];
    }
    $rgb = Color::hexToRgb($hex);
    return [
      $rgb['red'] / 255,
      $rgb['green'] / 255,
      $rgb['blue'] / 255,
    ];
  }

  /**
   * Converts sRGB (0-1) to hex.
   *
   * @param float $r
   *   Red (0-1).
   * @param float $g
   *   Green (0-1).
   * @param float $b
   *   Blue (0-1).
   *
   * @return string
   *   Hex color string.
   */
  private function srgbToHex(
    float $r,
    float $g,
    float $b,
  ): string {
    $r = (int) round(max(0, min(255, $r * 255)));
    $g = (int) round(max(0, min(255, $g * 255)));
    $b = (int) round(max(0, min(255, $b * 255)));
    return sprintf('#%02x%02x%02x', $r, $g, $b);
  }

  /**
   * Converts sRGB to linear RGB.
   *
   * @param float $r
   *   sRGB red (0-1).
   * @param float $g
   *   sRGB green (0-1).
   * @param float $b
   *   sRGB blue (0-1).
   *
   * @return array{float, float, float}
   *   Linear RGB values.
   */
  private function srgbToLinear(
    float $r,
    float $g,
    float $b,
  ): array {
    return [
      $this->srgbChannelToLinear($r),
      $this->srgbChannelToLinear($g),
      $this->srgbChannelToLinear($b),
    ];
  }

  /**
   * Converts a single sRGB channel to linear.
   *
   * @param float $c
   *   sRGB channel value (0-1).
   *
   * @return float
   *   Linear value.
   */
  private function srgbChannelToLinear(float $c): float {
    if ($c <= 0.04045) {
      return $c / 12.92;
    }
    return (($c + 0.055) / 1.055) ** 2.4;
  }

  /**
   * Converts linear RGB to sRGB.
   *
   * @param float $lr
   *   Linear red.
   * @param float $lg
   *   Linear green.
   * @param float $lb
   *   Linear blue.
   *
   * @return array{float, float, float}
   *   sRGB values (0-1).
   */
  private function linearToSrgb(
    float $lr,
    float $lg,
    float $lb,
  ): array {
    return [
      $this->linearChannelToSrgb($lr),
      $this->linearChannelToSrgb($lg),
      $this->linearChannelToSrgb($lb),
    ];
  }

  /**
   * Converts a single linear channel to sRGB.
   *
   * @param float $c
   *   Linear channel value.
   *
   * @return float
   *   sRGB value (0-1).
   */
  private function linearChannelToSrgb(float $c): float {
    $c = max(0.0, min(1.0, $c));
    if ($c <= 0.0031308) {
      return $c * 12.92;
    }
    return 1.055 * ($c ** (1.0 / 2.4)) - 0.055;
  }

  /**
   * Converts linear RGB to OKLAB.
   *
   * @param float $r
   *   Linear red.
   * @param float $g
   *   Linear green.
   * @param float $b
   *   Linear blue.
   *
   * @return array{float, float, float}
   *   OKLAB [L, a, b] values.
   */
  private function linearRgbToOklab(
    float $r,
    float $g,
    float $b,
  ): array {
    // Linear RGB -> LMS (cone response).
    $l = 0.4122214708 * $r + 0.5363325363 * $g
      + 0.0514459929 * $b;
    $m = 0.2119034982 * $r + 0.6806995451 * $g
      + 0.1073969566 * $b;
    $s = 0.0883024619 * $r + 0.2817188376 * $g
      + 0.6299787005 * $b;

    // Cube root (perceptual).
    $l = $this->cbrt($l);
    $m = $this->cbrt($m);
    $s = $this->cbrt($s);

    // LMS -> OKLAB.
    return [
      0.2104542553 * $l + 0.7936177850 * $m
        - 0.0040720468 * $s,
      1.9779984951 * $l - 2.4285922050 * $m
        + 0.4505937099 * $s,
      0.0259040371 * $l + 0.7827717662 * $m
        - 0.8086757660 * $s,
    ];
  }

  /**
   * Converts OKLAB to linear RGB.
   *
   * @param float $okl
   *   OKLAB L (lightness).
   * @param float $oka
   *   OKLAB a (green-red axis).
   * @param float $okb
   *   OKLAB b (blue-yellow axis).
   *
   * @return array{float, float, float}
   *   Linear RGB values.
   */
  private function oklabToLinearRgb(
    float $okl,
    float $oka,
    float $okb,
  ): array {
    // OKLAB -> LMS.
    $l = $okl + 0.3963377774 * $oka + 0.2158037573 * $okb;
    $m = $okl - 0.1055613458 * $oka - 0.0638541728 * $okb;
    $s = $okl - 0.0894841775 * $oka - 1.2914855480 * $okb;

    // Cube (reverse perceptual).
    $l = $l * $l * $l;
    $m = $m * $m * $m;
    $s = $s * $s * $s;

    // LMS -> Linear RGB.
    return [
      4.0767416621 * $l - 3.3077115913 * $m
        + 0.2309699292 * $s,
      -1.2684380046 * $l + 2.6097574011 * $m
        - 0.3413193965 * $s,
      -0.0041960863 * $l - 0.7034186147 * $m
        + 1.7076147010 * $s,
    ];
  }

  /**
   * Converts OKLAB to OKLCH.
   *
   * @param float $l
   *   OKLAB lightness.
   * @param float $a
   *   OKLAB a axis.
   * @param float $b
   *   OKLAB b axis.
   *
   * @return array{l: float, c: float, h: float}
   *   OKLCH values.
   */
  private function oklabToOklch(
    float $l,
    float $a,
    float $b,
  ): array {
    $c = sqrt($a * $a + $b * $b);
    $h = 0.0;

    if ($c > 0.0001) {
      $h = atan2($b, $a) * (180 / M_PI);
      if ($h < 0) {
        $h += 360;
      }
    }

    return ['l' => $l, 'c' => $c, 'h' => $h];
  }

  /**
   * Converts OKLCH to OKLAB.
   *
   * @param float $l
   *   Lightness (0-1).
   * @param float $c
   *   Chroma (0+).
   * @param float $h
   *   Hue (0-360 degrees).
   *
   * @return array{float, float, float}
   *   OKLAB [L, a, b] values.
   */
  private function oklchToOklab(
    float $l,
    float $c,
    float $h,
  ): array {
    $hRad = $h * (M_PI / 180);
    return [
      $l,
      $c * cos($hRad),
      $c * sin($hRad),
    ];
  }

  /**
   * Cube root that handles negative numbers.
   *
   * @param float $x
   *   The input value.
   *
   * @return float
   *   The cube root.
   */
  private function cbrt(float $x): float {
    if ($x >= 0) {
      return $x ** (1.0 / 3.0);
    }
    return -((-$x) ** (1.0 / 3.0));
  }

}
