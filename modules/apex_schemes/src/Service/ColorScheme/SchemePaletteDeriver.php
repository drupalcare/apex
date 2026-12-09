<?php

declare(strict_types=1);

namespace Drupal\apex_schemes\Service\ColorScheme;

use Drupal\apex_color\Service\Color\ColorUtilityInterface;
use Drupal\apex_schemes\PaletteRole;

/**
 * Derives a 5-role display palette from a scheme's stored region colors.
 *
 * Predefined schemes declare five seeds in template YAML
 * (`curator.palette`); a scheme built through the add form stores ~32 regions
 * of derived output and nothing naming a role, so the picker would show five
 * grays.
 *
 * Deriving is preferred over storing seeds back onto the entity:
 * `engine_palette` is the engine's input (the edit form reads it back as seed
 * defaults), so writing derived colors into it would silently change the
 * next edit's output. One field, one meaning.
 *
 * The result is display-only: it selects swatches, never renders CSS.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class SchemePaletteDeriver implements SchemePaletteDeriverInterface {

  /**
   * Saturation at or above which a color counts as chromatic (0-100).
   *
   * Below this a color reads as a gray to the eye, so it belongs in the
   * neutral pair rather than competing to be the brand color.
   */
  private const CHROMATIC_MIN_SATURATION = 20;

  /**
   * Saturation at or below which a color is a candidate neutral (0-100).
   */
  private const NEUTRAL_MAX_SATURATION = 12;

  /**
   * Lightness bounds a chromatic color must sit within (0-100).
   *
   * Near-black and near-white keep their hue numerically but show as black
   * or white in a 20px swatch, so they are neutrals in practice.
   */
  private const CHROMATIC_MIN_LIGHTNESS = 8;
  private const CHROMATIC_MAX_LIGHTNESS = 92;

  public function __construct(
    private readonly ColorUtilityInterface $colorUtility,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function deriveFromRegions(array $regions): array {
    $counts = $this->collectHexCounts($regions);
    if ($counts === []) {
      return PaletteRole::NEUTRAL_FALLBACK;
    }

    $hsl = [];
    foreach (array_keys($counts) as $hex) {
      $hsl[$hex] = $this->colorUtility->hexToHsl($hex);
    }

    [$light, $dark] = $this->pickNeutrals($hsl);
    [$primary, $secondary, $accent] = $this->pickChromatics(
      $hsl,
      $counts,
      $dark,
    );

    return [
      'primary' => $primary,
      'secondary' => $secondary,
      'accent' => $accent,
      'ink_light' => $light,
      'ink_dark' => $dark,
    ];
  }

  /**
   * Flattens the region tree to hex => number of times it appears.
   *
   * Frequency is a proxy for prominence: a color used across many regions
   * outranks one on a single hover state.
   *
   * @param array<string, mixed> $regions
   *   Region id => (color key => hex).
   *
   * @return array<string, int>
   *   Lowercased hex => occurrence count.
   */
  private function collectHexCounts(array $regions): array {
    $counts = [];
    foreach ($regions as $colors) {
      if (!is_array($colors)) {
        continue;
      }
      foreach ($colors as $value) {
        if (!is_string($value)) {
          continue;
        }
        $hex = strtolower(trim($value));
        if (preg_match('/^#[0-9a-f]{6}$/', $hex) !== 1) {
          continue;
        }
        $counts[$hex] = ($counts[$hex] ?? 0) + 1;
      }
    }
    return $counts;
  }

  /**
   * Picks the light and dark neutral anchors.
   *
   * Prefers genuinely desaturated colors; a scheme with no gray at all
   * (every value tinted) still needs two anchors, so it falls back to the
   * lightness extremes of whatever it has.
   *
   * @param array<string, array{h: int, s: int, l: int}> $hsl
   *   Hex => HSL.
   *
   * @return array{string, string}
   *   The light neutral and the dark neutral.
   */
  private function pickNeutrals(array $hsl): array {
    $candidates = array_filter(
      $hsl,
      static fn(array $c): bool => $c['s'] <= self::NEUTRAL_MAX_SATURATION,
    );
    if ($candidates === []) {
      $candidates = $hsl;
    }

    $light = NULL;
    $dark = NULL;
    foreach ($candidates as $hex => $c) {
      if ($light === NULL || $c['l'] > $candidates[$light]['l']) {
        $light = $hex;
      }
      if ($dark === NULL || $c['l'] < $candidates[$dark]['l']) {
        $dark = $hex;
      }
    }

    return [(string) $light, (string) $dark];
  }

  /**
   * Picks primary, secondary and accent, spread as far apart in hue as it can.
   *
   * The three most common chromatic colors would be near neighbors (a
   * complementary scheme stores few shades of its complement); choosing for
   * hue distance shows what makes the scheme distinctive.
   *
   * @param array<string, array{h: int, s: int, l: int}> $hsl
   *   Hex => HSL.
   * @param array<string, int> $counts
   *   Hex => occurrence count.
   * @param string $fallback
   *   Color to pad with when the scheme has fewer than three chromatics
   *   (a grayscale scheme legitimately has none).
   *
   * @return array{string, string, string}
   *   Primary, secondary and accent.
   */
  private function pickChromatics(
    array $hsl,
    array $counts,
    string $fallback,
  ): array {
    $chromatic = array_filter(
      $hsl,
      static fn(array $c): bool => $c['s'] >= self::CHROMATIC_MIN_SATURATION
        && $c['l'] >= self::CHROMATIC_MIN_LIGHTNESS
        && $c['l'] <= self::CHROMATIC_MAX_LIGHTNESS,
    );
    if ($chromatic === []) {
      return [$fallback, $fallback, $fallback];
    }

    // Most-used first, then most saturated, then hex — a total order, so
    // the same scheme always yields the same swatches.
    $ranked = array_keys($chromatic);
    usort($ranked, static function (string $a, string $b) use ($counts, $chromatic): int {
      return [$counts[$b], $chromatic[$b]['s'], $a]
        <=> [$counts[$a], $chromatic[$a]['s'], $b];
    });

    $primary = $ranked[0];
    $rest = array_slice($ranked, 1);
    if ($rest === []) {
      return [$primary, $primary, $primary];
    }

    // The accent is the strongest counterpoint: furthest in hue from the
    // primary.
    $accent = $this->furthestFrom($rest, [$primary], $chromatic);
    $rest = array_values(array_diff($rest, [$accent]));
    if ($rest === []) {
      return [$primary, $primary, $accent];
    }

    // The secondary fills the widest remaining gap between the two.
    $secondary = $this->furthestFrom($rest, [$primary, $accent], $chromatic);

    return [$primary, $secondary, $accent];
  }

  /**
   * Returns the candidate whose nearest anchor is furthest away in hue.
   *
   * @param list<string> $candidates
   *   Hex values to choose from. Never empty.
   * @param list<string> $anchors
   *   Hex values to stay away from.
   * @param array<string, array{h: int, s: int, l: int}> $hsl
   *   Hex => HSL for every candidate and anchor.
   *
   * @return string
   *   The winning hex.
   */
  private function furthestFrom(
    array $candidates,
    array $anchors,
    array $hsl,
  ): string {
    $best = $candidates[0];
    $bestDistance = -1;
    foreach ($candidates as $hex) {
      $nearest = 360;
      foreach ($anchors as $anchor) {
        $nearest = min(
          $nearest,
          $this->hueDistance($hsl[$hex]['h'], $hsl[$anchor]['h']),
        );
      }
      if ($nearest > $bestDistance) {
        $bestDistance = $nearest;
        $best = $hex;
      }
    }
    return $best;
  }

  /**
   * Shortest distance between two hues on the 360-degree color wheel.
   *
   * @param int $a
   *   First hue.
   * @param int $b
   *   Second hue.
   *
   * @return int
   *   Distance in degrees, 0-180.
   */
  private function hueDistance(int $a, int $b): int {
    $diff = abs($a - $b) % 360;
    return $diff > 180 ? 360 - $diff : $diff;
  }

}
