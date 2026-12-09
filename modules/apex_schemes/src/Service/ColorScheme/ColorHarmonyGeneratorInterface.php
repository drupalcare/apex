<?php

declare(strict_types=1);

namespace Drupal\apex_schemes\Service\ColorScheme;

/**
 * Chooses five seed colors from one, using color theory.
 *
 * Two methods, deliberately narrow: a consumer needing color maths injects
 * `ColorUtilityInterface` from its owner rather than through a wrapper.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface ColorHarmonyGeneratorInterface {

  /**
   * Turns one base color and a harmony into the engine's five seed roles.
   *
   * The harmony method stops at choosing five colors; the scheme engine
   * turns them into 32 regions (docs/architecture/LIGHT-DARK-MIXED.md § 7).
   *
   * The two neutral seeds are the base color at very low chroma rather than
   * a fixed gray pair, so the neutrals belong to the scheme's hue. They seed
   * hue and chroma only; the ramp builder overrides their lightness.
   *
   * @param string $baseColor
   *   The base color in hex format.
   * @param string $harmonyType
   *   The harmony type: complementary, analogous, triadic,
   *   split_complementary, tetradic or monochromatic.
   *
   * @return array<string, string>
   *   The five PaletteRole keys mapped to hex values.
   */
  public function harmonySeeds(string $baseColor, string $harmonyType): array;

  /**
   * Gets the available color harmony types.
   *
   * @return array<string, string>
   *   Harmony type machine name => human-readable label.
   */
  public function getHarmonyTypes(): array;

}
