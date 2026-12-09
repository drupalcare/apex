<?php

declare(strict_types=1);

namespace Drupal\apex_schemes;

/**
 * The five color roles every scheme is built from.
 *
 * A scheme is always seeded by exactly these five colors plus a
 * {@see SchemeMode}, however they were arrived at (typed, derived by color
 * harmony, or proposed by an AI). The engine expands them into 22-step OKLCH
 * ramps and resolves every region from there, so the count is an invariant
 * the whole pipeline assumes, which is why this is an enum and not a loose
 * array.
 *
 * The inks are named for the band they serve: a light-band region takes body
 * text from `ink_dark`, a dark-band region from `ink_light`. `ink_light`
 * makes nothing lighter; it is the ink for dark grounds.
 *
 * Registered in `docs/architecture/SOURCE-OF-TRUTH.md`; guarded by
 * `PaletteRoleOwnershipTest`.
 *
 * @package Drupal\apex_schemes
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
enum PaletteRole: string {

  case Primary = 'primary';
  case Secondary = 'secondary';
  case Accent = 'accent';
  case InkLight = 'ink_light';
  case InkDark = 'ink_dark';

  /**
   * How many colors seed a scheme.
   *
   * Named so tests can assert it and prose (the AI prompt's "5-color
   * palette") can cite it.
   */
  public const COUNT = 5;

  /**
   * The neutral last-resort palette.
   *
   * Used when a scheme stores no usable color at all. Deliberately gray, so
   * a broken scheme does not look intentional. Not the vivid starter palette
   * of the create form.
   *
   * @var array<string, string>
   */
  public const NEUTRAL_FALLBACK = [
    'primary' => '#646464',
    'secondary' => '#8d8d8d',
    'accent' => '#a0a0a0',
    'ink_light' => '#fcfcfc',
    'ink_dark' => '#202020',
  ];

  /**
   * Every role key, in canonical order.
   *
   * Order is meaningful: the create form and palette rendering use it.
   *
   * @return list<string>
   *   The five role keys.
   */
  public static function keys(): array {
    return array_map(
      static fn (self $role): string => $role->value,
      self::cases(),
    );
  }

  /**
   * The roles that carry a meaningful hue.
   *
   * The inks are excluded because this subset answers "how colorful is this
   * scheme?", and an ink carrying a trace of the brand is not a brand color.
   * Hue-spread and mono-vs-multi classification want these three.
   *
   * @return list<string>
   *   The chromatic role keys, in canonical order.
   */
  public static function chromaticKeys(): array {
    return array_map(
      static fn (self $role): string => $role->value,
      [self::Primary, self::Secondary, self::Accent],
    );
  }

  /**
   * Whether an array carries exactly the five roles.
   *
   * A sixth key is as wrong as a missing one: the engine would silently
   * ignore the extra.
   *
   * @param mixed $palette
   *   A candidate palette.
   *
   * @return bool
   *   TRUE when the keys are exactly the five roles.
   */
  public static function isCompletePalette(mixed $palette): bool {
    if (!is_array($palette)) {
      return FALSE;
    }

    $keys = array_keys($palette);
    sort($keys);
    $expected = self::keys();
    sort($expected);

    return $keys === $expected;
  }

}
