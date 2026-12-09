<?php

declare(strict_types=1);

namespace Drupal\apex_color\Service\Color;

/**
 * Writes per-region color state to theme config.
 *
 * Validates and persists color__{region}_{attribute} keys. Counterpart to
 * `RegionColorStateReaderInterface`; together they are the Live Editor's data
 * surface.
 *
 * Writes never regenerate the CSS file; the controller calls
 * `RegionColorCssServiceInterface::regenerate()` after a successful write.
 *
 * @package Drupal\apex_color\Service\Color
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface RegionColorStateWriterInterface {

  /**
   * Persists a multi-region color diff.
   *
   * For each region × attribute in the diff:
   * - Unknown region (not in RegionsProvider) → skipped silently.
   * - Unknown attribute key → skipped silently.
   * - Empty string / NULL value → config key cleared.
   * - Valid hex value → config key set.
   * - Invalid hex value → skipped silently.
   *
   * @param array<string, array<string, string>> $diff
   *   Region machine name => [attribute key => color value]. Sparse.
   * @param string $themeName
   *   The theme whose config to write to.
   *
   * @return bool
   *   TRUE if the config save succeeded, FALSE otherwise.
   */
  public function writeState(array $diff, string $themeName): bool;

  /**
   * Clears every `color__*` key in the theme's config.
   *
   * Preserves boolean toggle keys that end in `_on` (APEX naming
   * convention for feature flags), since those are not color values.
   *
   * This is the only reset: it means the site has no region colors at all,
   * so there is deliberately no per-region counterpart.
   *
   * @param string $themeName
   *   The theme whose config to wipe.
   *
   * @return bool
   *   TRUE if the config save succeeded.
   */
  public function wipeAll(string $themeName): bool;

}
