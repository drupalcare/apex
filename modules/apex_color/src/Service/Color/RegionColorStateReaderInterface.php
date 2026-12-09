<?php

declare(strict_types=1);

namespace Drupal\apex_color\Service\Color;

/**
 * Reads the saved per-region color state from theme config.
 *
 * Supplies a fresh snapshot of the `color__{region}_{attribute}` keys stored
 * on a theme, independent of `drupalSettings`, which is baked into the page
 * and goes stale after later saves.
 *
 * @package Drupal\apex_color\Service\Color
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface RegionColorStateReaderInterface {

  /**
   * Reads the saved per-region color state for a theme.
   *
   * Every canonical region from the regions provider appears in the
   * result. Missing attributes are returned as empty strings so the
   * caller can distinguish "attribute known, value unset" from
   * "attribute unknown."
   *
   * @param string $themeName
   *   The theme machine name (e.g. `apex_theme`, `solo`).
   *
   * @return array<string, array<string, string>>
   *   Region machine name => [attribute key => color value].
   */
  public function readState(string $themeName): array;

}
