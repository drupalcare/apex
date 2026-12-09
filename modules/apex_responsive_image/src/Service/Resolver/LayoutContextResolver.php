<?php

declare(strict_types=1);

namespace Drupal\apex_responsive_image\Service\Resolver;

use Drupal\apex\Service\Breakpoint\SiteBreakpointServiceInterface;
use Drupal\apex\Service\FluidScale\FluidScaleCalculatorInterface;
use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex\Service\Width\ResolvedWidthProviderInterface;
use Drupal\apex_layout\Service\Layout\LayoutCalculatorInterface;
use Drupal\apex_width\ApexWidthDefaults;
use Drupal\Core\Cache\RefinableCacheableDependencyInterface;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\node\NodeInterface;

/**
 * Resolves layout context for a region into calculator-ready data.
 *
 * Bridges between the layout/width contracts and the pure
 * SlotWidthCalculator. Reads theme settings and layout services to
 * produce a normalized data array the calculator consumes.
 *
 * The site width comes from the parent's ResolvedWidthProviderInterface: a
 * `sizes` attribute cannot express a container query, but it can express the
 * concrete px width resolved server-side (node > type > global). rem-to-px
 * goes through FluidScaleCalculatorInterface::ROOT_FONT_SIZE.
 *
 * The module depends on apex_width in info.yml because the width__* settings
 * read here are only configurable when it is installed. The full-width
 * setting keys come from ApexWidthDefaults rather than being built locally,
 * so a rename in the owner cannot silently turn into FALSE here.
 *
 * @see \Drupal\apex\Service\Width\ResolvedWidthProviderInterface
 * @see docs/planning/RESOLVED-SITE-WIDTH-CONTRACT.md
 *
 * @package Drupal\apex_responsive_image\Service\Resolver
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class LayoutContextResolver implements LayoutContextResolverInterface {

  /**
   * Fallback collapse breakpoints per container (px) for `sizes` estimation.
   *
   * Intentionally differs from apex_layout; do not unify. These are only the
   * unset-default fallback: both this resolver and apex_layout's
   * LayoutCssGenerator read `layout__{container}_collapse_breakpoint` first
   * (see getCollapseBreakpoint()). The canonical layout defaults
   * (LayoutCssGeneratorInterface::DEFAULT_BREAKPOINTS) drive the collapse CSS;
   * these feed the SlotWidthCalculator's `sizes` estimate. `main` holds
   * multi-column longer (992); the widget rows fall back to 768.
   *
   * @var array<string, int>
   */
  private const DEFAULT_BREAKPOINTS = [
    'top' => 768,
    'main' => 992,
    'bottom' => 768,
    'footer' => 768,
  ];

  /**
   * Maps each region to its type and container/slot info.
   *
   * Single regions occupy the full container width.
   * Grouped regions share width based on grid fractions.
   *
   * @var array<string, array{type: string, container?: string}>
   */
  private const REGION_MAP = [
    // Single regions — full container width, one column.
    'highlight' => ['type' => 'single'],
    'header' => ['type' => 'single'],
    'nav_primary' => ['type' => 'single'],
    'hero' => ['type' => 'single'],
    'title' => ['type' => 'single'],
    'breadcrumb' => ['type' => 'single'],
    'content_above' => ['type' => 'single'],
    'content_below' => ['type' => 'single'],
    'nav_footer' => ['type' => 'single'],
    'copyright' => ['type' => 'single'],
    // Grouped regions — container determined from CONTAINER_CHILDREN.
    'top_first' => ['type' => 'grouped', 'container' => 'top'],
    'top_second' => ['type' => 'grouped', 'container' => 'top'],
    'top_third' => ['type' => 'grouped', 'container' => 'top'],
    'sidebar_first' => ['type' => 'grouped', 'container' => 'main'],
    'content' => ['type' => 'grouped', 'container' => 'main'],
    'sidebar_second' => ['type' => 'grouped', 'container' => 'main'],
    'bottom_first' => ['type' => 'grouped', 'container' => 'bottom'],
    'bottom_second' => ['type' => 'grouped', 'container' => 'bottom'],
    'bottom_third' => ['type' => 'grouped', 'container' => 'bottom'],
    'bottom_fourth' => ['type' => 'grouped', 'container' => 'bottom'],
    'footer_first' => ['type' => 'grouped', 'container' => 'footer'],
    'footer_second' => ['type' => 'grouped', 'container' => 'footer'],
    'footer_third' => ['type' => 'grouped', 'container' => 'footer'],
  ];

  /**
   * Constructs LayoutContextResolver.
   *
   * @param \Drupal\apex_layout\Service\Layout\LayoutCalculatorInterface $layoutCalculator
   *   The layout calculator service.
   * @param \Drupal\apex\Service\Width\ResolvedWidthProviderInterface $resolvedWidthProvider
   *   The resolved site width provider.
   * @param \Drupal\apex\Service\ThemeDetectionServiceInterface $themeDetection
   *   The theme detection service.
   * @param \Drupal\Core\Routing\RouteMatchInterface $routeMatch
   *   The current route match.
   * @param \Drupal\Core\Extension\ThemeSettingsProvider $themeSettingsProvider
   *   The theme settings provider.
   */
  public function __construct(
    private readonly LayoutCalculatorInterface $layoutCalculator,
    private readonly ResolvedWidthProviderInterface $resolvedWidthProvider,
    private readonly ThemeDetectionServiceInterface $themeDetection,
    private readonly RouteMatchInterface $routeMatch,
    private readonly ThemeSettingsProvider $themeSettingsProvider,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function resolve(
    string $region,
    array $populatedRegions,
    ?RefinableCacheableDependencyInterface $cacheability = NULL,
  ): array {
    $themeName = $this->themeDetection->getActiveThemeName();
    $siteWidthPx = $this->getEffectiveSiteWidthPx($themeName, $cacheability);
    $regionInfo = self::REGION_MAP[$region] ?? NULL;

    if ($regionInfo === NULL) {
      // Unknown region — return single-type defaults for safe fallback.
      return $this->buildSingleRegionData($siteWidthPx);
    }

    $paddingInline = $this->getPaddingInlinePx($themeName);

    if ($regionInfo['type'] === 'single') {
      $fullwidthOn = $this->isFullwidth($region, $themeName);
      $paddingOffOn = $this->getSingleRegionPaddingOff($region, $themeName);

      return [
        'type' => 'single',
        'site_width_px' => $siteWidthPx,
        'padding_inline' => $paddingInline,
        'container_gap' => 0.0,
        'fractions' => [1],
        'slot_index' => 0,
        'collapse_breakpoint' => 0,
        'fullwidth_on' => $fullwidthOn,
        'padding_off_on' => $paddingOffOn,
        'gap_off_on' => FALSE,
      ];
    }

    // Grouped region.
    $container = $regionInfo['container'];
    $containerGap = $this->getContainerGapPx($themeName);

    // Build a fake page array for calculateLayout — it only checks !empty().
    $page = [];
    foreach ($populatedRegions as $r) {
      $page[$r] = TRUE;
    }

    // Get the current node for per-content-type layout overrides.
    $node = $this->routeMatch->getParameter('node');
    $contentType = $node instanceof NodeInterface ? $node->bundle() : NULL;

    // Delegate grid class resolution to the layout calculator.
    $gridClass = $this->layoutCalculator->calculateLayout($container, $page, $contentType);
    $fractions = $this->parseGridClassToFractions($gridClass);

    // Determine slot index: position among populated children.
    // @phpstan-ignore nullCoalesce.offset
    $children = LayoutCalculatorInterface::CONTAINER_CHILDREN[$container] ?? [];
    $populatedChildren = array_values(array_filter(
      $children,
      static fn(string $child): bool => in_array($child, $populatedRegions, TRUE),
    ));
    $slotIndex = array_search($region, $populatedChildren, TRUE);
    $slotIndex = $slotIndex !== FALSE ? (int) $slotIndex : 0;

    // Read container-specific settings.
    $collapseBreakpoint = $this->getCollapseBreakpoint($container, $themeName);
    $fullwidthOn = $this->isFullwidth($container, $themeName);
    // Only side padding narrows an image; top and bottom padding do not.
    $paddingOffOn = (bool) $this->themeSettingsProvider
      ->getSetting("width__{$container}_container_padding_inline_off_on", $themeName);
    $gapOffOn = (bool) $this->themeSettingsProvider
      ->getSetting("width__{$container}_container_gap_off_on", $themeName);

    return [
      'type' => 'grouped',
      'site_width_px' => $siteWidthPx,
      'padding_inline' => $paddingInline,
      'container_gap' => $containerGap,
      'fractions' => $fractions,
      'slot_index' => $slotIndex,
      'collapse_breakpoint' => $collapseBreakpoint,
      'fullwidth_on' => $fullwidthOn,
      'padding_off_on' => $paddingOffOn,
      'gap_off_on' => $gapOffOn,
    ];
  }

  /**
   * Builds single-region data with safe defaults.
   *
   * @param float $siteWidthPx
   *   The already-resolved site width in px, so the caller resolves (and
   *   bubbles the cacheability of) the width exactly once.
   *
   * @return array{
   *   type: string,
   *   site_width_px: float,
   *   padding_inline: float,
   *   container_gap: float,
   *   fractions: int[],
   *   slot_index: int,
   *   collapse_breakpoint: int,
   *   fullwidth_on: bool,
   *   padding_off_on: bool,
   *   gap_off_on: bool,
   *   }
   */
  private function buildSingleRegionData(float $siteWidthPx): array {
    $themeName = $this->themeDetection->getActiveThemeName();

    return [
      'type' => 'single',
      'site_width_px' => $siteWidthPx,
      'padding_inline' => $this->getPaddingInlinePx($themeName),
      'container_gap' => 0.0,
      'fractions' => [1],
      'slot_index' => 0,
      'collapse_breakpoint' => 0,
      'fullwidth_on' => FALSE,
      'padding_off_on' => FALSE,
      'gap_off_on' => FALSE,
    ];
  }

  /**
   * Gets the effective site width in px.
   *
   * The provider owns the cascade and the rem-to-px conversion; this method
   * only bubbles the cacheability so per-node overrides invalidate `sizes`.
   *
   * @param string $themeName
   *   The theme being rendered, whose width applies.
   * @param \Drupal\Core\Cache\RefinableCacheableDependencyInterface|null $cacheability
   *   Metadata to add the resolved width to, or NULL when the caller does
   *   not cache the result.
   *
   * @return float
   *   The site width in px, or 0.0 when the page is uncapped (full fluid) —
   *   which the calculator reads as "no site-width breakpoint exists".
   */
  private function getEffectiveSiteWidthPx(
    string $themeName,
    ?RefinableCacheableDependencyInterface $cacheability,
  ): float {
    $width = $this->resolvedWidthProvider->getResolvedWidth($themeName);
    $cacheability?->addCacheableDependency($width);

    return $width->toPx();
  }

  /**
   * Gets region inline padding in px.
   *
   * @param string $themeName
   *   The active theme machine name.
   *
   * @return float
   *   The padding inline value in px (one side).
   */
  private function getPaddingInlinePx(string $themeName): float {
    // With auto on, apex_width does not emit --apex-region-padding-inline
    // (ApexWidthHooks::pageAttachments()), so the stored value is not in
    // force; treat it like an unset value.
    if ($this->isSpacingAutoOn('width__region_padding_inline_auto_on', $themeName)) {
      return ApexWidthDefaults::REGION_PADDING_INLINE_VALUE;
    }

    $value = $this->themeSettingsProvider
      ->getSetting('width__region_padding_inline_value', $themeName);
    $unit = $this->themeSettingsProvider
      ->getSetting('width__region_padding_inline_unit', $themeName);

    if ($value === NULL || $value === '') {
      return ApexWidthDefaults::REGION_PADDING_INLINE_VALUE;
    }

    $px = (float) $value;

    return match ((string) $unit) {
      'rem' => $px * FluidScaleCalculatorInterface::ROOT_FONT_SIZE,
      default => $px,
    };
  }

  /**
   * Whether an apex_width "auto" spacing toggle is on.
   *
   * Mirrors ApexWidthHooks::isAutoOn() (TRUE and NULL both mean auto); pinned
   * by SizesRespectsAutoSpacingTest.
   *
   * @param string $settingKey
   *   The auto toggle's settings key.
   * @param string $themeName
   *   The active theme machine name.
   *
   * @return bool
   *   TRUE when auto is on and the stored value is not in force.
   */
  private function isSpacingAutoOn(string $settingKey, string $themeName): bool {
    $value = $this->themeSettingsProvider->getSetting($settingKey, $themeName);

    return $value === TRUE || $value === NULL;
  }

  /**
   * Gets container gap in px.
   *
   * @param string $themeName
   *   The active theme machine name.
   *
   * @return float
   *   The container gap value in px.
   */
  private function getContainerGapPx(string $themeName): float {
    // Same gate as the inline padding above: with auto on, --apex-container-gap
    // is not emitted and the theme's fluid token applies instead.
    if ($this->isSpacingAutoOn('width__container_gap_auto_on', $themeName)) {
      return ApexWidthDefaults::CONTAINER_GAP_VALUE;
    }

    $value = $this->themeSettingsProvider
      ->getSetting('width__container_gap_value', $themeName);
    $unit = $this->themeSettingsProvider
      ->getSetting('width__container_gap_unit', $themeName);

    if ($value === NULL || $value === '') {
      return ApexWidthDefaults::CONTAINER_GAP_VALUE;
    }

    $px = (float) $value;

    return match ((string) $unit) {
      'rem' => $px * FluidScaleCalculatorInterface::ROOT_FONT_SIZE,
      default => $px,
    };
  }

  /**
   * Gets the collapse breakpoint for a container.
   *
   * @param string $container
   *   The container name (top, main, bottom, footer).
   * @param string $themeName
   *   The active theme machine name.
   *
   * @return int
   *   The breakpoint in px, clamped to 320-1400.
   */
  private function getCollapseBreakpoint(string $container, string $themeName): int {
    $value = $this->themeSettingsProvider
      ->getSetting("layout__{$container}_collapse_breakpoint", $themeName);

    if ($value === NULL || $value === '') {
      return self::DEFAULT_BREAKPOINTS[$container] ?? 992;
    }

    // The bounds derive from the parent; the defaults above do not.
    return max(
      SiteBreakpointServiceInterface::MIN_BREAKPOINT,
      min(SiteBreakpointServiceInterface::MAX_BREAKPOINT, (int) $value),
    );
  }

  /**
   * Parses a grid class to an array of fractions.
   *
   * @param string $gridClass
   *   The grid class (e.g., 'apex-grid-2-1', 'apex-grid-3', 'apex-grid-1').
   *
   * @return int[]
   *   Array of fractions (e.g., [2, 1] or [1, 1, 1]).
   */
  private function parseGridClassToFractions(string $gridClass): array {
    // Strip 'apex-grid-' prefix (10 characters).
    $suffix = substr($gridClass, 10);

    if ($suffix === '' || $suffix === '1') {
      return [1];
    }

    // Equal columns: 'apex-grid-3' → [1, 1, 1].
    if (is_numeric($suffix)) {
      return array_fill(0, (int) $suffix, 1);
    }

    // Custom ratios: '2-1-1' → [2, 1, 1].
    return array_map(
      static fn(string $f): int => (int) $f,
      explode('-', $suffix),
    );
  }

  /**
   * Checks whether a region or container renders its inner viewport-wide.
   *
   * The key comes from apex_width, which owns its spelling; a locally built
   * key would read NULL (FALSE) after a rename with nothing to report it.
   *
   * A short name with no key is not an error: regions without a width
   * control (messages, overlays, off-canvas nav) resolve to FALSE.
   *
   * @param string $shortName
   *   A single region's machine name, or a container's name without its
   *   `_container` suffix (top, main, bottom, footer).
   * @param string $themeName
   *   The active theme machine name.
   *
   * @return bool
   *   TRUE if the region is set to full width.
   */
  private function isFullwidth(string $shortName, string $themeName): bool {
    $key = ApexWidthDefaults::fullwidthSettingKeys()[$shortName] ?? NULL;

    if ($key === NULL) {
      return FALSE;
    }

    return (bool) $this->themeSettingsProvider->getSetting($key, $themeName);
  }

  /**
   * Checks if a single region has its side (inline) padding disabled.
   *
   * @param string $region
   *   The region machine name.
   * @param string $themeName
   *   The active theme machine name.
   *
   * @return bool
   *   TRUE if side (inline) padding is disabled for the region.
   */
  private function getSingleRegionPaddingOff(string $region, string $themeName): bool {
    return (bool) ($this->themeSettingsProvider
      ->getSetting("width__{$region}_padding_inline_off_on", $themeName)
      ?? ApexWidthDefaults::paddingOffByDefault($region));
  }

}
