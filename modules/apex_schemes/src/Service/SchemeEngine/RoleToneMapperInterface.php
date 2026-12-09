<?php

declare(strict_types=1);

namespace Drupal\apex_schemes\Service\SchemeEngine;

/**
 * Maps a v3 scheme's 5 tonal ramps to per-region color field values.
 *
 * `OklchTonalRampBuilder` expands each of a template's 5 hex values into a
 * lightness ramp; this service walks the YAML role/tone rules in
 * `data/role_tone_mappings.yml` to produce the 15-field-per-region map.
 *
 * @package Drupal\apex_schemes\Service\SchemeEngine
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface RoleToneMapperInterface {

  /**
   * Maps the 5 tonal ramps to the 15 APEX color fields for a region.
   *
   * Resolution order (later rows override earlier ones):
   *
   *   1. `{areaTone}.default` — baseline field map for every region.
   *   2. `{areaTone}.{role}` — role-level override for regions sharing
   *      a behavioral role (e.g. navigation_bar overrides menu fields).
   *   3. `{areaTone}.region_overrides.{regionId}` — per-region
   *      overrides, only applied when $regionId is supplied. This is
   *      where the "every region distinct" rule is satisfied by
   *      construction — every shell and slot gets an explicit
   *      `(palette, tone)` background.
   *
   * @param string $role
   *   Region role (e.g. branding, reading_area, navigation_bar).
   * @param string $areaTone
   *   Either 'light' or 'dark' (page area treatment).
   * @param array<string, mixed> $palettes
   *   Five tonal ramps, keyed by palette name. Each ramp is an array
   *   mapping tone keys (T0..T100) to hex strings, as produced by
   *   `OklchTonalRampBuilder::build()`. Required keys: `primary`,
   *   `secondary`, `accent`, `ink_light`, `ink_dark`.
   * @param string|null $regionId
   *   Optional region machine name. When provided, the mapper applies
   *   any `region_overrides.{regionId}` block from the YAML on top of
   *   the role-level resolution. Omit to get the pure role mapping
   *   (kept for backward-compat with direct mapToFields() callers).
   *
   * @return array<string, string>
   *   Field ID => hex color or the literal string 'transparent'.
   */
  public function mapToFields(
    string $role,
    string $areaTone,
    array $palettes,
    ?string $regionId = NULL,
  ): array;

}
