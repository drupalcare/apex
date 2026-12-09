<?php

declare(strict_types=1);

namespace Drupal\apex_schemes\Service\SchemeEngine;

use Drupal\apex_schemes\GroundSet;

/**
 * Paints each region's own ground as a fade, for `GroundSet::Gradient`.
 *
 * The companion to {@see GroundSetProviderInterface}: that service answers
 * what color a region's ground is, this one how that color is painted.
 *
 * @package Drupal\apex_schemes\Service\SchemeEngine
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface SchemeGradientCssServiceInterface {

  /**
   * Renders the gradient block for a resolved scheme.
   *
   * @param array<string, array<string, string>> $scheme
   *   The resolved scheme: region id => field id => value. Only each
   *   region's `background` is read; the other fourteen fields are the
   *   variable renderer's business.
   * @param \Drupal\apex_schemes\GroundSet $groundSet
   *   The ground set being generated under. Anything but
   *   `GroundSet::Gradient` returns an empty string.
   *
   * @return string
   *   CSS to append to the scheme's style sheet: per region, the
   *   `--r-bg-<region>-image` variable, the `background-image` applying it,
   *   and the Duo inner clear. Empty when nothing is to be painted.
   */
  public function render(array $scheme, GroundSet $groundSet): string;

  /**
   * Whether a region with this role will be painted as a fade.
   *
   * Gives the fact one owner: which roles fade is decided by this service's
   * `ROLE_TREATMENTS` / `FLAT_ROLES`. `SchemeColorGenerator` passes
   * `deriveFields()` a single stop, so `menuGround()`'s stop-count test
   * cannot see a gradient; without this, a faded region's menu would paint a
   * flat chip over the fade.
   *
   * @param string|null $role
   *   The region's role from `apex.regions.yml`, or NULL when it has none.
   * @param \Drupal\apex_schemes\GroundSet $groundSet
   *   The ground set being generated under. Only `GroundSet::Gradient`
   *   paints fades, so every other set returns FALSE.
   *
   * @return bool
   *   TRUE when this role's region is painted as a fade under this ground
   *   set, so a menu sitting on it must paint nothing rather than a color.
   */
  public function fadesRole(?string $role, GroundSet $groundSet): bool;

}
