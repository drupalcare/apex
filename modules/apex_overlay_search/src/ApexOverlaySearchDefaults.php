<?php

declare(strict_types=1);

namespace Drupal\apex_overlay_search;

use Drupal\apex\Service\Form\Dimension\DimensionFieldRange;

/**
 * Single source of truth for apex_overlay_search setting defaults and bounds.
 *
 * The config schema, the theme-settings form and the drupalSettings fallbacks
 * all read these constants. js/overlay-search.js carries no copy:
 * ApexOverlaySearchHooks::getOverlaySearchSettings() always sends every key
 * (see Drupal.behaviors.apexOverlaySearch.loadSettings()).
 *
 * The px bounds of the three dimension settings live here too, so the admin
 * field and the render-path clamp agree.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ApexOverlaySearchDefaults {

  /**
   * Whether the built-in search trigger button is shown.
   */
  public const USE_DEFAULT_TRIGGER = TRUE;

  /**
   * Comma-separated custom trigger selectors.
   */
  public const CUSTOM_TRIGGERS = '';

  /**
   * Custom trigger SVG markup (empty uses the built-in icon).
   */
  public const TRIGGER_SVG = '';

  /**
   * Slide animation duration in milliseconds.
   */
  public const ANIMATION_DURATION = 300;

  /**
   * Whether the Escape key closes the overlay.
   */
  public const CLOSE_ON_ESCAPE = TRUE;

  /**
   * Whether an outside click closes the overlay.
   */
  public const CLOSE_ON_OUTSIDE_CLICK = TRUE;

  /**
   * Whether keyboard focus is trapped inside the overlay.
   */
  public const FOCUS_TRAP = TRUE;

  /**
   * Whether open/close state is announced to screen readers.
   */
  public const ANNOUNCE_TO_SCREEN_READERS = TRUE;

  /**
   * Whether focus returns to the trigger on close.
   */
  public const RETURN_FOCUS_ON_CLOSE = TRUE;

  /**
   * Whether the search input auto-focuses on open.
   */
  public const AUTO_FOCUS_INPUT = TRUE;

  /**
   * Panel maximum width value.
   */
  public const CONTENT_MAX_WIDTH_VALUE = 1100.0;

  /**
   * Panel maximum width unit.
   */
  public const CONTENT_MAX_WIDTH_UNIT = 'px';

  /**
   * Overlay maximum height value.
   */
  public const CONTENT_MAX_HEIGHT_VALUE = 500.0;

  /**
   * Overlay maximum height unit.
   */
  public const CONTENT_MAX_HEIGHT_UNIT = 'px';

  /**
   * Panel top spacing value.
   */
  public const CONTENT_MARGIN_TOP_VALUE = 74.0;

  /**
   * Panel top spacing unit.
   */
  public const CONTENT_MARGIN_TOP_UNIT = 'px';

  /**
   * Overlay z-index.
   */
  public const Z_INDEX = 5000;

  /**
   * Background opacity percentage (0-100).
   */
  public const BACKGROUND_OPACITY = 100;

  /**
   * Px bounds per dimension-field category — this module owns these numbers.
   *
   * Not shared: the panel runs to 500px of top spacing (apex_width stops at
   * 200px) and the 74px floor is the header height to clear. The rem pair is
   * derived (DimensionFieldRange::fromPx) so unit flips round-trip.
   *
   * @var array<string, array{min: int, max: int}>
   */
  public const PX_RANGES = [
    // Panel max-width and overlay max-height.
    'dimension' => ['min' => 100, 'max' => 2000],
    // Panel top spacing, floored so it clears the header.
    'spacing_top' => ['min' => 74, 'max' => 500],
  ];

  /**
   * Maps each dimension setting base name to its bounds category.
   *
   * @var array<string, string>
   */
  public const FIELD_CATEGORIES = [
    'overlay_search__content_max_width' => 'dimension',
    'overlay_search__content_margin_top' => 'spacing_top',
    'overlay_search__content_max_height' => 'dimension',
  ];

  /**
   * Which settings each toggle gates, and the default each returns to.
   *
   * `#states` is client-side only: the gated inputs still POST, so switching
   * a toggle off would leave their values stored and bring them back on
   * re-check. The map lives here because defaults have one owner.
   *
   * @return array<string, array<string, scalar>>
   *   Toggle key => [gated setting key => the default to restore].
   */
  public static function gatedSettings(): array {
    return [
      'overlay_search__use_default_trigger' => [
        'overlay_search__trigger_svg' => self::TRIGGER_SVG,
      ],
    ];
  }

  /**
   * Builds the per-unit range for a dimension setting.
   *
   * The settings form and the render-path clamp both use this range.
   *
   * @param string $name
   *   The dimension setting base name (without the _value / _unit suffix).
   *
   * @return \Drupal\apex\Service\Form\Dimension\DimensionFieldRange
   *   The px bounds plus the rem bounds and step derived from them.
   */
  public static function dimensionRange(string $name): DimensionFieldRange {
    $category = self::FIELD_CATEGORIES[$name] ?? 'dimension';
    $bounds = self::PX_RANGES[$category];

    return DimensionFieldRange::fromPx($bounds['min'], $bounds['max']);
  }

}
