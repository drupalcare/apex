<?php

declare(strict_types=1);

namespace Drupal\apex_schemes\Service\ColorScheme;

use Drupal\apex_schemes\GroundSet;
use Drupal\apex_schemes\SchemeMode;

/**
 * Names, and generates when missing, one predefined scheme style sheet.
 *
 * A predefined scheme is five colors rendered per page mode and ground set;
 * each combination is its own file. One question, so one method
 * (CLAUDE.md rule 4a): the library builder asks for the combinations in use.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface PredefinedSchemeCssInterface {

  /**
   * The stream URI of one predefined scheme's style sheet, generated if needed.
   *
   * @param string $schemeId
   *   The predefined scheme's id.
   * @param \Drupal\apex_schemes\SchemeMode $mode
   *   The page mode.
   * @param \Drupal\apex_schemes\GroundSet $groundSet
   *   The region backgrounds.
   * @param bool $regenerate
   *   Rewrite the file even when it exists. The name carries a fingerprint
   *   of the template and engine data, so only an engine code change needs
   *   this (`drush apex:schemes:regenerate`, a cache rebuild).
   *
   * @return string|null
   *   A `public://` URI, or NULL when the scheme is unknown or generation
   *   failed (already logged).
   */
  public function uriFor(
    string $schemeId,
    SchemeMode $mode,
    GroundSet $groundSet,
    bool $regenerate = FALSE,
  ): ?string;

}
