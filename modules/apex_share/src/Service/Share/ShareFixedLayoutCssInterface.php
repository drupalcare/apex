<?php

declare(strict_types=1);

namespace Drupal\apex_share\Service\Share;

/**
 * Builds the CSS a fixed-position share bar needs from the page around it.
 *
 * @package Drupal\apex_share\Service\Share
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface ShareFixedLayoutCssInterface {

  /**
   * Builds the page-level CSS for one rendered bar at a given position.
   *
   * @param string $themeName
   *   The active theme machine name — the settings are read for it.
   * @param string $position
   *   The position the bar actually renders at, which may differ from the
   *   stored setting (teasers are forced inline).
   * @param bool $scrollToggle
   *   Whether the bar hides itself on scroll; such a bar gets no page margin.
   *
   * @return string
   *   The CSS, or an empty string when this position needs none.
   */
  public function buildCss(
    string $themeName,
    string $position,
    bool $scrollToggle,
  ): string;

}
