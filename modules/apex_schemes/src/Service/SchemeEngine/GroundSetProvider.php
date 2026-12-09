<?php

declare(strict_types=1);

namespace Drupal\apex_schemes\Service\SchemeEngine;

use Drupal\apex_color\Service\Color\ColorUtilityInterface;
use Drupal\apex_schemes\GroundSet;
use Drupal\apex_schemes\SchemeMode;
use Drupal\Core\Extension\ExtensionPathResolver;
use Symfony\Component\Yaml\Yaml;

/**
 * Serves the neutral ground set and computes the tinted one.
 *
 * Neutral is served verbatim from data/ground-reference.json, the published
 * catalog; reproducing its formula here would create a second answer that
 * could drift silently. Its only readers are this class and its acceptance
 * test.
 *
 * Tinted is computed: the ground hue is the scheme's own primary, so there
 * is one tinted set per hue and the catalog can only publish samples,
 * which the acceptance test uses as an oracle across eight hues.
 *
 * Inputs are read from disk, each with one owner:
 * - okL per region per band: data/ground_ladder.yml, never recomputed here.
 * - hue: the scheme's `primary`; a ground seed below the chroma noise floor
 *   has no usable hue.
 *
 * The frame carries the chosen step's chroma (C 0.008 `tinted`, C 0.030
 * `saturated`); the canvas and six reading regions carry C 0.000. That split
 * is tinted-only: a neutral scheme has no tint to withhold.
 *
 * The tinted path matches the published figures byte-exactly on 14-29 of 32
 * surfaces and is one 1/255 step off in one channel on the rest, an accepted
 * OKLCH-to-hex rounding difference. The neutral path does no arithmetic.
 *
 * @package Drupal\apex_schemes\Service\SchemeEngine
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class GroundSetProvider implements GroundSetProviderInterface {

  /**
   * The published figure each mode reads from, for the neutral set.
   *
   * `mixed` is a real published figure, not composed here.
   */
  private const NEUTRAL_FIGURES = [
    'light' => 'Neutral Light',
    'dark' => 'Neutral Dark',
    'mixed' => 'Neutral Mixed',
  ];

  /**
   * Absolute OKLCH chroma on the tinted frame — the 25 non-reading surfaces.
   *
   * An absolute chroma, not a fraction of the gamut ceiling, and the same in
   * both bands (matching C/L would make the dark band invisibly gray).
   *
   * It is a detection threshold: at C 0.008 the surface sits 4-5 RGB levels
   * off neutral, so it reads as a chosen off-white or off-gray. C 0.012
   * reads as color and was rejected.
   */
  private const TINT_FRAME = 0.008;

  /**
   * Absolute OKLCH chroma on the saturated frame.
   *
   * A separate ground set because TINT_FRAME is a detection threshold, the
   * wrong answer for a site that wants a colored frame.
   *
   * 0.030 deliberately exceeds the reference's published `saturated` step of
   * 0.018 (universally in gamut, but only 9-10 RGB levels off neutral);
   * 0.030 lands at 12-18. Above it the gamut clamp starts skewing the
   * ladder: at 0.040 the lightest rungs stall at 12 levels while darker
   * rungs climb to 25. Frame surfaces clamped, measured across blue, red and
   * green: C 0.018 -> 0 of 25; 0.025 -> 3; 0.030 -> 6 (shipped); 0.040 -> 10;
   * 0.050 -> 14. The six that clamp at 0.030 are the lightest and still land
   * on a clear pale hue, so the frame deepens away from the reading column.
   */
  private const TINT_SATURATED = 0.030;

  /**
   * Absolute OKLCH chroma on the tinted reading column and canvas.
   *
   * Zero, and only in the tinted set: a tinted frame around a paper reading
   * column reads as a design, an all-tinted page as one color.
   */
  private const TINT_READING = 0.000;

  /**
   * Absolute OKLCH chroma on every neutral surface, reading column included.
   *
   * Not C 0.000: a pure gray reads as unchosen. The neutral set is served,
   * not computed; this is the number the served figures carry, which the
   * acceptance test's negative half depends on.
   */
  public const TINT_NEUTRAL = 0.004;

  /**
   * Contrast ratio every border sits at against its own surface.
   *
   * The mean of the two strong-rule values in the hand-built reference
   * palette (1.363 light, 1.449 dark). Deliberately not WCAG 1.4.11's 3:1: a
   * divider between two visible surfaces is not required non-text content.
   */
  private const BORDER_CONTRAST = 1.40;

  /**
   * Parsed reference catalog, keyed by figure name.
   *
   * @var array<string, mixed>|null
   */
  private ?array $figures = NULL;

  /**
   * Parsed ground ladder.
   *
   * @var array<string, mixed>|null
   */
  private ?array $ladder = NULL;

  /**
   * Constructs a GroundSetProvider.
   *
   * @param \Drupal\Core\Extension\ExtensionPathResolver $pathResolver
   *   Resolves this module's path so data/ can be located.
   * @param \Drupal\apex_schemes\Service\SchemeEngine\OklchConverterInterface $oklch
   *   Converts between hex and OKLCH, and answers the gamut ceiling.
   * @param \Drupal\apex_color\Service\Color\ColorUtilityInterface $colorUtility
   *   Supplies the WCAG contrast ratio the borders are solved against.
   */
  public function __construct(
    private readonly ExtensionPathResolver $pathResolver,
    private readonly OklchConverterInterface $oklch,
    private readonly ColorUtilityInterface $colorUtility,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function groundsFor(
    GroundSet $set,
    string $mode,
    string $primaryHex,
  ): GroundSurfaces {
    $mode = SchemeMode::coerce($mode)->value;

    // Random supplies no surfaces: the generator then keeps the grounds its
    // own ramps derived. Tinted and Saturated are one computation at two
    // chromas. `gradient` resolves exactly as `tinted` and is then painted
    // as a fade; neutral grounds would fade from the same color on every
    // scheme. The emitter steps the already-resolved background, so the fade
    // never introduces a color the scheme lacks.
    return match ($set) {
      GroundSet::Neutral => $this->publishedNeutral($mode),
      GroundSet::Tinted, GroundSet::Gradient => $this->computeTinted($mode, $primaryHex, self::TINT_FRAME),
      GroundSet::Saturated => $this->computeTinted($mode, $primaryHex, self::TINT_SATURATED),
      GroundSet::Random => GroundSurfaces::none(),
    };
  }

  /**
   * The published neutral figure for a mode, verbatim.
   *
   * @param string $mode
   *   An already-coerced page mode.
   *
   * @return \Drupal\apex_schemes\Service\SchemeEngine\GroundSurfaces
   *   The served pair, or an empty pair if the catalog cannot be read.
   */
  private function publishedNeutral(string $mode): GroundSurfaces {
    // No unknown-mode branch: the caller coerced, and a Kernel test walks
    // SchemeMode::values() to assert NEUTRAL_FIGURES covers every case.
    $figure = self::NEUTRAL_FIGURES[$mode];
    $surfaces = $this->catalogue()[$figure]['surfaces'] ?? NULL;

    if (!is_array($surfaces)) {
      return GroundSurfaces::none();
    }

    $backgrounds = [];
    $borders = [];
    foreach ($surfaces as $region => $values) {
      // Decoded file content: key and value types are unproven.
      if (!is_string($region) || !is_array($values)) {
        continue;
      }
      $background = $values['background'] ?? NULL;
      $border = $values['border'] ?? NULL;
      if (is_string($background) && $background !== '') {
        $backgrounds[$region] = $background;
      }
      if (is_string($border) && $border !== '') {
        $borders[$region] = $border;
      }
    }

    return new GroundSurfaces($backgrounds, $borders);
  }

  /**
   * A tinted set for a mode, computed from the scheme's primary hue.
   *
   * Serves both tinted steps; the step is the only difference, so the canvas
   * pin, reading-column rule and gamut clamp cannot drift between them.
   *
   * @param string $mode
   *   An already-coerced page mode.
   * @param string $primaryHex
   *   The scheme's `primary` seed.
   * @param float $frameChroma
   *   Absolute OKLCH chroma for the 25 frame surfaces — TINT_FRAME for
   *   `tinted`, TINT_SATURATED for `saturated`. Clamped per surface to the
   *   sRGB ceiling at that lightness and hue.
   *
   * @return \Drupal\apex_schemes\Service\SchemeEngine\GroundSurfaces
   *   The computed pair, or an empty pair if the ladder cannot be read.
   */
  private function computeTinted(
    string $mode,
    string $primaryHex,
    float $frameChroma,
  ): GroundSurfaces {
    $bands = $this->ladderKey('bands');
    $canvases = $this->ladderKey('canvas');

    if ($bands === [] || $canvases === []) {
      return GroundSurfaces::none();
    }

    $hue = $this->oklch->hexToOklch($primaryHex)['h'];
    $reading = $this->readingSurfaces();
    $bandOf = $this->bandAssignments($mode);
    $canvas = $canvases[$mode] ?? NULL;

    $backgrounds = [];
    foreach ($bands as $region => $perBand) {
      if (!is_string($region) || !is_array($perBand)) {
        continue;
      }

      // The canvas is pinned and hue-free in every scheme; the band ground
      // is solved backwards from it.
      if ($region === 'apex_page') {
        if (is_string($canvas) && $canvas !== '') {
          $backgrounds[$region] = $canvas;
        }
        continue;
      }

      $lightness = $perBand[$bandOf[$region] ?? $mode] ?? NULL;
      if (!is_numeric($lightness)) {
        continue;
      }

      $lightness = (float) $lightness;
      // The reading column stays paper at every tint step.
      $chroma = in_array($region, $reading, TRUE)
        ? self::TINT_READING
        : $frameChroma;

      $backgrounds[$region] = $this->oklch->oklchToHex(
        $lightness,
        min($chroma, $this->oklch->maxChroma($lightness, $hue)),
        $hue,
      );
    }

    $borders = [];
    foreach ($backgrounds as $region => $hex) {
      $borders[$region] = $this->borderFor($hex);
    }

    return new GroundSurfaces($backgrounds, $borders);
  }

  /**
   * Solves a border for one surface.
   *
   * The border keeps its surface's hue and chroma and moves only in
   * lightness, away from the canvas (darker on light, lighter on dark).
   *
   * The target is a contrast ratio, not an okL step: the 32 regions sit at
   * different lightnesses, so a fixed step would draw uneven borders.
   *
   * @param string $hex
   *   The surface the border sits on.
   *
   * @return string
   *   The border hex.
   */
  private function borderFor(string $hex): string {
    $surface = $this->oklch->hexToOklch($hex);
    $lightness = $surface['l'];
    // Half-lightness is the divide, as in the field deriver.
    $up = $lightness <= 0.5;

    $lo = 0.0;
    $hi = 0.6;
    for ($i = 0; $i < 40; $i++) {
      $mid = ($lo + $hi) / 2;
      $candidate = $this->borderAt($surface, $lightness, $mid, $up);
      if ($this->colorUtility->calculateContrastRatio($hex, $candidate)
        < self::BORDER_CONTRAST) {
        $lo = $mid;
      }
      else {
        $hi = $mid;
      }
    }

    return $this->borderAt($surface, $lightness, ($lo + $hi) / 2, $up);
  }

  /**
   * One candidate border at a given lightness offset.
   *
   * @param array{l: float, c: float, h: float} $surface
   *   The surface in OKLCH.
   * @param float $lightness
   *   The surface's lightness.
   * @param float $offset
   *   How far to move, unsigned.
   * @param bool $up
   *   TRUE to move lighter, FALSE to move darker.
   *
   * @return string
   *   The candidate hex.
   */
  private function borderAt(
    array $surface,
    float $lightness,
    float $offset,
    bool $up,
  ): string {
    $target = $up ? $lightness + $offset : $lightness - $offset;
    // Stop short of black and white: at 0.0 and 1.0 hue and chroma are lost.
    $target = max(0.002, min(0.998, $target));

    return $this->oklch->oklchToHex(
      $target,
      min($surface['c'], $this->oklch->maxChroma($target, $surface['h'])),
      $surface['h'],
    );
  }

  /**
   * Which band each region reads from, in this mode.
   *
   * In `light` and `dark` every region reads the column of the same name; in
   * `mixed` the per-group band assignment is the whole definition of the mode.
   *
   * @param string $mode
   *   An already-coerced page mode.
   *
   * @return array<string, string>
   *   Region id => band name.
   */
  private function bandAssignments(string $mode): array {
    if ($mode !== SchemeMode::Mixed->value) {
      return [];
    }

    $mixed = $this->ladderKey('mixed_bands');
    $groups = $this->ladderKey('groups');
    $out = [];

    foreach ($groups as $group => $regions) {
      $band = $mixed[$group] ?? NULL;
      if (!is_string($group) || !is_array($regions) || !is_string($band)) {
        continue;
      }
      foreach ($regions as $region) {
        if (is_string($region)) {
          $out[$region] = $band;
        }
      }
    }

    return $out;
  }

  /**
   * The surfaces that never take the tint.
   *
   * @return list<string>
   *   Region ids: the pinned canvas and the six reading regions.
   */
  private function readingSurfaces(): array {
    $declared = $this->ladderKey('neutral_surfaces');
    $out = [];
    foreach ($declared as $region) {
      if (is_string($region)) {
        $out[] = $region;
      }
    }
    return $out;
  }

  /**
   * One top-level key of the ground ladder.
   *
   * @param string $key
   *   The key to read.
   *
   * @return array<string|int, mixed>
   *   The value, or an empty array when absent or not a list/map.
   */
  private function ladderKey(string $key): array {
    $value = $this->ladderData()[$key] ?? NULL;
    return is_array($value) ? $value : [];
  }

  /**
   * Reads and caches the ground ladder.
   *
   * @return array<string, mixed>
   *   The parsed ladder, or an empty array if it cannot be read.
   */
  private function ladderData(): array {
    if ($this->ladder !== NULL) {
      return $this->ladder;
    }

    $path = $this->dataPath('ground_ladder.yml');
    if ($path === NULL) {
      $this->ladder = [];
      return $this->ladder;
    }

    $parsed = Yaml::parseFile($path);
    $this->ladder = is_array($parsed) ? $parsed : [];
    return $this->ladder;
  }

  /**
   * Reads and caches the published reference catalog.
   *
   * It lives in data/, not tests/fixtures/, because this is runtime code.
   *
   * @return array<string, mixed>
   *   The parsed catalog, or an empty array if it cannot be read.
   */
  private function catalogue(): array {
    if ($this->figures !== NULL) {
      return $this->figures;
    }

    $path = $this->dataPath('ground-reference.json');
    if ($path === NULL) {
      $this->figures = [];
      return $this->figures;
    }

    $raw = file_get_contents($path);
    $decoded = is_string($raw) ? json_decode($raw, TRUE) : NULL;

    $this->figures = is_array($decoded) ? $decoded : [];
    return $this->figures;
  }

  /**
   * Locates one file under this module's data/ directory.
   *
   * @param string $file
   *   The file name.
   *
   * @return string|null
   *   The path, or NULL when the file is missing.
   */
  private function dataPath(string $file): ?string {
    $path = $this->pathResolver->getPath('module', 'apex_schemes')
      . '/data/' . $file;

    return is_file($path) ? $path : NULL;
  }

}
