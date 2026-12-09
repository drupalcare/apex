<?php

declare(strict_types=1);

namespace Drupal\apex_layout\Service\Layout;

/**
 * Interface for Layout Options Provider service.
 *
 * Provides the layout option definitions used in theme settings forms and
 * layout calculations.
 *
 * @package Drupal\apex_layout\Service\Layout
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface LayoutOptionsProviderInterface {

  /**
   * Container regions that support multi-column layouts.
   */
  public const CONTAINER_REGIONS = ['top', 'main', 'bottom', 'footer'];

  /**
   * Default layout class for single column.
   */
  public const DEFAULT_SINGLE_COLUMN = 'apex-grid-1';

  /**
   * Default layout class for two columns.
   */
  public const DEFAULT_TWO_COLUMNS = 'apex-grid-1-1';

  /**
   * The main container's two-column default: "automatic", stored as ''.
   *
   * Empty lets LayoutCalculator::calculateLayout() reach
   * self::getSmartMainDefault(), which gives a lone sidebar the narrower
   * column. Every other region keeps self::DEFAULT_TWO_COLUMNS.
   */
  public const MAIN_TWO_COLUMNS_AUTO = '';

  /**
   * Default layout class for three columns.
   */
  public const DEFAULT_THREE_COLUMNS = 'apex-grid-1-1-1';

  /**
   * Default layout class for three columns in main region.
   */
  public const DEFAULT_THREE_COLUMNS_MAIN = 'apex-grid-1-2-1';

  /**
   * Default layout class for four columns.
   */
  public const DEFAULT_FOUR_COLUMNS = 'apex-grid-1-1-1-1';

  /**
   * Default mobile layout order.
   *
   * Matches natural HTML source order, so no reorder CSS is emitted for it.
   * Owner of the schema default and every comparison against the default.
   */
  public const DEFAULT_MOBILE_ORDER = 'left_main_right';

  /**
   * Gets two-column layout options.
   *
   * @return array<string, string>
   *   An array of layout options with keys as CSS classes and values as labels.
   *   Example: ['apex-grid-1-1' => '50%, 50%', 'apex-grid-2-1' => '67%, 33%'].
   */
  public function getTwoColumnOptions(): array;

  /**
   * Gets three-column layout options.
   *
   * @return array<string, string>
   *   An array of layout options with keys as CSS classes and values as labels.
   */
  public function getThreeColumnOptions(): array;

  /**
   * Gets four-column layout options.
   *
   * @return array<string, string>
   *   An array of layout options with keys as CSS classes and values as labels.
   */
  public function getFourColumnOptions(): array;

  /**
   * Gets mobile layout order options.
   *
   * @return array<string, string>
   *   An array of mobile layout options determining sidebar order.
   */
  public function getMobileLayoutOptions(): array;

  /**
   * Gets the default layout for a region based on column count.
   *
   * @param string $region
   *   The region name (top, main, bottom, footer).
   * @param int $columnCount
   *   The number of columns (1, 2, 3, or 4).
   *
   * @return string
   *   The default CSS layout class.
   */
  public function getDefaultLayout(string $region, int $columnCount): string;

  /**
   * Gets smart default for main region based on which sidebar is present.
   *
   * @param bool $hasFirstSidebar
   *   Whether the first sidebar has content.
   * @param bool $hasSecondSidebar
   *   Whether the second sidebar has content.
   *
   * @return string
   *   The appropriate two-column layout class.
   */
  public function getSmartMainDefault(bool $hasFirstSidebar, bool $hasSecondSidebar): string;

}
