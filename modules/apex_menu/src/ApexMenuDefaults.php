<?php

declare(strict_types=1);

namespace Drupal\apex_menu;

use Drupal\apex\Service\Form\Dimension\DimensionFieldRange;

/**
 * Single source of truth for the apex_menu style dimension settings.
 *
 * Most defaults live in ApexMenuBlock::defaultConfiguration. The three px/rem
 * style dimensions need an owner here because the form renders against them
 * and build() clamps against them.
 *
 * Only the px pair is declared; the rem pair and step derive from it (see
 * DimensionFieldRange::fromPx) so a unit flip round-trips losslessly.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ApexMenuDefaults {

  /**
   * The menu type a block falls back to.
   *
   * Read by defaultConfiguration() and MenuTypeManager::normalizeType(),
   * which clamps an out-of-range stored value to it.
   */
  public const MENU_TYPE = 'standard';

  /**
   * The mobile breakpoint a block falls back to.
   *
   * Interpolated into a library name, so an unrecognized value fails silently.
   */
  public const BREAKPOINT = '992';

  /**
   * Default value for every style dimension setting.
   *
   * Zero means the block emits no custom property and the menu inherits the
   * theme's font size / padding, hence the px bounds start at 0.
   */
  public const STYLE_DIMENSION_VALUE = 0.0;

  /**
   * Default unit for every style dimension setting.
   */
  public const STYLE_DIMENSION_UNIT = 'px';

  /**
   * Px bounds per dimension-field category — this module owns these numbers.
   *
   * The categories coincide today but are independent limits, so they stay
   * separate.
   *
   * @var array<string, array{min: int, max: int}>
   */
  public const PX_RANGES = [
    // Top-level item font size.
    'font_size' => ['min' => 0, 'max' => 100],
    // Vertical padding, top-level and nested.
    'spacing' => ['min' => 0, 'max' => 100],
  ];

  /**
   * Bounds and default for the block's plain integer settings.
   *
   * The form's #min/#max, the submit handler, the render path and the schema
   * Range all read these numbers; a config import reaches the setting with
   * no form involved, so the render path clamps too.
   * MenuIntegerRangeDriftTest ties the schema to this constant.
   *
   * @var array<string, array{min: int, max: int, default: int}>
   */
  public const INTEGER_RANGES = [
    'menu__first_link_width' => ['min' => 6, 'max' => 200, 'default' => 32],
    'menu__first_link_height' => ['min' => 6, 'max' => 200, 'default' => 32],
    'menu__level' => ['min' => 1, 'max' => 9, 'default' => 1],
    'menu__depth' => ['min' => 0, 'max' => 9, 'default' => 0],
  ];

  /**
   * Clamps a stored integer setting to its INTEGER_RANGES bounds.
   *
   * @param string $key
   *   A key of INTEGER_RANGES.
   * @param mixed $value
   *   The stored or submitted value.
   *
   * @return int
   *   The value within bounds, or the default when it is not numeric.
   */
  public static function clampInteger(string $key, mixed $value): int {
    $range = self::INTEGER_RANGES[$key];
    if (!is_numeric($value)) {
      return $range['default'];
    }

    return max($range['min'], min($range['max'], (int) $value));
  }

  /**
   * Bounds and default for the two animation-speed settings, in ms per item.
   *
   * Read by defaultConfiguration(), the Responsive tab fields and build(),
   * which clamps before writing the value onto the `<nav>`; the form's
   * `#min`/`#max` are browser-side only (config import bypasses them).
   *
   * The rows differ on purpose: a small-screen submenu slides the whole
   * viewport height, and mega is why large runs to 700 (one panel reveal
   * rather than per item).
   *
   * @var array<string, array{min: int, max: int, default: int}>
   */
  public const ANIMATION_SPEED_MS = [
    'menu__animation_speed_large' => [
      'min' => 10,
      'max' => 700,
      'default' => 50,
    ],
    'menu__animation_speed_small' => [
      'min' => 10,
      'max' => 200,
      'default' => 50,
    ],
  ];

  /**
   * The ceiling a computed submenu duration is clamped to, per menu type.
   *
   * Not a setting: the point past which a reveal reads as a stall. Per type
   * because a full-width mega panel legitimately takes longer than a dropdown.
   *
   * @var array<string, int>
   */
  public const MAX_DURATION_MS = [
    'mega' => 800,
  ];

  /**
   * The duration ceiling for every menu type MAX_DURATION_MS does not name.
   */
  public const MAX_DURATION_MS_DEFAULT = 400;

  /**
   * Maps each dimension setting name to its bounds category.
   *
   * @var array<string, string>
   */
  public const FIELD_CATEGORIES = [
    'menu__style_font_size' => 'font_size',
    'menu__style_padding_block' => 'spacing',
    'menu__style_padding_block_nested' => 'spacing',
  ];

  /**
   * Builds the per-unit range for a style dimension setting.
   *
   * The form renders against this range and build() clamps against it.
   *
   * @param string $name
   *   The dimension setting name (the value key, without the _unit suffix).
   *
   * @return \Drupal\apex\Service\Form\Dimension\DimensionFieldRange
   *   The px bounds plus the rem bounds and step derived from them.
   */
  public static function dimensionRange(string $name): DimensionFieldRange {
    $category = self::FIELD_CATEGORIES[$name] ?? 'spacing';
    $bounds = self::PX_RANGES[$category];

    return DimensionFieldRange::fromPx($bounds['min'], $bounds['max']);
  }

  /**
   * Clamps a stored animation speed into the range the form declares.
   *
   * @param string $name
   *   The setting name, a key of ANIMATION_SPEED_MS.
   * @param mixed $value
   *   The stored value, from block configuration.
   *
   * @return int
   *   The value, clamped; the default when it is not a usable number.
   */
  public static function animationSpeed(string $name, mixed $value): int {
    $bounds = self::ANIMATION_SPEED_MS[$name];
    if (!is_numeric($value)) {
      return $bounds['default'];
    }

    return max($bounds['min'], min($bounds['max'], (int) $value));
  }

  /**
   * The duration ceiling for a menu type.
   *
   * @param string $menuType
   *   The menu type, already normalized by MenuTypeManager::normalizeType().
   *
   * @return int
   *   The ceiling in milliseconds.
   */
  public static function maxDuration(string $menuType): int {
    return self::MAX_DURATION_MS[$menuType] ?? self::MAX_DURATION_MS_DEFAULT;
  }

}
