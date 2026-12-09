<?php

declare(strict_types=1);

namespace Drupal\apex\Service\Security;

/**
 * Sanitizes numeric CSS values (lengths, numbers, times) from config.
 *
 * APEX modules assemble dynamic CSS from stored settings. Config can be
 * imported or hand-edited outside the settings form, bypassing both form and
 * schema validation, so any value that reaches a `<style>` block or inline
 * custom property is untrusted. This service is the shared guard that
 * allowlists units and clamps numeric ranges before emission, alongside
 * the color sanitizer (colors) and CssClassValidator (class names).
 *
 * The grammar is strict: a value must be a number optionally followed by an
 * allowed unit and nothing else, so injection payloads (`;`, `{}`, `url(...)`,
 * `expression(...)`) never match and fall back to a known-safe value.
 *
 * @package Drupal\apex\Service\Security
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface CssDimensionSanitizerInterface {

  /**
   * Absolute length unit (pixels only).
   *
   * @var list<string>
   */
  public const UNITS_PX = ['px'];

  /**
   * Length units commonly accepted for dimensions.
   *
   * @var list<string>
   */
  public const UNITS_LENGTH = ['px', 'rem', 'em', '%', 'vw', 'vh', 'ch'];

  /**
   * Sanitizes a CSS length value carrying an explicit unit.
   *
   * Parses "<number><unit>" (e.g. "1400px", "1.5rem"), rejects any unit not
   * in $allowedUnits, clamps the number to [$min, $max], and re-emits the
   * value in canonical form. A bare number (no unit), unparseable input, or a
   * disallowed unit returns $fallback unchanged.
   *
   * @param mixed $value
   *   The raw stored value (string, int, float, or NULL).
   * @param list<string> $allowedUnits
   *   Units permitted for this value, lower-case (e.g. ['px', 'rem']).
   * @param float $min
   *   Minimum numeric value, inclusive.
   * @param float $max
   *   Maximum numeric value, inclusive.
   * @param string $fallback
   *   A known-safe CSS length returned when $value is invalid.
   *
   * @return string
   *   A canonical "<number><unit>" length, or $fallback.
   */
  public function sanitizeLength(
    mixed $value,
    array $allowedUnits,
    float $min,
    float $max,
    string $fallback,
  ): string;

  /**
   * Clamps a unitless numeric value.
   *
   * For values that carry no unit: opacity, line-height, z-index, or a raw
   * pixel count the caller will format itself. Non-numeric input returns
   * $fallback.
   *
   * @param mixed $value
   *   The raw stored value.
   * @param float $min
   *   Minimum value, inclusive.
   * @param float $max
   *   Maximum value, inclusive.
   * @param float $fallback
   *   Value returned when $value is not numeric.
   *
   * @return float
   *   The clamped numeric value, or $fallback.
   */
  public function sanitizeNumber(
    mixed $value,
    float $min,
    float $max,
    float $fallback,
  ): float;

  /**
   * Sanitizes a CSS time value, normalizing to milliseconds.
   *
   * Parses "<number>", "<number>ms", or "<number>s", converts seconds to
   * milliseconds, clamps to [$minMs, $maxMs], and returns "<n>ms".
   * Unparseable input returns $fallback.
   *
   * @param mixed $value
   *   The raw stored value.
   * @param float $minMs
   *   Minimum duration in milliseconds, inclusive.
   * @param float $maxMs
   *   Maximum duration in milliseconds, inclusive.
   * @param string $fallback
   *   A known-safe CSS time returned when $value is invalid.
   *
   * @return string
   *   A canonical "<n>ms" duration, or $fallback.
   */
  public function sanitizeTime(
    mixed $value,
    float $minMs,
    float $maxMs,
    string $fallback,
  ): string;

}
