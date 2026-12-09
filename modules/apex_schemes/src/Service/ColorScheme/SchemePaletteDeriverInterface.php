<?php

declare(strict_types=1);

namespace Drupal\apex_schemes\Service\ColorScheme;

/**
 * Derives a 5-role display palette from a scheme's stored region colors.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface SchemePaletteDeriverInterface {

  /**
   * Derives the five picker-swatch roles from per-region color values.
   *
   * @param array<string, mixed> $regions
   *   Region id => (color key => hex), as stored on a color_scheme entity.
   *   Non-array regions and non-hex values are ignored rather than fatal:
   *   this reads config that predates any given version of the schema.
   *
   * @return array{primary: string, secondary: string, accent: string, ink_light: string, ink_dark: string}
   *   Role => hex. Every role is always present, so callers never have to
   *   null-check a swatch.
   */
  public function deriveFromRegions(array $regions): array;

}
