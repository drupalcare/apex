<?php

declare(strict_types=1);

namespace Drupal\apex\Service\Color;

/**
 * The one owner of the APEX stored hex color form.
 *
 * Every APEX color field stores a leading '#' and exactly six hex digits
 * (`/^#[0-9a-fA-F]{6}$/`); this service is the single implementation of that
 * fact.
 *
 * Not `CssColorSanitizer`: that answers a broader question (is this a safe
 * CSS color?) and says yes to `rgb()`, `transparent`, 3- and 8-digit hex,
 * none of which the schema accepts.
 *
 * Not `apex_color`'s `ColorUtility`: `apex_color` depends on the parent, so
 * the parent cannot depend back; `ColorUtility` (color theory) consumes this.
 *
 * The three questions are separate methods on purpose: asking "is this a
 * stored hex?" of a gradient must answer FALSE, while extracting a hex from
 * it is a different job.
 *
 * @package Drupal\apex\Service\Color
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface HexColorInterface {

  /**
   * Whether a value is already in the APEX stored hex form.
   *
   * The anchored question: '#' plus exactly six hex digits, nothing else.
   *
   * Takes `mixed` because callers read values from config, YAML and form
   * state, so the non-string case is answered here rather than guarded by
   * each caller.
   *
   * @param mixed $value
   *   The value to test.
   *
   * @return bool
   *   TRUE when the value is a string in the stored form.
   */
  public function isStoredHex(mixed $value): bool;

  /**
   * Converts any hex form core accepts into the APEX stored form.
   *
   * Core's `Color::validateHex()` accepts four shapes (`#aabbcc`, `#abc`,
   * `abc`, `aabbcc`) but the schema stores one. Expansion is lossless;
   * shortening would not be (`#aabbcd` has no three-digit form).
   *
   * Case is preserved: `#ABC` normalizes to `#AABBCC`.
   *
   * @param string $value
   *   The raw value, which may carry surrounding whitespace.
   *
   * @return string|null
   *   The stored form, or NULL when the value is not a hex color at all;
   *   callers decide what to do (no color is substituted here).
   */
  public function normalize(string $value): ?string;

  /**
   * Pulls the first hex color out of a longer CSS value.
   *
   * A different job from ::isStoredHex(): some stored region colors are whole
   * CSS values (`linear-gradient(...)`, `rgba(...)`) and a consumer computing
   * luminance or contrast needs a single color. This is the unanchored search.
   *
   * The fallback is the caller's because the right default differs by job (a
   * form field uses a neutral swatch, a luminance calculation uses white).
   *
   * @param string $value
   *   The CSS value to search.
   * @param string $fallback
   *   The color to return when the value contains no hex color at all.
   *
   * @return string
   *   The value itself when it is already a stored hex, otherwise the first
   *   embedded hex color, otherwise the caller's fallback.
   */
  public function extractFirstHex(string $value, string $fallback): string;

}
