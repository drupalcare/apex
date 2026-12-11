<?php

declare(strict_types=1);

namespace Drupal\apex_layout\Service\Layout;

use Drupal\apex\Service\FluidScale\FluidScaleCalculatorInterface;
use Drupal\apex\Service\Width\ResolvedWidth;
use Drupal\apex\Service\Width\ResolvedWidthProviderInterface;
use Drupal\Core\Extension\ThemeSettingsProvider;

/**
 * Generates dynamic CSS for APEX layout breakpoints and responsive rules.
 *
 * Produces per-region collapse media queries, mobile layout order rules,
 * and header responsive CSS. All output is minified for inline injection.
 *
 * Collapse is emitted as viewport @media, not @container: every rule targets
 * .apex-*__inner, which is the element carrying the apex-container query
 * context, and an element cannot query the container it is. The capped inner
 * is min(100%, site-width), so a viewport threshold matches the container
 * threshold whenever the resolved width is the larger of the two.
 *
 * When the resolved site width is the smaller, no viewport can satisfy the
 * threshold, so the region is permanently collapsed: the grid-activation block
 * is omitted and the collapsed rules are emitted with no query.
 *
 * Known carve-out: `.page-node-type-pb-content .apex-main__inner` drops the
 * site-width cap in apex-layout.css, so a permanently-collapsed main is
 * stricter than the geometry requires there. Accepted: those pages are
 * full-bleed single-column by design.
 *
 * @see docs/planning/RESOLVED-SITE-WIDTH-CONTRACT.md
 *
 * @package Drupal\apex_layout\Service\Layout
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class LayoutCssGenerator implements LayoutCssGeneratorInterface {

  /**
   * Base font size for px-to-rem conversion.
   *
   * Derived: FluidScaleCalculatorInterface owns px-per-rem.
   */
  private const BASE_FONT_SIZE = FluidScaleCalculatorInterface::ROOT_FONT_SIZE;

  /**
   * Offset for max-width to avoid overlap with min-width (0.02px in rem).
   */
  private const MAX_WIDTH_OFFSET = 0.00125;

  /**
   * Where the collapse-order grid starts: below it every region stacks.
   */
  private const COLLAPSE_ORDER_FLOOR = '36rem';

  /**
   * The `apex_style` setting this generator reacts to.
   *
   * A constant so a drift test can reach it
   * (`HeaderLayoutSettingKeyDriftTest`); `apex_style` is not a declared
   * dependency (see `ApexStyleHooks.php:246-249`).
   */
  private const HEADER_LAYOUT_SETTING = 'style__header_layout';

  /**
   * The two header presets that need a responsive stacking rule.
   *
   * Values of the setting above; `apex_style` owns their spelling in its
   * schema's `Choice` list.
   */
  private const RESPONSIVE_HEADER_LAYOUTS = ['default-center', 'default-stacked'];

  /**
   * Legacy value aliases.
   *
   * Mirrors `StylePreprocessor::normalizeHeaderLayout()`; the modules are not
   * coupled, so a drift test asserts they agree.
   */
  private const HEADER_LAYOUT_ALIASES = ['end' => 'flipped'];

  /**
   * The theme setting that lifts the site-width cap off a region's inner.
   *
   * A full-width region's inner is viewport-wide, so its collapse stays purely
   * viewport-driven. Containers and header spell the key differently, hence a
   * map; apex_responsive_image's LayoutContextResolver reads the same keys.
   *
   * @var array<string, string>
   */
  private const FULLWIDTH_SETTINGS = [
    'header' => 'width__header_fullwidth_on',
    'top' => 'width__top_container_fullwidth_on',
    'main' => 'width__main_container_fullwidth_on',
    'bottom' => 'width__bottom_container_fullwidth_on',
    'footer' => 'width__footer_container_fullwidth_on',
  ];

  /**
   * Constructs a LayoutCssGenerator.
   *
   * @param \Drupal\Core\Extension\ThemeSettingsProvider $themeSettingsProvider
   *   The theme settings provider.
   * @param \Drupal\apex\Service\Width\ResolvedWidthProviderInterface $resolvedWidthProvider
   *   The resolved site width for the page being rendered. The parent
   *   contract, never apex_width directly: uninstall the sub-module and this
   *   keeps working on the global width.
   */
  public function __construct(
    private readonly ThemeSettingsProvider $themeSettingsProvider,
    private readonly ResolvedWidthProviderInterface $resolvedWidthProvider,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function buildCollapseCss(string $themeName): string {
    $css = '';
    $regions = ['top', 'main', 'bottom', 'footer'];
    $width = $this->resolvedWidthProvider->getResolvedWidth($themeName);

    foreach ($regions as $region) {
      $px = $this->getRegionBreakpoint($region, $themeName);
      $collapsed = $this->isAlwaysCollapsed($width, $region, $px, $themeName);

      // Grid activation (min-width). Skipped when the site width can never
      // reach the threshold: the mobile-first single column is the collapse.
      if (!$collapsed) {
        $css .= '@media(min-width:' . $this->pxToRem($px) . '){'
          . $this->buildGridActivationCss($region)
          . '}';
      }

      // Collapse order: a 2+1 (three regions) or 2x2 (bottom's four) grid
      // from the tablet floor up to this region's own breakpoint, so the
      // owner's chosen split shows everywhere above it. It used to be a
      // static 36rem-87.5rem style sheet that predated the per-region
      // breakpoint and hid the split on 992-1400px screens. Main is
      // excluded: Mobile Layout Order and Sidebar Collapse own its narrow
      // layout.
      if ($region !== 'main' && $this->isCollapseOrderOn($themeName)) {
        $query = '@media(min-width:' . self::COLLAPSE_ORDER_FLOOR . ')'
          . ($collapsed ? '' : ' and (max-width:' . $this->pxToMaxRem($px) . ')');
        $css .= $query . '{' . $this->buildCollapseOrderCss($region) . '}';
      }

      // Mobile layout order: only for main region.
      if ($region === 'main') {
        $orderSetting = $this->themeSettingsProvider
          ->getSetting('layout__mobile_order', $themeName);
        $mobileOrder = (string) ($orderSetting ?? '');
        $defaultOrder = LayoutOptionsProviderInterface::DEFAULT_MOBILE_ORDER;
        if ($mobileOrder !== '' && $mobileOrder !== $defaultOrder) {
          $rules = $this->buildMobileOrderCss();
          $css .= $collapsed
            ? $rules
            : '@media(max-width:' . $this->pxToMaxRem($px) . '){'
              . $rules . '}';
        }
      }
    }

    return $css;
  }

  /**
   * Whether the collapse-order modification is switched on.
   *
   * @param string $themeName
   *   The theme machine name.
   *
   * @return bool
   *   TRUE when `layout__collapse_on` is set.
   */
  private function isCollapseOrderOn(string $themeName): bool {
    return (bool) $this->themeSettingsProvider
      ->getSetting('layout__collapse_on', $themeName);
  }

  /**
   * Builds one region's collapse-order grid.
   *
   * Three active regions become two columns over one full-width row; the
   * bottom container's four become 2x2. The page class keeps the specificity
   * the static style sheet had, so it outranks the base .apex-grid rule.
   *
   * @param string $region
   *   The container region: top, bottom or footer.
   *
   * @return string
   *   The CSS rules, without a media query.
   */
  private function buildCollapseOrderCss(string $region): string {
    $page = '#apex-page.apex-layout__collapse-order ';
    $inner = '.apex-' . $region . '__inner';
    $css = $page . '.apex-active-3 ' . $inner . '{'
      . 'display:grid;grid-template-columns:1fr 1fr;grid-template-rows:auto auto;'
      . 'grid-template-areas:"col1 col2" "col3 col3";min-inline-size:0'
      . '}'
      . $page . '.apex-active-3 ' . $inner . '>div:nth-child(1){grid-area:col1}'
      . $page . '.apex-active-3 ' . $inner . '>div:nth-child(2){grid-area:col2}'
      . $page . '.apex-active-3 ' . $inner . '>div:nth-child(3){grid-area:col3}';
    if ($region === 'bottom') {
      $css .= $page . '.apex-active-4 ' . $inner . '{'
        . 'grid-auto-flow:row;grid-template-columns:1fr 1fr'
        . '}'
        . $page . '.apex-active-4 ' . $inner . '>*{min-inline-size:0}';
    }
    return $css;
  }

  /**
   * Builds the multi-column rules that apply above a region's breakpoint.
   *
   * @param string $region
   *   The region name (top, main, bottom, footer).
   *
   * @return string
   *   The grid activation rules, without any query around them.
   */
  private function buildGridActivationCss(string $region): string {
    // Multi-column grid template from --apex-grid-dynamic inline variable.
    $css = '.apex-' . $region . '__inner.apex-grid{'
      . 'grid-template-columns:var(--apex-grid-dynamic,1fr)'
      . '}'
      // Single-column explicit row flow.
      . '.apex-' . $region . '__inner.apex-grid-1{'
      . 'grid-auto-flow:row;grid-template-rows:1fr'
      . '}'
      // Region stretch for equal-height backgrounds.
      . '.apex-' . $region . ' .apex-region{'
      . 'display:flex;flex-direction:column;block-size:100%'
      . '}'
      . '.apex-' . $region . ' .apex-region__inner{'
      . 'flex:1 1 auto;display:flex;flex-direction:column;block-size:100%'
      . '}';

    // Main-only: sidebar controls padding (skipped when the scroll-toggle
    // repositions the bar).
    if ($region === 'main') {
      $css .= '.apex-main__inner.apex-sidebar--has-controls{'
        . 'padding-block-start:var(--apex-px48)'
        . '}'
        . '.apex-main__inner.apex-sidebar--has-controls:has(.apex-sidebar__toggle-bar--scroll){'
        . 'padding-block-start:0'
        . '}';
    }

    return $css;
  }

  /**
   * Whether a region can never reach its collapse threshold.
   *
   * The region's inner is exactly min(100%, site-width), so a resolved width
   * below the threshold means no viewport satisfies it and the collapsed
   * layout applies unconditionally. Two cases opt out: an uncapped site width
   * (0 = full fluid), and a region whose inner drops the cap because it is
   * full width — both leave the inner viewport-wide.
   *
   * @param \Drupal\apex\Service\Width\ResolvedWidth $width
   *   The site width in force for this page.
   * @param string $region
   *   The region name (header, top, main, bottom, footer).
   * @param int $thresholdPx
   *   The region's collapse breakpoint in px.
   * @param string $themeName
   *   The active theme machine name.
   *
   * @return bool
   *   TRUE when the collapsed layout should be emitted with no query.
   */
  private function isAlwaysCollapsed(
    ResolvedWidth $width,
    string $region,
    int $thresholdPx,
    string $themeName,
  ): bool {
    if ($width->isUncapped()) {
      return FALSE;
    }

    $fullwidthKey = self::FULLWIDTH_SETTINGS[$region] ?? NULL;
    if ($fullwidthKey === NULL) {
      return FALSE;
    }
    $fullwidth = $this->themeSettingsProvider
      ->getSetting($fullwidthKey, $themeName);
    if ((bool) $fullwidth) {
      return FALSE;
    }

    return $width->toPx() < (float) $thresholdPx;
  }

  /**
   * {@inheritdoc}
   */
  public function buildHeaderResponsiveCss(string $themeName): string {
    $layoutSetting = $this->themeSettingsProvider
      ->getSetting(self::HEADER_LAYOUT_SETTING, $themeName);
    $headerLayout = (string) ($layoutSetting ?? 'default');

    // Normalize legacy aliases the same way apex_style's own normalizer does.
    $headerLayout = self::HEADER_LAYOUT_ALIASES[$headerLayout] ?? $headerLayout;

    if (!in_array($headerLayout, self::RESPONSIVE_HEADER_LAYOUTS, TRUE)) {
      return '';
    }

    $px = $this->getRegionBreakpoint('header', $themeName);
    $width = $this->resolvedWidthProvider->getResolvedWidth($themeName);
    $collapsed = $this->isAlwaysCollapsed($width, 'header', $px, $themeName);

    // Default + Center layout.
    $css = '.apex-header__inner.apex-header--layout-default-center{'
      . 'justify-content:flex-end'
      . '}'
      . '.apex-header__inner.apex-header--layout-default-center>section.block-system-branding-block{'
      . 'order:2;flex-basis:100%;inline-size:100%;display:flex;justify-content:center;align-items:center;min-inline-size:0'
      . '}'
      . '.apex-header__inner.apex-header--layout-default-center>section.block-system-branding-block+*:not(.apex-header__utilities){'
      . 'margin-inline-start:0'
      . '}'
      . '.apex-header__inner.apex-header--layout-default-center>*:not(section.block-system-branding-block):not(.apex-header__utilities){'
      . 'order:1'
      . '}'
      . '.apex-header__inner.apex-header--layout-default-center>.apex-header__utilities{'
      . 'order:1'
      . '}';

    // Default + Stacked layout.
    $css .= '.apex-header__inner.apex-header--layout-default-stacked{'
      . 'justify-content:flex-end'
      . '}'
      . '.apex-header__inner.apex-header--layout-default-stacked>section.block-system-branding-block{'
      . 'order:2;flex-basis:100%;inline-size:100%;display:flex;justify-content:center;align-items:center;min-inline-size:0'
      . '}'
      . '.apex-header__inner.apex-header--layout-default-stacked>section.block-system-branding-block+*:not(.apex-header__utilities){'
      . 'margin-inline-start:0'
      . '}'
      . '.apex-header__inner.apex-header--layout-default-stacked>*:not(section.block-system-branding-block):not(.apex-header__utilities){'
      . 'order:1'
      . '}'
      . '.apex-header__inner.apex-header--layout-default-stacked>.apex-header__utilities{'
      . 'order:1'
      . '}'
      . '.apex-header__inner.apex-header--layout-default-stacked section.block-system-branding-block .apex-branding__wrapper{'
      . 'flex-direction:column;align-items:center;text-align:center'
      . '}'
      . '.apex-header__inner.apex-header--layout-default-stacked section.block-system-branding-block .apex-branding__wrapper .branding-second{'
      . 'flex-direction:column;align-items:center'
      . '}'
      . '.apex-header__inner.apex-header--layout-default-stacked section.block-system-branding-block .apex-branding__wrapper .site-slogan{'
      . 'padding-inline-start:0'
      . '}';

    // A header inner narrower than its own breakpoint is stacked on every
    // viewport, so the query would only ever hide the rules from wide screens.
    return $collapsed
      ? $css
      : '@media(max-width:' . $this->pxToMaxRem($px) . '){' . $css . '}';
  }

  /**
   * {@inheritdoc}
   */
  public function getRegionBreakpoint(string $region, string $themeName): int {
    $key = 'layout__' . $region . '_collapse_breakpoint';
    $value = $this->themeSettingsProvider->getSetting($key, $themeName);

    if ($value === NULL || $value === '') {
      return self::DEFAULT_BREAKPOINTS[$region] ?? self::DEFAULT_BREAKPOINT;
    }

    return $this->clampBreakpoint((int) $value);
  }

  /**
   * Builds mobile layout order CSS for the main region.
   *
   * Below the main breakpoint, sidebar and content slots are reordered
   * using CSS grid-template-areas.
   *
   * Braces must stay balanced: the injector wraps the whole string in
   * `@layer apex.layout{ ... }`, and a surplus `}` would close the layer early.
   * LayoutRenderTest asserts the balance.
   *
   * @return string
   *   The mobile order CSS rules, without any query around them.
   */
  private function buildMobileOrderCss(): string {
    // Assign grid areas to slots (mobile only).
    return '.apex-main__inner .apex-main__slot--sidebar-1{grid-area:first}'
      . '.apex-main__inner .apex-main__slot--content{grid-area:main}'
      . '.apex-main__inner .apex-main__slot--sidebar-2{grid-area:second}'
      // Main Content First, then Left and Right Sidebars.
      . '.apex-main__inner.main-left-right{'
      . 'grid-template-columns:1fr;grid-template-areas:"main" "first" "second"'
      . '}'
      // Main Content First, then Right and Left Sidebars.
      . '.apex-main__inner.main-right-left{'
      . 'grid-template-columns:1fr;grid-template-areas:"main" "second" "first"'
      . '}'
      // Left Sidebar First, then Right Sidebar and Main Content.
      . '.apex-main__inner.left-right-main{'
      . 'grid-template-columns:1fr;grid-template-areas:"first" "second" "main"'
      . '}'
      // Right Sidebar First, then Left Sidebar and Main Content.
      . '.apex-main__inner.right-left-main{'
      . 'grid-template-columns:1fr;grid-template-areas:"second" "first" "main"'
      . '}';
  }

  /**
   * Clamps a breakpoint value to the valid range.
   *
   * @param int $px
   *   The pixel value.
   *
   * @return int
   *   The clamped value (320-1400).
   */
  private function clampBreakpoint(int $px): int {
    return max(self::MIN_BREAKPOINT, min(self::MAX_BREAKPOINT, $px));
  }

  /**
   * Converts pixels to rem for min-width media queries.
   *
   * @param int $px
   *   The pixel value.
   *
   * @return string
   *   The rem value (e.g., '62rem').
   */
  private function pxToRem(int $px): string {
    $rem = $px / self::BASE_FONT_SIZE;
    return rtrim(rtrim(number_format($rem, 5), '0'), '.') . 'rem';
  }

  /**
   * Converts pixels to rem for max-width media queries (with offset).
   *
   * @param int $px
   *   The pixel value.
   *
   * @return string
   *   The rem value with offset (e.g., '61.99875rem').
   */
  private function pxToMaxRem(int $px): string {
    $rem = ($px / self::BASE_FONT_SIZE) - self::MAX_WIDTH_OFFSET;
    return rtrim(rtrim(number_format($rem, 5), '0'), '.') . 'rem';
  }

}
