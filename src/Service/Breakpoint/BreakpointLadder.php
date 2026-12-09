<?php

declare(strict_types=1);

namespace Drupal\apex\Service\Breakpoint;

/**
 * The canonical fixed five-step breakpoint ladder.
 *
 * APEX has two breakpoint systems that are not interchangeable:
 *
 * - System A, the site builder's collapse breakpoint: one number per region,
 *   anywhere in 320-1400. Owned by
 *   {@see \Drupal\apex\Service\Breakpoint\SiteBreakpointServiceInterface},
 *   read from `layout__{region}_collapse_breakpoint`.
 * - System B, this one: a fixed ladder of sample widths, not configurable.
 *
 * A type scale is a ramp that interpolates a ratio across several widths; a
 * collapse breakpoint is a single point. Feeding System A into the heading
 * scale would collapse a five-step ramp to one step.
 *
 * It lives in the parent because both `FluidScaleCalculator` (parent) and
 * `apex_typography` (sub-module) need it and the parent cannot depend on a
 * sub-module. The one copy that cannot be deleted is the `Choice` list in
 * `apex_menu.schema.yml` (YAML cannot read a PHP constant); it is pinned by
 * `BreakpointLadderDriftTest`.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class BreakpointLadder {

  /**
   * The ladder, in pixels: the canonical declaration.
   *
   * @var list<int>
   */
  public const PX = [576, 768, 992, 1200, 1400];

  /**
   * The ladder as config values.
   *
   * Not interchangeable with ::PX: config stores these as strings, and
   * `MenuTypeManager::normalizeBreakpoint()` compares with
   * `in_array(..., strict: TRUE)`, so ints would silently fall back to the
   * default. Use ::PX for arithmetic and media queries, ::configKeys() for
   * stored configuration or form option keys.
   *
   * @return list<string>
   *   The same five widths, spelled as config values.
   */
  public static function configKeys(): array {
    return array_map(static fn (int $px): string => (string) $px, self::PX);
  }

}
