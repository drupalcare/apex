<?php

declare(strict_types=1);

namespace Drupal\apex_schemes\Service\SchemeEngine;

use Drupal\apex_schemes\GroundSet;

/**
 * Interface for generating a resolved color scheme from a v3 template.
 *
 * The generator expands a template's 5 hex values into OKLCH ramps and
 * produces 32 region backgrounds for the requested mode. The mode is a
 * runtime parameter: `YamlColorSchemeProvider` calls `generate()` once per
 * mode to write 3 CSS files per scheme.
 *
 * @package Drupal\apex_schemes\Service\SchemeEngine
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface SchemeColorGeneratorInterface {

  /**
   * Generates a resolved color scheme for one mode.
   *
   * @param array<string, mixed> $template
   *   The decoded YAML template data. Must be v3 shape: an `id`,
   *   `name`, `category`, `description`, and a `palette` block with
   *   exactly the 5 keys `primary`, `secondary`, `accent`,
   *   `ink_light`, `ink_dark`.
   * @param string $mode
   *   Page mode: `light`, `dark`, or `mixed`. Determines per-`ui_group`
   *   area tones inside the engine. Defaults to `mixed`, which is
   *   a light header and reading path with `nav_primary`, the bottom
   *   bands and the footer dark — NOT a dark header; see SchemeMode.
   * @param \Drupal\apex_schemes\GroundSet $groundSet
   *   Which ground set supplies the 32 backgrounds and their borders.
   *   Orthogonal to $mode: this picks the SET, $mode picks which band each
   *   region reads from, and all nine combinations are valid. The palette
   *   still drives every foreground in all of them.
   *
   *   Not nullable, and that is the contract rather than a tightening: a
   *   template used to be able to answer this itself, which made a shipped
   *   scheme a different kind of thing from a hand-typed one. It is not —
   *   the only difference between the two is who supplies the five colors.
   *
   * @return \Drupal\apex_schemes\Service\SchemeEngine\SchemeGenerationResult
   *   The generation result containing the resolved scheme
   *   (32 regions × 15 fields), template metadata, WCAG correction
   *   warnings, and style-rule constraint warnings.
   */
  public function generate(
    array $template,
    string $mode = 'mixed',
    GroundSet $groundSet = GroundSet::DEFAULT,
  ): SchemeGenerationResult;

  /**
   * The WCAG text-on-ground pairs every generated scheme is corrected to.
   *
   * Field ids within one region: `text` is the foreground field, `ground`
   * the background field it sits on. Callers that print or check contrast
   * read this list instead of keeping their own copy.
   *
   * @return list<array{text: string, ground: string, min_ratio: float}>
   *   The pairs, in validation order.
   */
  public function contrastPairs(): array;

}
