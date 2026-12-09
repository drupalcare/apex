<?php

declare(strict_types=1);

namespace Drupal\apex_share\Service\Share;

/**
 * Interface for the share feature library builder service.
 *
 * Determines which CSS/JS libraries to attach based on the active
 * share button feature settings (position, shape, fill, hover, etc.).
 *
 * @package Drupal\apex_share\Service\Share
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface ShareFeatureLibraryBuilderInterface {

  /**
   * Builds the list of feature libraries to attach conditionally.
   *
   * @param string $position
   *   Position value (inline, float_left, float_right, bottom_bar).
   * @param string $shape
   *   Shape value (circle, rounded, square, pill).
   * @param string $fill
   *   Fill value (solid, outline).
   * @param bool $tooltip
   *   Whether tooltips are enabled.
   * @param bool $separator
   *   Whether separator is enabled.
   * @param bool $printOn
   *   Whether print button is enabled.
   * @param bool $qrcodeOn
   *   Whether QR code button is enabled.
   * @param string $entrance
   *   Entrance animation (none, fade, slide).
   * @param string $hover
   *   Hover effect (scale, bounce, lift, glow).
   * @param bool $scrollToggle
   *   Whether scroll toggle is enabled.
   * @param string $style
   *   Display style (icon_only, icon_label, label_only).
   * @param bool $moreToggle
   *   Whether the "more" toggle is active (float positions).
   *
   * @return array<int, string>
   *   Array of library IDs to attach.
   */
  public function buildFeatureLibraries(
    string $position,
    string $shape,
    string $fill,
    bool $tooltip,
    bool $separator,
    bool $printOn,
    bool $qrcodeOn,
    string $entrance,
    string $hover,
    bool $scrollToggle,
    string $style,
    bool $moreToggle,
  ): array;

}
