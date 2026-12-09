<?php

declare(strict_types=1);

namespace Drupal\apex_schemes\Service\SchemeEngine;

use Drupal\apex_schemes\GroundSet;

/**
 * The one source of the 32 region grounds and their borders.
 *
 * Every scheme-creation path (engine form, color harmony, AI) renders through
 * this: a second implementation of the ground rules is what
 * docs/architecture/LIGHT-DARK-MIXED.md § 7 forbids.
 *
 * @package Drupal\apex_schemes\Service\SchemeEngine
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface GroundSetProviderInterface {

  /**
   * Resolves one ground set for one mode.
   *
   * @param \Drupal\apex_schemes\GroundSet $set
   *   Neutral (served from the published reference), tinted (computed from
   *   the scheme's own primary hue), or random (no surfaces at all — the
   *   caller keeps the grounds it derived itself).
   * @param string $mode
   *   A page mode: light, dark or mixed. Anything else coerces.
   * @param string $primaryHex
   *   The scheme's `primary` seed. Supplies the hue for the tinted set and
   *   is ignored by the neutral one, which is palette-independent by design.
   *
   * @return \Drupal\apex_schemes\Service\SchemeEngine\GroundSurfaces
   *   The 32 backgrounds and their 32 borders. Empty for `random`, which is
   *   an answer rather than a failure, and empty when the reference cannot
   *   be read or the hex is unusable, which are failures.
   */
  public function groundsFor(
    GroundSet $set,
    string $mode,
    string $primaryHex,
  ): GroundSurfaces;

}
