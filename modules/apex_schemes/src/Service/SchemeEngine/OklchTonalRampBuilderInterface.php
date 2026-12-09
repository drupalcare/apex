<?php

declare(strict_types=1);

namespace Drupal\apex_schemes\Service\SchemeEngine;

/**
 * Interface for expanding one hex color into an OKLCH lightness ramp.
 *
 * Each v3 template declares 5 hex values (`primary`, `secondary`, `accent`,
 * `ink_light`, `ink_dark`); filling 32 region backgrounds needs tonal
 * variations within each. Given one hex, this preserves its OKLCH hue and
 * chroma and produces a lightness ramp keyed by tone names `T0` ... `T100`.
 *
 * The fine light tones (T91-T98) let sibling-slot families sit within a
 * ~6% lightness band in light mode. Each of the 5 colors is expanded
 * independently into its own ramp.
 *
 * @package Drupal\apex_schemes\Service\SchemeEngine
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface OklchTonalRampBuilderInterface {

  /**
   * Builds a tonal ramp from one hex color.
   *
   * The input hex defines the OKLCH hue and chroma; the ramp varies
   * only lightness across the 22 named tone steps.
   *
   * @param string $hex
   *   A 6-digit hex color (with leading `#`). Case-insensitive.
   *
   * @return array<string, string>
   *   Map of tone key (`T0`..`T100`) to 6-digit lowercase hex value.
   *   `T0` is always `#000000` and `T100` is always `#ffffff`. The
   *   intermediate tones preserve the input's hue and chroma at
   *   different OKLCH lightness values.
   */
  public function build(string $hex): array;

  /**
   * Returns the canonical list of tone keys this builder produces.
   *
   * @return array<int, string>
   *   Tone keys in ascending lightness order (`T0` first, `T100` last).
   *   Useful for tests and for code that needs to enumerate tones
   *   without invoking `build()`.
   */
  public function getToneKeys(): array;

}
