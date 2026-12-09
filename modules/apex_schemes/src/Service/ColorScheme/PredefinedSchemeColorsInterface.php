<?php

declare(strict_types=1);

namespace Drupal\apex_schemes\Service\ColorScheme;

use Drupal\apex_schemes\GroundSet;
use Drupal\apex_schemes\SchemeMode;

/**
 * The resolved colors of one predefined scheme, as its style sheet paints them.
 *
 * Separate from PredefinedSchemeCssInterface (CLAUDE.md rule 4a): that one
 * names a file, this one answers what is in it, for callers that need the
 * values server-side (contrast reporting) without parsing CSS.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface PredefinedSchemeColorsInterface {

  /**
   * The generator's resolved grid for one predefined scheme selection.
   *
   * @param string $schemeId
   *   The predefined scheme's id.
   * @param \Drupal\apex_schemes\SchemeMode $mode
   *   The page mode.
   * @param \Drupal\apex_schemes\GroundSet $groundSet
   *   The region backgrounds.
   *
   * @return array<string, array<string, string>>|null
   *   Region id => [field id => hex or 'transparent'], or NULL when the scheme
   *   is unknown or generation failed (logged).
   */
  public function colorsFor(
    string $schemeId,
    SchemeMode $mode,
    GroundSet $groundSet,
  ): ?array;

}
