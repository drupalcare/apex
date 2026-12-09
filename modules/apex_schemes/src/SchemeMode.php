<?php

declare(strict_types=1);

namespace Drupal\apex_schemes;

/**
 * The page modes a color scheme can be rendered in.
 *
 * Single source of truth for the mode vocabulary; a stray copy of the list
 * would reject a new mode silently.
 *
 * A mode is a runtime choice, not a property of a scheme: the same palette
 * renders in any of the three, so YamlColorSchemeProvider writes one CSS
 * file per mode from a single template.
 *
 * What the modes produce across the 32 regions, from a five-color seed:
 * `light` 32 light; `dark` 30 dark and 2 light; `mixed` 19 light and 13 dark
 * (`nav_primary`, `nav_offcanvas`, the five `bottom_*` regions, the four
 * `footer_*` regions, `nav_footer`, `copyright`). `header` stays light in
 * `mixed`: a light reading path with a dark navigation pair and footer block.
 *
 * Registered in `docs/architecture/SOURCE-OF-TRUTH.md` and guarded by
 * `SchemeModeOwnershipTest`, which fails if the literal list reappears
 * anywhere outside this file.
 *
 * @package Drupal\apex_schemes
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
enum SchemeMode: string {

  case Light = 'light';
  case Dark = 'dark';
  case Mixed = 'mixed';

  /**
   * The engine's own default when no mode is requested.
   *
   * Scoped to the engine: the theme setting defaults to `light`
   * (ApexSchemesDefaults::MODE) while the engine defaults to `mixed`, the
   * shape most sites are. Unifying them would change behavior at one site,
   * which is why `coerce()` takes the fallback as an argument.
   */
  public const ENGINE_DEFAULT = self::Mixed;

  /**
   * Every mode as its stored string value.
   *
   * @return list<string>
   *   The mode values, in declaration order.
   */
  public static function values(): array {
    return array_map(
      static fn (self $mode): string => $mode->value,
      self::cases(),
    );
  }

  /**
   * Whether a string is a usable mode value.
   *
   * @param mixed $mode
   *   A candidate mode, from config, a form, a template or an AI response.
   *
   * @return bool
   *   TRUE when it names a mode.
   */
  public static function isValid(mixed $mode): bool {
    return is_string($mode) && self::tryFrom($mode) !== NULL;
  }

  /**
   * Coerces any input to a mode, falling back to the caller's choice.
   *
   * Untrusted input arrives from config, YAML templates, forms and AI
   * responses; callers share the list but keep their own fallback (see
   * ENGINE_DEFAULT).
   *
   * @param mixed $mode
   *   A candidate mode.
   * @param self $fallback
   *   What to return when the candidate names no mode. Pass the fallback the
   *   calling layer already used; do not assume the engine's.
   *
   * @return self
   *   The matching mode, or the supplied fallback.
   */
  public static function coerce(
    mixed $mode,
    self $fallback = self::ENGINE_DEFAULT,
  ): self {
    return self::tryNormalize($mode) ?? $fallback;
  }

  /**
   * Normalizes a candidate mode, or NULL when it names none.
   *
   * The forgiving counterpart to `isValid()`: that one is strict because a
   * stored value (config, YAML) should already be canonical; this one
   * tolerates casing and whitespace for typed or generated input ("  DARK ").
   * `SchemeSeed::tryCreate()` must use one or the other consistently.
   *
   * @param mixed $mode
   *   A candidate mode.
   *
   * @return self|null
   *   The mode, or NULL.
   */
  public static function tryNormalize(mixed $mode): ?self {
    if (!is_string($mode)) {
      return NULL;
    }

    return self::tryFrom(strtolower(trim($mode)));
  }

}
