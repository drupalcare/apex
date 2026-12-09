<?php

declare(strict_types=1);

namespace Drupal\apex_layout\Service\Layout;

use Drupal\apex\Service\Breakpoint\SiteBreakpointServiceInterface;

/**
 * Interface for Layout CSS Generator service.
 *
 * Generates dynamic CSS for per-region collapse breakpoints, mobile layout
 * order, and header responsive rules.
 *
 * @package Drupal\apex_layout\Service\Layout
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface LayoutCssGeneratorInterface {

  /**
   * Minimum allowed collapse breakpoint (px).
   *
   * Derived: the parent owns this bound because it needs it for its own clamp
   * (`SiteBreakpointService::getBreakpointKey()`, `BreakpointLadder.php:32`).
   */
  public const MIN_BREAKPOINT = SiteBreakpointServiceInterface::MIN_BREAKPOINT;

  /**
   * Maximum allowed collapse breakpoint (px).
   *
   * Derived from the parent, as MIN_BREAKPOINT.
   */
  public const MAX_BREAKPOINT = SiteBreakpointServiceInterface::MAX_BREAKPOINT;

  /**
   * Default collapse breakpoint applied to every region (px).
   *
   * Canonical owner for the per-region and header default breakpoints.
   */
  public const DEFAULT_BREAKPOINT = 992;

  /**
   * Default collapse breakpoints per region (px).
   *
   * Derived from DEFAULT_BREAKPOINT so the value lives in one place.
   *
   * @var array<string, int>
   */
  public const DEFAULT_BREAKPOINTS = [
    'header' => self::DEFAULT_BREAKPOINT,
    'top' => self::DEFAULT_BREAKPOINT,
    'main' => self::DEFAULT_BREAKPOINT,
    'bottom' => self::DEFAULT_BREAKPOINT,
    'footer' => self::DEFAULT_BREAKPOINT,
  ];

  /**
   * Builds per-region collapse CSS for grid layout activation.
   *
   * Each grouped region gets its own media query at its configured
   * breakpoint: multi-column above, single column below. Includes mobile order
   * CSS for main when configured.
   *
   * @param string $themeName
   *   The active theme machine name.
   *
   * @return string
   *   The generated CSS string, or empty string if no rules needed.
   */
  public function buildCollapseCss(string $themeName): string;

  /**
   * Builds header responsive CSS for default-center and default-stacked.
   *
   * Below the header breakpoint, branding stacks to its own row with
   * navigation items reordered above it.
   *
   * @param string $themeName
   *   The active theme machine name.
   *
   * @return string
   *   The header responsive CSS rules, or empty string if not needed.
   */
  public function buildHeaderResponsiveCss(string $themeName): string;

  /**
   * Gets the collapse breakpoint for a region.
   *
   * @param string $region
   *   The region name (header, top, main, bottom, footer).
   * @param string $themeName
   *   The active theme machine name.
   *
   * @return int
   *   The breakpoint in pixels, clamped to 320-1400.
   */
  public function getRegionBreakpoint(string $region, string $themeName): int;

}
