<?php

declare(strict_types=1);

namespace Drupal\apex\Service\Breakpoint;

use Drupal\apex\Service\FluidScale\FluidScaleCalculatorInterface;

/**
 * Interface for layout collapse breakpoint service.
 *
 * Provides centralized access to the main region collapse breakpoint from
 * theme settings. This service is used by multiple APEX modules (typography,
 * layout, menu, etc.) that need the main responsive breakpoint value.
 *
 * The breakpoint is stored as an integer (320-1400 px) in the theme setting
 * `layout__main_collapse_breakpoint`. Default: 992px.
 *
 * @package Drupal\apex\Service\Breakpoint
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface SiteBreakpointServiceInterface {

  /**
   * Default breakpoint in pixels when no setting is configured.
   */
  public const DEFAULT_BREAKPOINT = '992';

  /**
   * Base font size for rem calculations.
   *
   * Derived from FluidScaleCalculatorInterface, which owns px-per-rem for the
   * suite.
   */
  public const BASE_FONT_SIZE = FluidScaleCalculatorInterface::ROOT_FONT_SIZE;

  /**
   * Minimum allowed breakpoint value in pixels.
   */
  public const MIN_BREAKPOINT = 320;

  /**
   * Maximum allowed breakpoint value in pixels.
   */
  public const MAX_BREAKPOINT = 1400;

  /**
   * Gets the current main region collapse breakpoint as a string key.
   *
   * @return string
   *   The breakpoint in pixels as a string (e.g., '992').
   */
  public function getBreakpointKey(): string;

  /**
   * Gets the breakpoint value in pixels.
   *
   * @return int
   *   The breakpoint value in pixels (e.g., 992).
   */
  public function getBreakpointPx(): int;

  /**
   * Gets the breakpoint value in rem units.
   *
   * @return float
   *   The breakpoint value in rem (e.g., 62.0 for 992px).
   */
  public function getBreakpointRem(): float;

  /**
   * Gets the min-width value for media queries in rem.
   *
   * Used for desktop-first media queries: @media (min-width: Xrem)
   *
   * @return string
   *   The min-width rem value (e.g., '62rem').
   */
  public function getMinWidthRem(): string;

  /**
   * Gets the max-width value for media queries in rem.
   *
   * Uses the standard 0.00125rem offset to avoid overlap with min-width.
   * Used for mobile-first media queries: @media (max-width: Xrem)
   *
   * @return string
   *   The max-width rem value (e.g., '61.99875rem').
   */
  public function getMaxWidthRem(): string;

  /**
   * Generates a min-width media query.
   *
   * @param string $css
   *   The CSS rules to wrap in the media query.
   *
   * @return string
   *   Complete media query string.
   */
  public function wrapInMinWidthQuery(string $css): string;

  /**
   * Generates a max-width media query.
   *
   * @param string $css
   *   The CSS rules to wrap in the media query.
   *
   * @return string
   *   Complete media query string.
   */
  public function wrapInMaxWidthQuery(string $css): string;

}
