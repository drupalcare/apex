<?php

declare(strict_types=1);

namespace Drupal\apex_schemes;

/**
 * How much hue the 32 region backgrounds carry.
 *
 * The second of two axes deciding a page's grounds, orthogonal to
 * SchemeMode: mode picks the band each region reads from, this picks the
 * ground set supplying the color. All combinations are valid, hence two
 * controls; one list could not express "Neutral Mixed" and would make `dark`
 * mean two things (docs/architecture/LIGHT-DARK-MIXED.md § 2).
 *
 * The sets differ deliberately:
 *
 * - `neutral` is an exact lookup of the published reference, identical on
 *   every scheme regardless of palette.
 * - `tinted` is computed from the scheme's primary hue, reproducing the
 *   reference's eight sampled hues to within one 1/255 step per channel.
 * - `saturated` is `tinted` at a higher chroma on the same ladder (C 0.030
 *   instead of C 0.008), for a frame that reads as a color rather than a
 *   chosen off-white. The value is capped by the sRGB ceiling; see
 *   GroundSetProvider::TINT_SATURATED.
 * - `random` supplies no ground set: each generation method decides (the
 *   OKLCH ramps for the engine, the model's answer for AI). Page mode still
 *   decides each region's band and every foreground still clears WCAG AA.
 *   See docs/color-scheme-system/scheme-creation-contract.html § 1-2.
 * - `gradient` is not another amount of hue: it takes the ground each region
 *   already resolved to and paints it as a two-stop fade, the second stop
 *   being the first stepped in OKLCH lightness away from the canvas. It is
 *   deliberately subtle (median 0.058 okL on a band, 0.030 on a short bar,
 *   measured across the fifty Solo schemes). It paints through the same
 *   channel as a site builder's own background (`--r-bg-<region>-image`), in
 *   the scheme's layer, so a per-region background overrides it by cascade.
 *
 * `flat` (C 0.000) is not shipped: a pure gray ground reads as unchosen. A
 * new step would be a new enum member, not a free-form chroma field.
 *
 * @package Drupal\apex_schemes
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
enum GroundSet: string {

  case Neutral = 'neutral';
  case Tinted = 'tinted';
  case Saturated = 'saturated';
  case Random = 'random';
  case Gradient = 'gradient';

  /**
   * Whether this set binds the 32 backgrounds to a published figure.
   *
   * Asked once here rather than compared against `Random` at each call site:
   * every set but `Random` is locked to the ground model.
   *
   * @return bool
   *   TRUE for the locked sets, FALSE when the backgrounds are free.
   */
  public function isBound(): bool {
    return $this !== self::Random;
  }

  /**
   * The shipping default.
   *
   * Neutral, in both bands: a ground with real hue competes with whatever
   * content sits on it, while a near-neutral one lets the content be the
   * color. See docs/architecture/LIGHT-DARK-MIXED.md § 10.
   */
  public const DEFAULT = self::Neutral;

  /**
   * Every ground set as its stored string value.
   *
   * @return list<string>
   *   The values, in declaration order.
   */
  public static function values(): array {
    return array_map(
      static fn (self $set): string => $set->value,
      self::cases(),
    );
  }

  /**
   * Coerces any input to a ground set.
   *
   * Takes the same shape as SchemeMode::coerce() so the two axes read alike
   * at every call site.
   *
   * @param mixed $value
   *   Anything: a stored string, a submitted value, an enum case, NULL.
   * @param \Drupal\apex_schemes\GroundSet $fallback
   *   What to answer when the value names no ground set.
   *
   * @return \Drupal\apex_schemes\GroundSet
   *   The matching case, or the fallback.
   */
  public static function coerce(
    mixed $value,
    self $fallback = self::DEFAULT,
  ): self {
    if ($value instanceof self) {
      return $value;
    }
    return is_string($value)
      ? (self::tryFrom($value) ?? $fallback)
      : $fallback;
  }

}
