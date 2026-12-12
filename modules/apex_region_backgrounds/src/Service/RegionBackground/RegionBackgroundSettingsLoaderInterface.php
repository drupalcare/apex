<?php

declare(strict_types=1);

namespace Drupal\apex_region_backgrounds\Service\RegionBackground;

/**
 * Loads per-region background settings from theme config.
 *
 * The settings live as flat keys on the active theme's config
 * object (e.g. `apex_theme.settings`) under the
 * `region_backgrounds__{region}__*` namespace. This loader reads those keys for
 * one region at a time and returns a structured {@see RegionBackgroundSettings}
 * value object with sensible defaults for missing keys.
 *
 * @package Drupal\apex_region_backgrounds\Service
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface RegionBackgroundSettingsLoaderInterface {

  /**
   * Returns the list of supported region IDs.
   *
   * Only regions that have a `shell_outer` layer (wrappers,
   * standalones, and `apex_page`) appear in this list. Slot regions
   * are excluded because they never render a shell_outer. The list
   * is hardcoded to match the accordions built by
   * `RegionFormStructureBuilder` in apex_theme_settings.
   *
   * @return array<int, string>
   *   The region machine names, in a stable order.
   */
  public function supportedRegionIds(): array;

  /**
   * Loads a region's background settings.
   *
   * @param string $regionId
   *   The region machine name (must appear in
   *   {@see self::supportedRegionIds()}).
   * @param string $themeName
   *   The theme whose settings should be read.
   *
   * @return \Drupal\apex_region_backgrounds\Service\RegionBackground\RegionBackgroundSettings
   *   The loaded value object with defaults for unset keys.
   */
  public function load(
    string $regionId,
    string $themeName,
  ): RegionBackgroundSettings;

  /**
   * Loads settings for every supported region at once.
   *
   * Convenient for the CSS generator, which iterates the full set
   * to produce one CSS file.
   *
   * @param string $themeName
   *   The theme whose settings should be read.
   *
   * @return array<string, \Drupal\apex_region_backgrounds\Service\RegionBackground\RegionBackgroundSettings>
   *   Region id keyed map of settings.
   */
  public function loadAll(string $themeName): array;

}
