<?php

declare(strict_types=1);

namespace Drupal\apex_schemes\Service\ColorScheme;

use Drupal\apex_color\Service\Color\ColorGeneratorInterface;
use Drupal\apex_color\Service\Color\ColorUtilityInterface;
use Drupal\apex_schemes\PaletteRole;

/**
 * Chooses five seed colors from one, using color theory.
 *
 * Deliberately narrow: turn one color and a harmony type into the five
 * seeds the engine expands. The engine builds the scheme (a second
 * scheme-building path is what docs/architecture/LIGHT-DARK-MIXED.md § 7
 * forbids), and a consumer needing color maths injects
 * `ColorUtilityInterface` from its owner rather than through a wrapper.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ColorHarmonyGenerator implements ColorHarmonyGeneratorInterface {

  /**
   * Saturation, in percent, for the two neutral seeds.
   *
   * Low enough to read as a neutral, high enough to clear the chroma noise
   * floor below which a seed's recorded hue is rounding error.
   */
  private const NEUTRAL_SATURATION = 8.0;

  /**
   * Placeholder lightness, in percent, for the light neutral seed.
   *
   * A placeholder: `OklchTonalRampBuilder` overrides a seed's lightness, so
   * this only decides which of the pair reads as the light one in the UI.
   */
  private const NEUTRAL_LIGHT_L = 94.0;

  /**
   * Placeholder lightness, in percent, for the dark neutral seed.
   */
  private const NEUTRAL_DARK_L = 16.0;

  /**
   * Constructs a ColorHarmonyGenerator service.
   *
   * @param \Drupal\apex_color\Service\Color\ColorUtilityInterface $colorUtility
   *   Normalizes the base color and converts it to and from HSL.
   * @param \Drupal\apex_color\Service\Color\ColorGeneratorInterface $colorGenerator
   *   Owns the harmony hue offsets and the lightness ladder.
   */
  public function __construct(
    private readonly ColorUtilityInterface $colorUtility,
    private readonly ColorGeneratorInterface $colorGenerator,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function harmonySeeds(string $baseColor, string $harmonyType): array {
    $base = $this->colorUtility->normalizeHexColor($baseColor);
    // Three slots, because the engine's brand roles are three. Asking for
    // five and taking the first three would return the same three plus two
    // lightness variants of them, which is not what `neutral_*` means.
    $palette = $this->colorGenerator->generatePalette($base, $harmonyType, 3);

    $hsl = $this->colorUtility->hexToHsl($base);

    return [
      PaletteRole::Primary->value => $base,
      PaletteRole::Secondary->value => $palette[1] ?? $base,
      PaletteRole::Accent->value => $palette[2] ?? ($palette[1] ?? $base),
      PaletteRole::InkLight->value => $this->colorUtility->hslToHex(
        $hsl['h'],
        self::NEUTRAL_SATURATION,
        self::NEUTRAL_LIGHT_L,
      ),
      PaletteRole::InkDark->value => $this->colorUtility->hslToHex(
        $hsl['h'],
        self::NEUTRAL_SATURATION,
        self::NEUTRAL_DARK_L,
      ),
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function getHarmonyTypes(): array {
    return $this->colorGenerator->getHarmonyTypes();
  }

}
