<?php

declare(strict_types=1);

namespace Drupal\apex_typography;

use Drupal\apex\Service\FluidScale\FluidScaleCalculatorInterface;
use Drupal\apex\Service\Form\Dimension\DimensionFieldRange;

/**
 * Canonical default values and bounds for apex_typography theme settings.
 *
 * Single source of truth for every typography setting default: the config
 * schema `default_value`, the form `#default_value` fallbacks and the service
 * fallbacks all resolve here, and a drift test asserts the schema agrees.
 *
 * The px bounds of the font-size settings live here too: the form renders
 * against them and the render path clamps to them. A drift test pins the
 * schema Range constraints to these numbers.
 *
 * @package Drupal\apex_typography
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ApexTypographyDefaults {

  /**
   * Pixels per 1rem, used for px-to-rem conversion.
   *
   * Derived from the fluid scale, which owns the rem size.
   */
  public const BASE_FONT_SIZE = FluidScaleCalculatorInterface::ROOT_FONT_SIZE;

  /**
   * Global (body) font size value.
   */
  public const GLOBAL_FONT_SIZE = 16.0;

  /**
   * Global line height (unitless).
   */
  public const LINE_HEIGHT = 1.5;

  /**
   * Site name font size on small screens.
   */
  public const SITE_NAME_SM = 24.0;

  /**
   * Site name font size on large screens.
   */
  public const SITE_NAME_LG = 36.0;

  /**
   * Page title font size on small screens.
   */
  public const TITLE_SM = 24.0;

  /**
   * Page title font size on large screens.
   */
  public const TITLE_LG = 36.0;

  /**
   * Default size unit for font-size settings.
   */
  public const SIZE_UNIT = 'px';

  /**
   * Default node date format machine name.
   */
  public const DATE_FORMAT = 'apex_date_l';

  /**
   * Smallest permitted line height.
   *
   * Derived: the fluid scale calculator consumes this number and owns it.
   */
  public const LINE_HEIGHT_MIN = FluidScaleCalculatorInterface::MIN_LINE_HEIGHT;

  /**
   * Largest permitted line height.
   */
  public const LINE_HEIGHT_MAX = FluidScaleCalculatorInterface::MAX_LINE_HEIGHT;

  /**
   * Spinner step for the line-height field.
   */
  public const LINE_HEIGHT_STEP = 0.1;

  /**
   * Px bounds per font-size category, derived from the service that uses them.
   *
   * Body text (the root every size derives from) and display text (site name,
   * page title, legitimately large) are different domains. Only the px pair is
   * declared; the rem pair and step derive via DimensionFieldRange::fromPx so
   * a unit flip round-trips losslessly. The numbers are owned by
   * FluidScaleCalculatorInterface, which clamps them, and pinned by
   * \Drupal\Tests\apex_typography\Unit\Schema\SchemaDefaultsDriftTest.
   *
   * @var array<string, array{min: int, max: int}>
   */
  public const PX_RANGES = [
    // Body text.
    'base' => [
      'min' => FluidScaleCalculatorInterface::MIN_BASE_FONT_SIZE,
      'max' => FluidScaleCalculatorInterface::MAX_BASE_FONT_SIZE,
    ],
    // Display text — site name and page title.
    'heading' => [
      'min' => FluidScaleCalculatorInterface::MIN_DISPLAY_FONT_SIZE,
      'max' => FluidScaleCalculatorInterface::MAX_DISPLAY_FONT_SIZE,
    ],
  ];

  /**
   * Maps each font-size setting base name to its bounds category.
   *
   * @var array<string, string>
   */
  public const FIELD_CATEGORIES = [
    'typography__base_size' => 'base',
    'typography__site_name_font_size' => 'heading',
    'typography__title_font_size' => 'heading',
  ];

  /**
   * Which manual settings each Auto toggle hides, and their defaults.
   *
   * The gate is inverted (as apex_width's spacing Auto): a CHECKED Auto
   * toggle means the manual values are inert. `#states` is client-side only,
   * so the hidden inputs still POST; without a reset an old manual value is
   * stored and comes back when Auto is unticked. The map lives here because
   * defaults have one owner.
   *
   * @return array<string, array<string, scalar>>
   *   Auto toggle key => [manual setting key => the default to restore].
   */
  public static function autoGatedSettings(): array {
    return [
      'typography__fluid_auto_on' => [
        'typography__line_height' => self::LINE_HEIGHT,
      ],
      'typography__site_name_auto_on' => [
        'typography__site_name_font_size_sm' => self::SITE_NAME_SM,
        'typography__site_name_font_size_lg' => self::SITE_NAME_LG,
        'typography__site_name_unit' => self::SIZE_UNIT,
      ],
      'typography__title_auto_on' => [
        'typography__title_font_size_sm' => self::TITLE_SM,
        'typography__title_font_size_lg' => self::TITLE_LG,
        'typography__title_unit' => self::SIZE_UNIT,
      ],
    ];
  }

  /**
   * Builds the per-unit range for a font-size setting.
   *
   * The form renders against this range and the render path clamps to it.
   *
   * @param string $name
   *   The font-size setting base name (e.g. 'typography__base_size').
   *
   * @return \Drupal\apex\Service\Form\Dimension\DimensionFieldRange
   *   The px bounds plus the rem bounds and step derived from them.
   */
  public static function dimensionRange(string $name): DimensionFieldRange {
    $category = self::FIELD_CATEGORIES[$name] ?? 'heading';
    $bounds = self::PX_RANGES[$category];

    return DimensionFieldRange::fromPx($bounds['min'], $bounds['max']);
  }

}
