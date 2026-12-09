<?php

declare(strict_types=1);

namespace Drupal\apex_schemes\Service\SchemeEngine;

/**
 * Interface for validating a resolved scheme against the style rules.
 *
 * The rules are not listed here; their single source is
 * `modules/apex/modules/apex_schemes/data/style_rules.yml`. Change a rule
 * only there.
 *
 * Mono vs Duo is a theme-wide toggle (`style__duo_mode` + the
 * `.apex-page--duo` modifier in `apex-variables-regions.css`), so the
 * validator only looks at the single `background` field per region.
 *
 * Implementations return non-fatal warnings: the generator continues, and
 * the warnings surface in logs and the admin UI.
 *
 * @package Drupal\apex_schemes\Service\SchemeEngine
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface SchemeStyleRulesValidatorInterface {

  /**
   * Validates a resolved scheme against the style rules.
   *
   * @param array<array-key, array<string, string>> $scheme
   *   The resolved scheme: region_id => [field_id => hex_value].
   *
   * @return array<int, string>
   *   Warning messages, one per rule violation. Empty when the scheme
   *   passes all rules.
   */
  public function validate(array $scheme): array;

}
