<?php

declare(strict_types=1);

namespace Drupal\apex_layout_builder;

use Drupal\apex\Service\Breakpoint\SiteBreakpointServiceInterface;

/**
 * The one owner of apex_layout_builder's default and boundary values.
 *
 * Every layer derives from here: the schema `Range` on the per-section
 * `collapse_breakpoint` and on the theme-level
 * `layout_builder__{2,3,4}col_collapse_breakpoint` keys, the per-section form
 * `#min`/`#max`, and the render clamp. Without a schema `Range`, nothing
 * rejects an out-of-domain value where it enters config.
 * `ApexLayoutBuilderDefaultsTest` fails if the schema and these constants
 * drift apart.
 *
 * @see \Drupal\apex_layout_builder\Plugin\Layout\ApexLayoutBase
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ApexLayoutBuilderDefaults {

  /**
   * Default collapse breakpoint (px).
   *
   * 992 is the tablet-landscape boundary the rest of the suite collapses at,
   * so a Layout Builder section stacks in step with the page around it.
   */
  public const COLLAPSE_BREAKPOINT = 992;

  /**
   * Smallest breakpoint a section may collapse at (px).
   *
   * Below 320 there is no viewport left to collapse for - 320 is the narrowest
   * device width still in real use.
   */
  public const BREAKPOINT_MIN = SiteBreakpointServiceInterface::MIN_BREAKPOINT;

  /**
   * Largest breakpoint a section may collapse at (px).
   *
   * Above 1400 a "collapsed" layout would be the desktop presentation, which
   * is the opposite of what the setting means.
   */
  public const BREAKPOINT_MAX = SiteBreakpointServiceInterface::MAX_BREAKPOINT;

  /**
   * Largest padding or gap a section may declare (px).
   */
  public const SPACING_MAX = 200;

  /**
   * The theme-settings keys that carry a per-column-count breakpoint.
   *
   * Keyed by column count, because the plugin derives the key name from the
   * layout's own column count at runtime.
   *
   * @return array<int, string>
   *   Column count => theme settings key.
   */
  public static function breakpointKeys(): array {
    return [
      2 => 'layout_builder__2col_collapse_breakpoint',
      3 => 'layout_builder__3col_collapse_breakpoint',
      4 => 'layout_builder__4col_collapse_breakpoint',
    ];
  }

}
