<?php

declare(strict_types=1);

namespace Drupal\apex_schemes\Service\SchemeEngine;

/**
 * Expands one hex color into a 22-step OKLCH lightness ramp.
 *
 * The ramp preserves the input's OKLCH hue and chroma; only lightness
 * varies. T0 is pure black and T100 pure white.
 *
 * The fine light tones (T91-T98) sit between T90 and T99 so the role mapper
 * can place 4 sibling slots inside a ~6% lightness band in light mode (the
 * sibling-slot family rule in
 * `docs/architecture/scheme-generation-engine.md`).
 *
 * @package Drupal\apex_schemes\Service\SchemeEngine
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class OklchTonalRampBuilder implements OklchTonalRampBuilderInterface {

  /**
   * OKLCH lightness per tone key (0..1).
   *
   * Ordered black to white. The dark range (T0..T40) has wider gaps because
   * dark backgrounds need larger deltas to read as distinct; the light range
   * has fine sub-steps (T91..T98).
   *
   * @var array<string, float>
   */
  private const TONE_LIGHTNESS = [
    'T0'   => 0.00,
    'T5'   => 0.08,
    'T10'  => 0.15,
    'T15'  => 0.20,
    'T20'  => 0.25,
    'T25'  => 0.30,
    'T30'  => 0.35,
    'T35'  => 0.40,
    'T40'  => 0.45,
    'T50'  => 0.55,
    'T60'  => 0.65,
    'T70'  => 0.72,
    'T80'  => 0.80,
    'T90'  => 0.88,
    'T91'  => 0.895,
    'T92'  => 0.91,
    'T93'  => 0.92,
    'T94'  => 0.93,
    'T95'  => 0.94,
    'T96'  => 0.95,
    'T97'  => 0.96,
    'T98'  => 0.97,
    'T99'  => 0.98,
    'T100' => 1.00,
  ];

  /**
   * Constructs an OklchTonalRampBuilder.
   *
   * @param \Drupal\apex_schemes\Service\SchemeEngine\OklchConverterInterface $converter
   *   The OKLCH converter used to compute lightness adjustments.
   *   `OklchConverter::adjustLightness()` already does exactly what
   *   we need for each tone step — preserve hue and chroma, override
   *   lightness — so the builder is a thin loop over the tone table.
   */
  public function __construct(
    private readonly OklchConverterInterface $converter,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function build(string $hex): array {
    $ramp = [];
    foreach (self::TONE_LIGHTNESS as $key => $lightness) {
      // Recursive domain guard: the config object cannot prove its key
      // types, so the declared shape is a promise, not a fact.
      // @phpstan-ignore function.alreadyNarrowedType
      if (!is_string($key)) {
        continue;
      }
      $ramp[$key] = $this->toneToHex($hex, $key, $lightness);
    }
    return $ramp;
  }

  /**
   * {@inheritdoc}
   */
  public function getToneKeys(): array {
    return array_keys(self::TONE_LIGHTNESS);
  }

  /**
   * Resolves one tone step to a hex value.
   *
   * @param string $hex
   *   The source hex (provides the hue and chroma).
   * @param string $key
   *   The tone key (only used for the T0/T100 short-circuits).
   * @param float $lightness
   *   The target OKLCH lightness in the 0..1 range.
   *
   * @return string
   *   The resolved 6-digit lowercase hex.
   */
  private function toneToHex(
    string $hex,
    string $key,
    float $lightness,
  ): string {
    if ($key === 'T0') {
      return '#000000';
    }
    if ($key === 'T100') {
      return '#ffffff';
    }
    return $this->converter->adjustLightness($hex, $lightness);
  }

}
