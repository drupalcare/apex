<?php

declare(strict_types=1);

namespace Drupal\apex_color\Service\Color;

use Drupal\Component\Utility\Color;

/**
 * Provides color manipulation utilities.
 *
 * The color theory algorithms shared by apex_schemes.
 *
 * @package Drupal\apex_color\Service\Color
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class ColorUtility implements ColorUtilityInterface {

  /**
   * Fallback color for light surfaces.
   */
  private const FALLBACK_LIGHT = '#ffffff';

  /**
   * Fallback color for dark surfaces.
   */
  private const FALLBACK_DARK = '#000000';

  /**
   * Fallback color for invalid hex input.
   */
  private const FALLBACK_NEUTRAL = '#666666';

  /**
   * {@inheritdoc}
   */
  public function hexToHsl(string $hex): array {
    $hex = $this->normalizeHexColor($hex);
    $hex = ltrim($hex, '#');

    $rgb = Color::hexToRgb($hex);
    $r = $rgb['red'] / 255;
    $g = $rgb['green'] / 255;
    $b = $rgb['blue'] / 255;

    $max = max($r, $g, $b);
    $min = min($r, $g, $b);
    $l = ($max + $min) / 2;

    if ($max === $min) {
      $h = $s = 0;
    }
    else {
      $d = $max - $min;
      $s = $l > 0.5 ? $d / (2 - $max - $min) : $d / ($max + $min);

      $h = match ($max) {
        $r => (($g - $b) / $d + ($g < $b ? 6 : 0)) / 6,
        $g => (($b - $r) / $d + 2) / 6,
        $b => (($r - $g) / $d + 4) / 6,
        default => 0,
      };
    }

    return [
      'h' => (int) round($h * 360),
      's' => (int) round($s * 100),
      'l' => (int) round($l * 100),
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function hslToHex(float $h, float $s, float $l): string {
    $h = $h / 360;
    $s = $s / 100;
    $l = $l / 100;

    if ($s === 0.0) {
      $r = $g = $b = $l;
    }
    else {
      $q = $l < 0.5 ? $l * (1 + $s) : $l + $s - $l * $s;
      $p = 2 * $l - $q;
      $r = $this->hueToRgb($p, $q, $h + 1 / 3);
      $g = $this->hueToRgb($p, $q, $h);
      $b = $this->hueToRgb($p, $q, $h - 1 / 3);
    }

    return sprintf(
      '#%02x%02x%02x',
      (int) round($r * 255),
      (int) round($g * 255),
      (int) round($b * 255)
    );
  }

  /**
   * {@inheritdoc}
   */
  public function lighten(string $hex, float $percent): string {
    $hsl = $this->hexToHsl($hex);
    $hsl['l'] = min(100, $hsl['l'] + $percent);
    return $this->hslToHex($hsl['h'], $hsl['s'], $hsl['l']);
  }

  /**
   * {@inheritdoc}
   */
  public function darken(string $hex, float $percent): string {
    $hsl = $this->hexToHsl($hex);
    $hsl['l'] = max(0, $hsl['l'] - $percent);
    return $this->hslToHex($hsl['h'], $hsl['s'], $hsl['l']);
  }

  /**
   * {@inheritdoc}
   */
  public function calculateContrastRatio(string $color1, string $color2): float {
    $l1 = $this->getRelativeLuminance($color1);
    $l2 = $this->getRelativeLuminance($color2);

    $lighter = max($l1, $l2);
    $darker = min($l1, $l2);

    return ($lighter + 0.05) / ($darker + 0.05);
  }

  /**
   * {@inheritdoc}
   */
  public function ensureContrast(string $foreground, string $background, float $minRatio = 4.5): string {
    $foreground = $this->normalizeHexColor($foreground);
    $background = $this->normalizeHexColor($background);

    $ratio = $this->calculateContrastRatio($foreground, $background);

    if ($ratio >= $minRatio) {
      return $foreground;
    }

    // Determine if we should lighten or darken.
    $bgHsl = $this->hexToHsl($background);
    $shouldLighten = $bgHsl['l'] < 50;

    // Iteratively adjust until we meet the contrast requirement.
    $adjusted = $foreground;
    $iterations = 0;
    $maxIterations = 50;

    while ($ratio < $minRatio && $iterations < $maxIterations) {
      $adjusted = $shouldLighten
        ? $this->lighten($adjusted, 5)
        : $this->darken($adjusted, 5);

      $ratio = $this->calculateContrastRatio($adjusted, $background);
      $iterations++;
    }

    // If we still don't have enough contrast, use black or white.
    if ($ratio < $minRatio) {
      return $shouldLighten
        ? self::FALLBACK_LIGHT
        : self::FALLBACK_DARK;
    }

    return $adjusted;
  }

  /**
   * {@inheritdoc}
   */
  public function normalizeHexColor(string $hex): string {
    // Core validates (3- or 6-digit hex, optional '#'); APEX adds the 3-digit
    // expansion and the neutral fallback. trim() first: core's regex accepts a
    // trailing newline.
    $hex = trim($hex);
    if (!Color::validateHex($hex)) {
      return self::FALLBACK_NEUTRAL;
    }

    $hex = ltrim($hex, '#');

    // Expand 3-digit shorthand to 6-digit.
    if (strlen($hex) === 3) {
      $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
    }

    return '#' . strtolower($hex);
  }

  /**
   * {@inheritdoc}
   */
  public function detectThemeType(string $hex): string {
    $hsl = $this->hexToHsl($hex);
    return $hsl['l'] < 50 ? 'dark' : 'light';
  }

  /**
   * {@inheritdoc}
   */
  public function getRelativeLuminance(string $hex): float {
    $hex = $this->normalizeHexColor($hex);
    $hex = ltrim($hex, '#');

    $rgb = Color::hexToRgb($hex);
    $r = $rgb['red'] / 255;
    $g = $rgb['green'] / 255;
    $b = $rgb['blue'] / 255;

    $r = $r <= 0.03928 ? $r / 12.92 : pow(($r + 0.055) / 1.055, 2.4);
    $g = $g <= 0.03928 ? $g / 12.92 : pow(($g + 0.055) / 1.055, 2.4);
    $b = $b <= 0.03928 ? $b / 12.92 : pow(($b + 0.055) / 1.055, 2.4);

    return 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;
  }

  /**
   * {@inheritdoc}
   */
  public function generateRandomColor(): string {
    return sprintf('#%06x', mt_rand(0, 0xFFFFFF));
  }

  /**
   * {@inheritdoc}
   */
  public function meetsContrastRequirement(string $foreground, string $background, float $minRatio = 4.5): bool {
    return $this->calculateContrastRatio($foreground, $background) >= $minRatio;
  }

  /**
   * Helper function for HSL to RGB conversion.
   *
   * @param float $p
   *   The p value.
   * @param float $q
   *   The q value.
   * @param float $t
   *   The t value.
   *
   * @return float
   *   The RGB component value.
   */
  private function hueToRgb(float $p, float $q, float $t): float {
    if ($t < 0) {
      $t += 1;
    }
    if ($t > 1) {
      $t -= 1;
    }
    if ($t < 1 / 6) {
      return $p + ($q - $p) * 6 * $t;
    }
    if ($t < 1 / 2) {
      return $q;
    }
    if ($t < 2 / 3) {
      return $p + ($q - $p) * (2 / 3 - $t) * 6;
    }
    return $p;
  }

}
