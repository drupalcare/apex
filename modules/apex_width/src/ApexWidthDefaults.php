<?php

declare(strict_types=1);

namespace Drupal\apex_width;

use Drupal\apex\Service\Form\Dimension\DimensionFieldRange;
use Drupal\apex\Service\Width\ResolvedWidth;

/**
 * Canonical default values for apex_width theme settings.
 *
 * Single source of truth for every width/spacing setting default. The config
 * schema `default_value`, the theme-settings form `#default_value` fallbacks,
 * the page-attachments CSS fallbacks, and the WidthCalculator service
 * fallbacks all resolve to the constants declared here. A drift unit test
 * asserts the schema stays in sync with these constants.
 *
 * The global site width is the one exception, and only in direction: it is
 * *derived* from the parent's ResolvedWidth, which owns the resolved site
 * width for the whole system. Everything below it still derives from here.
 *
 * @package Drupal\apex_width
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ApexWidthDefaults {

  /**
   * Global site width value.
   *
   * Derived from the parent, which owns the fallback a site sees when
   * apex_width is uninstalled.
   */
  public const GLOBAL_VALUE = ResolvedWidth::DEFAULT_VALUE;

  /**
   * Global site width unit.
   */
  public const GLOBAL_UNIT = ResolvedWidth::DEFAULT_UNIT;

  /**
   * Region padding block (vertical) value.
   */
  public const REGION_PADDING_BLOCK_VALUE = 24.0;

  /**
   * Region padding inline (horizontal) value.
   */
  public const REGION_PADDING_INLINE_VALUE = 16.0;

  /**
   * Container gap value.
   */
  public const CONTAINER_GAP_VALUE = 24.0;

  /**
   * Default unit for spacing (padding and gap) settings.
   */
  public const SPACING_UNIT = 'px';

  /**
   * Px bounds per dimension-field category — this module owns these numbers.
   *
   * The form renders against them, validateDimensionValue() rejects a submit
   * outside them, and ApexWidthHooks clamps stored values against them. The
   * config schema is pinned to the px pair by SchemaDefaultsDriftTest, since
   * imported config never passes through the form.
   *
   * Only the px pair is declared; the rem pair and step derive from it (see
   * DimensionFieldRange::fromPx) so a unit flip round-trips losslessly.
   *
   * The minimum is 0 everywhere, but 0 means: global width "no max-width",
   * per-type width "inherit global", per-node width "no override" (the row is
   * deleted), spacing "none". The three width categories are declared
   * separately because they are independent limits that merely coincide.
   *
   * The width categories are deliberately unbounded above (max NULL): the old
   * ceilings were select-list leftovers, and safety comes from the minimum
   * and the px/rem allowlist. Spacing keeps its 200px layout limit.
   *
   * @var array<string, array{min: int, max: int|null}>
   */
  public const PX_RANGES = [
    // Global site width.
    'width' => ['min' => 0, 'max' => NULL],
    // Per-content-type width (apex_type_width entity).
    'content_type_width' => ['min' => 0, 'max' => NULL],
    // Per-node width (apex_node_width entity); no config schema to pin, the
    // bound applies through the form validator and the render clamp.
    'node_width' => ['min' => 0, 'max' => NULL],
    // Region padding and container gap.
    'spacing' => ['min' => 0, 'max' => 200],
  ];

  /**
   * Regions whose padding is off until the owner turns it back on.
   *
   * The primary navigation's menu supplies its own spacing; region padding on
   * top of it breaks the menu's look.
   *
   * @var list<string>
   */
  public const PADDING_OFF_BY_DEFAULT = ['nav_primary'];

  /**
   * The two padding axes a region can switch off separately.
   *
   * Each region and container stores `width__<key>_padding_<axis>_off_on`;
   * the theme emits `apex-padding-<axis>-off` from it.
   *
   * @var list<string>
   */
  public const PADDING_AXES = ['inline', 'block'];

  /**
   * Whether a region's padding is off when the owner has not chosen.
   *
   * @param string $region
   *   The region machine name.
   *
   * @return bool
   *   TRUE when the region ships with its padding off.
   */
  public static function paddingOffByDefault(string $region): bool {
    return in_array($region, self::PADDING_OFF_BY_DEFAULT, TRUE);
  }

  /**
   * Standalone regions that expose fullwidth + padding-off controls.
   *
   * A deliberate subset of apex.regions.yml's standalone individuals (overlays,
   * off-canvas nav and messages have no width control), pinned by
   * RegionRosterDriftTest.
   *
   * Declared here because both the theme-settings subscriber and
   * ApexWidthHooks::preprocessPage() read it; they must see the same list.
   *
   * @var list<string>
   */
  public const SINGLE_REGIONS = [
    'highlight',
    'header',
    'nav_primary',
    'hero',
    'title',
    'breadcrumb',
    'content_above',
    'content_below',
    'nav_footer',
    'copyright',
  ];

  /**
   * Grouped regions, keyed by the container that wraps them.
   *
   * A full mirror of apex.regions.yml's container->members relationship, pinned
   * to it by RegionRosterDriftTest. Children expose padding-off only; full
   * width is a container-level control, which is why the keys carry the
   * `_container` suffix and the members do not.
   *
   * @var array<string, list<string>>
   */
  public const GROUPED_REGIONS = [
    'top_container' => ['top_first', 'top_second', 'top_third'],
    'main_container' => ['sidebar_first', 'content', 'sidebar_second'],
    'bottom_container' => [
      'bottom_first',
      'bottom_second',
      'bottom_third',
      'bottom_fourth',
    ],
    'footer_container' => ['footer_first', 'footer_second', 'footer_third'],
  ];

  /**
   * Every full-width setting key this module owns, keyed by its short name.
   *
   * The key spelling is a cross-module contract: apex_responsive_image and
   * apex_layout read these keys, and a consumer reading a key that no longer
   * exists silently gets FALSE. So it is declared once, derived from the two
   * rosters.
   *
   * The short name is the region ID, or the container ID without its
   * `_container` suffix (top_container => top), matching the vocabulary of
   * apex_layout's LayoutCalculatorInterface::CONTAINER_CHILDREN. Singles and
   * containers share one keyspace; FullwidthSettingKeyDriftTest asserts the
   * schema round-trips both ways.
   *
   * @return array<string, string>
   *   Short name => theme setting key.
   */
  public static function fullwidthSettingKeys(): array {
    $keys = [];

    foreach (self::SINGLE_REGIONS as $region) {
      $keys[$region] = "width__{$region}_fullwidth_on";
    }

    foreach (array_keys(self::GROUPED_REGIONS) as $container) {
      $short = str_replace('_container', '', $container);
      $keys[$short] = "width__{$container}_fullwidth_on";
    }

    return $keys;
  }

  /**
   * Builds the per-unit range for a dimension-field category.
   *
   * @param string $category
   *   A key of self::PX_RANGES. An unknown category falls back to the global
   *   width bounds, which are the widest.
   *
   * @return \Drupal\apex\Service\Form\Dimension\DimensionFieldRange
   *   The px bounds plus the rem bounds and step derived from them.
   */
  public static function dimensionRange(string $category): DimensionFieldRange {
    $bounds = self::PX_RANGES[$category] ?? self::PX_RANGES['width'];

    return DimensionFieldRange::fromPx($bounds['min'], $bounds['max']);
  }

}
