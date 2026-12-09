<?php

declare(strict_types=1);

namespace Drupal\apex_region_backgrounds\Service\RegionBackground;

/**
 * Resolves a file URI to responsive image-style URLs.
 *
 * The four URLs come from the image styles shipped by this module:
 * `apex_region_bg_mobile` (768w), `apex_region_bg_tablet` (1200w),
 * `apex_region_bg_desktop` (1920w), `apex_region_bg_hd` (2880w).
 *
 * @package Drupal\apex_region_backgrounds\Service
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface ImageStyleUrlResolverInterface {

  /**
   * Resolves a file URI to four responsive image-style URLs.
   *
   * @param string $fileUri
   *   A stream-wrapper URI, e.g.
   *   `public://apex-region-backgrounds/header/bg.jpg`.
   *
   * @return array{mobile: string, tablet: string, desktop: string, hd: string}|null
   *   The responsive URL set, or NULL when any image style is missing.
   */
  public function resolve(string $fileUri): ?array;

}
