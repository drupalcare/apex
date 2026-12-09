<?php

declare(strict_types=1);

namespace Drupal\apex\Service\FluidScale;

use Drupal\apex\Service\Breakpoint\BreakpointLadder;

/**
 * Interface for the fluid scale calculator service.
 *
 * Implements Utopia-style fluid type and space scale calculations using
 * CSS clamp() for smooth viewport-responsive scaling. All calculations
 * produce CSS custom property values that interpolate linearly between
 * a minimum viewport (320px) and maximum viewport (1400px).
 *
 * Typography uses modular scale ratios (Minor Third 1.2 at mobile,
 * Major Third 1.25 at desktop). Spacing uses base-relative multipliers
 * following the Utopia space scale pattern.
 *
 * @see https://utopia.fyi/
 * @see https://github.com/trys/utopia-core
 *
 * @package Drupal\apex\Service\FluidScale
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface FluidScaleCalculatorInterface {

  /**
   * Default minimum viewport width in pixels.
   */
  public const MIN_VIEWPORT = 320;

  /**
   * Default maximum viewport width in pixels.
   */
  public const MAX_VIEWPORT = 1400;

  /**
   * Scale ratio at minimum viewport (Minor Third).
   */
  public const MIN_RATIO = 1.2;

  /**
   * Scale ratio at maximum viewport (Major Third).
   */
  public const MAX_RATIO = 1.25;

  /**
   * Root font size assumed for px-to-rem conversion.
   */
  public const ROOT_FONT_SIZE = 16;

  /**
   * Absolute minimum font size in pixels (safety floor).
   *
   * No fluid type value will go below this, except where the owner's body
   * size is itself smaller: the body and the steps below it are then floored
   * at the body, so small text never sits above the body (and an 8px body
   * is not lifted to 14px). Steps above the body keep this floor.
   */
  public const FLOOR_FONT_SIZE = 14;

  /**
   * Absolute minimum spacing in pixels (safety floor).
   *
   * No fluid space value will go below this, regardless of calculation.
   */
  public const FLOOR_SPACE = 2;

  /**
   * Bounds on the BASE font size a scale is built from, in pixels.
   *
   * Bounds the input, unlike FLOOR_FONT_SIZE, which floors a computed size.
   * Every size in a scale derives from the base, so an unbounded one makes
   * the page unreadable.
   *
   * Held here because this service consumes the value and more than one
   * caller supplies it (`ApexTokenHooks`, `apex_typography`). The settings
   * form range derives from these (`ApexTypographyDefaults::PX_RANGES`),
   * pinned by a drift test.
   */
  public const MIN_BASE_FONT_SIZE = 8;

  /**
   * Largest permitted base font size in pixels.
   *
   * @see self::MIN_BASE_FONT_SIZE
   */
  public const MAX_BASE_FONT_SIZE = 32;

  /**
   * Bounds on a DISPLAY font size supplied per element, in pixels.
   *
   * Deliberately wider than the base size: display type may be very large,
   * while the base is the root of a readable body scale.
   */
  public const MIN_DISPLAY_FONT_SIZE = 8;

  /**
   * Largest permitted display font size in pixels.
   *
   * @see self::MIN_DISPLAY_FONT_SIZE
   */
  public const MAX_DISPLAY_FONT_SIZE = 200;

  /**
   * Bounds on a caller-supplied unitless body line-height.
   *
   * Applies to the manual line-height a caller may pass to
   * buildManualTypeScale(); the curve-computed values are already bounded by
   * LINE_HEIGHT_CURVE's endpoints.
   */
  public const MIN_LINE_HEIGHT = 1.0;

  /**
   * Largest permitted caller-supplied line-height.
   *
   * @see self::MIN_LINE_HEIGHT
   */
  public const MAX_LINE_HEIGHT = 3.0;

  /**
   * Line-height values for each type scale step.
   *
   * Follows the typographic principle that line-height should decrease
   * as font size increases. Larger text needs less leading because the
   * visual space between lines is already greater at larger sizes.
   *
   * These are unitless ratios (multiplied by the element's font-size).
   *
   * @var array<string, float>
   */
  public const LEADING = [
    '2xs' => 1.65,
    'xs' => 1.6,
    'base' => 1.5,
    'lg' => 1.4,
    'xl' => 1.35,
    '2xl' => 1.3,
    '3xl' => 1.25,
    '4xl' => 1.2,
  ];

  /**
   * Spacing multipliers following the Utopia space scale.
   *
   * Maps t-shirt size labels to multipliers of the base font size.
   * The progression is denser near the origin for fine-grained control
   * at small spacings, and sparser at the top for larger gaps.
   *
   * @var array<string, float>
   */
  public const SPACE_MULTIPLIERS = [
    '3xs' => 0.25,
    '2xs' => 0.5,
    'xs' => 0.75,
    's' => 1.0,
    'm' => 1.5,
    'l' => 2.0,
    'xl' => 3.0,
    '2xl' => 4.0,
    '3xl' => 6.0,
  ];

  /**
   * Default one-up space pairs for moderate responsive scaling.
   *
   * Each pair interpolates from one size to the next size up,
   * providing moderate viewport-responsive spacing.
   *
   * @var array<int, array{0: string, 1: string}>
   */
  public const ONE_UP_PAIRS = [
    ['3xs', '2xs'],
    ['2xs', 'xs'],
    ['xs', 's'],
    ['s', 'm'],
    ['m', 'l'],
    ['l', 'xl'],
    ['xl', '2xl'],
    ['2xl', '3xl'],
  ];

  /**
   * Default custom space pairs for dramatic responsive scaling.
   *
   * These skip multiple steps for more aggressive viewport response,
   * useful for section spacing, hero sections, and page margins.
   *
   * @var array<int, array{0: string, 1: string}>
   */
  public const CUSTOM_PAIRS = [
    ['s', 'l'],
    ['s', 'xl'],
    ['m', 'xl'],
    ['l', '2xl'],
  ];

  /**
   * Calculates a CSS clamp() expression for fluid scaling.
   *
   * Produces a clamp() value that scales linearly between two viewport
   * widths. Uses the formula from utopia-core:
   *   slope = (maxSize - minSize) / (maxViewport - minViewport)
   *   intercept = minSize - slope × minViewport
   *   clamp(minRem, interceptRem + slope×100vw, maxRem)
   *
   * @param float $minSize
   *   The minimum size in pixels (at min viewport).
   * @param float $maxSize
   *   The maximum size in pixels (at max viewport).
   * @param float $minViewport
   *   The minimum viewport width in pixels.
   * @param float $maxViewport
   *   The maximum viewport width in pixels.
   *
   * @return string
   *   A CSS clamp() expression using rem and vw units.
   *   Example: "clamp(0.875rem, 0.83rem + 0.23vw, 1rem)"
   */
  public function calculateClamp(
    float $minSize,
    float $maxSize,
    float $minViewport = self::MIN_VIEWPORT,
    float $maxViewport = self::MAX_VIEWPORT,
  ): string;

  /**
   * Builds a complete fluid typography scale.
   *
   * Generates CSS custom properties for each step of the type scale,
   * using modular scale ratios that interpolate between viewports.
   * At the minimum viewport, sizes follow the minRatio; at maximum
   * viewport, they follow the maxRatio.
   *
   * The admin's base font size is treated as the ceiling (max viewport
   * value). The floor is derived by dividing by the maxRatio.
   *
   * @param float $maxBase
   *   The base font size ceiling in pixels (admin's value, at max viewport).
   * @param float $minRatio
   *   The modular scale ratio at minimum viewport.
   * @param float $maxRatio
   *   The modular scale ratio at maximum viewport.
   * @param int $stepsAbove
   *   Number of scale steps above the base (for headings, display text).
   * @param int $stepsBelow
   *   Number of scale steps below the base (for small text, captions).
   * @param float $minViewport
   *   The minimum viewport width in pixels.
   * @param float $maxViewport
   *   The maximum viewport width in pixels.
   *
   * @return array<string, string>
   *   Associative array of CSS custom property name => value.
   *   Includes both clamp() font-size tokens and paired unitless
   *   line-height tokens for each step:
   *   - '--apex-text-base' => 'clamp(0.875rem, 0.83rem + 0.23vw, 1rem)'
   *   - '--apex-leading-base' => '1.5'
   *   - '--apex-text-lg' => 'clamp(1.05rem, 0.98rem + 0.35vw, 1.25rem)'
   *   - '--apex-leading-lg' => '1.4'
   */
  public function buildTypeScale(
    float $maxBase,
    float $minRatio = self::MIN_RATIO,
    float $maxRatio = self::MAX_RATIO,
    int $stepsAbove = 5,
    int $stepsBelow = 2,
    float $minViewport = self::MIN_VIEWPORT,
    float $maxViewport = self::MAX_VIEWPORT,
  ): array;

  /**
   * Builds a complete fluid spacing scale.
   *
   * Generates individual space tokens using Utopia's multiplier pattern.
   * Each size is a multiple of the base font size, with both min and max
   * values scaled by the multiplier.
   *
   * @param float $maxBase
   *   The base font size ceiling in pixels (admin's value).
   * @param float $minViewport
   *   The minimum viewport width in pixels.
   * @param float $maxViewport
   *   The maximum viewport width in pixels.
   *
   * @return array<string, string>
   *   Associative array of CSS custom property name => clamp() value.
   *   Example:
   *   - '--apex-space-3xs' => 'clamp(0.19rem, 0.17rem + 0.09vw, 0.25rem)'
   *   - '--apex-space-s' => 'clamp(0.75rem, 0.68rem + 0.37vw, 1rem)'
   *   - '--apex-space-xl' => 'clamp(2.25rem, 2.03rem + 1.11vw, 3rem)'
   */
  public function buildSpaceScale(
    float $maxBase,
    float $minViewport = self::MIN_VIEWPORT,
    float $maxViewport = self::MAX_VIEWPORT,
  ): array;

  /**
   * Builds fluid space pair tokens.
   *
   * Space pairs interpolate between two different sizes in the scale,
   * creating more dramatic viewport-responsive spacing. One-up pairs
   * (adjacent sizes) provide moderate scaling; custom pairs (skipping
   * sizes) provide dramatic scaling.
   *
   * @param float $maxBase
   *   The base font size ceiling in pixels (admin's value).
   * @param float $minViewport
   *   The minimum viewport width in pixels.
   * @param float $maxViewport
   *   The maximum viewport width in pixels.
   *
   * @return array<string, string>
   *   Associative array of CSS custom property name => clamp() value.
   *   Example:
   *   - '--apex-space-s-m' => 'clamp(0.75rem, 0.52rem + 1.11vw, 1.5rem)'
   *   - '--apex-space-s-l' => 'clamp(0.75rem, 0.29rem + 2.22vw, 2rem)'
   */
  public function buildSpacePairs(
    float $maxBase,
    float $minViewport = self::MIN_VIEWPORT,
    float $maxViewport = self::MAX_VIEWPORT,
  ): array;

  /**
   * Calculates a fluid clamp() for an admin-overridden value.
   *
   * When the admin provides a custom value (e.g., container gap = 30px),
   * this generates a fluid clamp() for that specific value. The floor
   * is derived using the same ratio as the space scale.
   *
   * @param float $maxValue
   *   The admin's ceiling value in pixels (at max viewport).
   * @param float $maxBase
   *   The base font size ceiling in pixels (for deriving the floor ratio).
   * @param float $minViewport
   *   The minimum viewport width in pixels.
   * @param float $maxViewport
   *   The maximum viewport width in pixels.
   *
   * @return string
   *   A CSS clamp() expression.
   */
  public function calculateOverrideClamp(
    float $maxValue,
    float $maxBase,
    float $minViewport = self::MIN_VIEWPORT,
    float $maxViewport = self::MAX_VIEWPORT,
  ): string;

  /**
   * Builds a fluid clamp() for a sm/lg pair (e.g., site name, page title).
   *
   * The admin provides separate small-screen and large-screen values.
   * Each gets its own clamp() in its viewport zone, with the floor
   * derived by dividing the admin value by the scale ratio.
   *
   * @param float $smValue
   *   The admin's small-screen value in pixels.
   * @param float $lgValue
   *   The admin's large-screen value in pixels.
   * @param float $breakpoint
   *   The pixel breakpoint where sm transitions to lg.
   * @param float $minViewport
   *   The minimum viewport width in pixels.
   * @param float $maxViewport
   *   The maximum viewport width in pixels.
   *
   * @return array{sm: string, lg: string}
   *   Two clamp() expressions:
   *   - 'sm': Scales from floor to smValue across minViewport → breakpoint.
   *   - 'lg': Scales from floor to lgValue across breakpoint → maxViewport.
   */
  public function buildSmLgPair(
    float $smValue,
    float $lgValue,
    float $breakpoint,
    float $minViewport = self::MIN_VIEWPORT,
    float $maxViewport = self::MAX_VIEWPORT,
  ): array;

  /**
   * Calculates an appropriate line-height for a given font size.
   *
   * Uses linear interpolation between known typographic data points to
   * produce a unitless line-height. Follows the principle that larger
   * text needs less leading because the visual space between lines is
   * already greater at larger absolute sizes.
   *
   * The curve is font-agnostic — tuned for common web fonts (system-ui,
   * popular Google Fonts). For fonts with unusual metrics, manual mode
   * allows the user to override.
   *
   * @param float $fontSizePx
   *   The font size in pixels.
   *
   * @return float
   *   A unitless line-height value (typically 1.2–1.65).
   */
  public function calculateLineHeight(float $fontSizePx): float;

  /**
   * Builds a static type scale for manual mode at discrete breakpoints.
   *
   * Unlike the fluid clamp() system, this produces fixed rem values at
   * each breakpoint. The scale ratio interpolates linearly between
   * minRatio (at minViewport) and maxRatio (at maxViewport); the body is
   * the owner's $basePx at every breakpoint, as fixed mode writes it.
   *
   * For each breakpoint, computes the text steps around that body (step k =
   * $basePx x ratio^k) and the shared heading margin (= $basePx in rem).
   * Heading sizes and line heights are not returned: apex_theme maps h1..h6
   * onto the steps (h1 = 4xl ... h5 = lg, h6 = base) and derives heading
   * line heights from the body line height (apex-typography-base.css).
   *
   * @param float $basePx
   *   The admin's base font size in pixels (desktop value).
   * @param float[] $breakpoints
   *   Array of breakpoint widths in pixels. Defaults to the canonical ladder,
   *   BreakpointLadder::PX.
   * @param float $minViewport
   *   The minimum viewport width in pixels.
   * @param float $maxViewport
   *   The maximum viewport width in pixels.
   * @param float|null $baseLineHeight
   *   The user's manually chosen body line-height (unitless). When NULL, the
   *   body line height is the typographic curve's value for $basePx.
   *
   * @return array<array-key, array<string, string|float>>
   *   Keyed by breakpoint label: the string 'base' for mobile-first, then one
   *   key per breakpoint width (int: PHP canonicalizes numeric string keys).
   *   Each entry contains:
   *   - 'h_margin': Heading margin-block-end in rem (string): $basePx.
   *   - 'body_size': Body font size in rem (string): $basePx.
   *   - 'body_lh': Body line-height unitless (float), the same at every
   *     breakpoint.
   *   - 'lg_size', 'xl_size', '2xl_size', '3xl_size', '4xl_size': $basePx x
   *     ratio^1..5 at this breakpoint's ratio, in rem (string), unfloored.
   *   - 'xs_size', '2xs_size': $basePx / ratio and / ratio^2 in rem
   *     (string), floored at FLOOR_FONT_SIZE, or at the body when the body
   *     is smaller, as the fluid scale floors its lower steps.
   */
  public function buildManualTypeScale(
    float $basePx,
    array $breakpoints = BreakpointLadder::PX,
    float $minViewport = self::MIN_VIEWPORT,
    float $maxViewport = self::MAX_VIEWPORT,
    ?float $baseLineHeight = NULL,
  ): array;

  /**
   * Converts a pixel value to rem based on root font size.
   *
   * @param float $px
   *   The value in pixels.
   *
   * @return float
   *   The value in rem units.
   */
  public function pxToRem(float $px): float;

  /**
   * Builds all fluid tokens from a base font size.
   *
   * Convenience method that generates the complete token set:
   * type scale + space scale + space pairs.
   *
   * @param float $maxBase
   *   The base font size ceiling in pixels (admin's value).
   *
   * @return array<string, string>
   *   Complete associative array of all CSS custom property name => clamp()
   *   values.
   */
  public function buildAllTokens(float $maxBase): array;

}
