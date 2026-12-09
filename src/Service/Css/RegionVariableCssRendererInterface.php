<?php

declare(strict_types=1);

namespace Drupal\apex\Service\Css;

/**
 * Renders a per-region CSS custom-property map to CSS text.
 *
 * The single source of region-scoped variable CSS, for any sub-module that
 * emits `region_id => [field_id => value]` data as `--var-name: value;`
 * declarations on region selectors (apex_schemes, apex_color). Wraps output
 * in a cascade layer when the caller supplies one.
 *
 * @package Drupal\apex\Service\Css
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface RegionVariableCssRendererInterface {

  /**
   * Renders region variable data to a CSS string.
   *
   * Regions with identical variable sets are grouped into a single
   * selector list. Selectors follow the architecture-aware shape
   * from RegionsProvider::buildRegionSelectors(), so schemes and
   * overrides target the same DOM elements. A region whose map sets
   * `text` also gets `color: var(--r-text)` (the mapped variable), so
   * its text inherits the region's color; cascade-root companions such
   * as the skip link get the variables only.
   *
   * @param array<string, array<string, string>> $regionVars
   *   Region machine name => [color attribute key => CSS value].
   *   Sparse: omit regions or attributes that have no value.
   * @param string|null $layer
   *   Optional cascade layer name (e.g. `apex.schemes`). When
   *   provided, the output is wrapped in `@layer {name} { ... }`.
   *
   * @return string
   *   The generated CSS. Empty string when `$regionVars` is empty.
   */
  public function render(array $regionVars, ?string $layer = NULL): string;

  /**
   * A hash of what ::render() emits, for naming generated files.
   *
   * A consumer that reuses a generated file by name folds this into the
   * name, so any change to the output (this class's code, the region
   * selectors, the variable mapping) produces a new name and the old file
   * is never served again. It is measured, not declared: a probe map
   * covering every region and color attribute is rendered and hashed, so
   * nobody has to remember to bump a version.
   *
   * @return string
   *   Sixteen hex characters, the same for the whole request.
   */
  public function outputFingerprint(): string;

}
