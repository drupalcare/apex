<?php

declare(strict_types=1);

namespace Drupal\apex_share\Service\Share;

use Drupal\apex\Service\Breakpoint\SiteBreakpointServiceInterface;
use Drupal\apex_share\ApexShareDefaults;
use Drupal\Core\Extension\ThemeSettingsProvider;

/**
 * Builds the CSS a fixed-position share bar needs from the page around it.
 *
 * Two things a `position: fixed` bar cannot express from inside itself:
 *
 * - **The page margin.** A bottom bar overlaps whatever the page ends
 *   with, so `.apex-page` needs padding-block-end the height of the bar.
 * - **The mobile breakpoint.** Float positions collapse to a horizontal
 *   bottom bar below a builder-configured pixel width. The width is an
 *   integer setting and `@media` cannot read a custom property, so the
 *   rule has to be generated per response rather than shipped in a file.
 *
 * ShareRenderer attaches this with the bar, not from
 * `hook_page_attachments()`: only the render path knows whether a bar is on
 * the page, so the CSS and the bar arrive together or not at all.
 *
 * Emitting it once per bar is safe: ApexInlineCssInjector keys the html_head
 * entry and core's processHtmlHead() collapses same-key entries.
 *
 * @package Drupal\apex_share\Service\Share
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ShareFixedLayoutCss implements ShareFixedLayoutCssInterface {

  /**
   * Bar margin for small share buttons.
   */
  private const BAR_MARGIN_SMALL = '5.25rem';

  /**
   * Bar margin for medium (default) share buttons.
   */
  private const BAR_MARGIN_MEDIUM = '5.5rem';

  /**
   * Bar margin for large share buttons.
   */
  private const BAR_MARGIN_LARGE = '7rem';

  public function __construct(
    private readonly ThemeSettingsProvider $themeSettingsProvider,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function buildCss(
    string $themeName,
    string $position,
    bool $scrollToggle,
  ): string {
    $isFloat = in_array($position, ['float_left', 'float_right'], TRUE);
    $isBottomBar = $position === 'bottom_bar';

    if (!$isFloat && !$isBottomBar) {
      return '';
    }

    $barMargin = $this->getBarMargin($themeName);

    // Bottom bar: add page margin only when bar is always visible.
    if ($isBottomBar) {
      return $scrollToggle
        ? ''
        : '.apex-page{padding-block-end:' . $barMargin . '}';
    }

    $breakpointOn = (bool) ($this->setting('share__float_breakpoint_on', $themeName) ?? ApexShareDefaults::FLOAT_BREAKPOINT_ON);

    if (!$breakpointOn) {
      return '';
    }

    $breakpoint = (int) ($this->setting('share__float_breakpoint_value', $themeName) ?? ApexShareDefaults::FLOAT_BREAKPOINT_VALUE);

    // Render-side clamp to the parent's bounds (the form reads the schema).
    if (
      $breakpoint < SiteBreakpointServiceInterface::MIN_BREAKPOINT
      || $breakpoint > SiteBreakpointServiceInterface::MAX_BREAKPOINT
    ) {
      $breakpoint = ApexShareDefaults::FLOAT_BREAKPOINT_VALUE;
    }

    // Float to bottom-bar layout below the breakpoint; the doubled class
    // selectors outrank the static float CSS.
    return '@media (max-width: ' . $breakpoint . 'px) {'
      . '.apex-share.apex-share--position-float-left,'
      . '.apex-share.apex-share--position-float-right{'
      . 'position:fixed;'
      . 'inset-block-start:auto;'
      . 'inset-inline-start:auto;'
      . 'inset-inline-end:auto;'
      . 'inset-inline:0;'
      . 'inset-block-end:0;'
      . 'transform:none;'
      . 'border-radius:0;'
      . 'padding:var(--apex-space-2xs) var(--apex-space-xs);'
      . 'box-shadow:var(--apex-shadow-sm)'
      . '}'
      . '.apex-share.apex-share--position-float-left .apex-share__list,'
      . '.apex-share.apex-share--position-float-right .apex-share__list{'
      . 'flex-direction:row;'
      . 'flex-wrap:wrap;'
      . 'justify-content:center;'
      . 'gap:var(--apex-share-gap, var(--apex-space-xs))'
      . '}'
      . '.apex-share.apex-share--position-float-left .apex-share__list li,'
      . '.apex-share.apex-share--position-float-right .apex-share__list li{'
      . 'inline-size:auto;'
      . 'justify-content:center'
      . '}'
      . '.apex-share.apex-share--position-float-right .apex-share__item a,'
      . '.apex-share.apex-share--position-float-right .apex-share__item button{'
      . 'flex-direction:row'
      . '}'
      . '.apex-share.apex-share--position-float-left.apex-share--scroll-hidden,'
      . '.apex-share.apex-share--position-float-right.apex-share--scroll-hidden{'
      . 'transform:translateY(100%)'
      . '}'
      . '.apex-share.apex-share--position-float-left.apex-share--entrance-slide.apex-share--entered,'
      . '.apex-share.apex-share--position-float-right.apex-share--entrance-slide.apex-share--entered{'
      . 'transform:none'
      . '}'
      . '.apex-share.apex-share--position-float-left.apex-share--entrance-slide.apex-share--entered.apex-share--scroll-hidden,'
      . '.apex-share.apex-share--position-float-right.apex-share--entrance-slide.apex-share--entered.apex-share--scroll-hidden{'
      . 'transform:translateY(100%)'
      . '}'
      . '.apex-share .apex-share__item.apex-share__item--more{display:none}'
      . '.apex-share .apex-share__item.apex-share__item--overflow{display:flex}'
      . ($scrollToggle ? '' : '.apex-page{padding-block-end:' . $barMargin . '}')
      . '}';
  }

  /**
   * Calculates the page margin needed to prevent the bottom bar overlap.
   *
   * Formula: max(icon_size + 2×link_padding, min_target) + 2×nav_padding
   * + 1.5rem buffer. Pre-calculated per size to avoid CSS calc() complexity.
   *
   * - small:  max(1.875+0.5, 2.75)=2.75 + 1 + 1.5 = 5.25rem
   * - medium: max(2.5+0.5, 2.75)=3 + 1 + 1.5 = 5.5rem
   * - large:  max(4+0.5, 2.75)=4.5 + 1 + 1.5 = 7rem
   *
   * @param string $themeName
   *   The active theme name.
   *
   * @return string
   *   The margin value in rem units.
   */
  private function getBarMargin(string $themeName): string {
    $size = (string) ($this->setting('share__size', $themeName) ?? ApexShareDefaults::SIZE);

    return match ($size) {
      'small' => self::BAR_MARGIN_SMALL,
      'large' => self::BAR_MARGIN_LARGE,
      default => self::BAR_MARGIN_MEDIUM,
    };
  }

  /**
   * Reads a theme setting for the given theme.
   *
   * @param string $key
   *   The theme-settings key.
   * @param string $themeName
   *   The theme machine name.
   *
   * @return mixed
   *   The stored setting value, or NULL when unset.
   */
  private function setting(string $key, string $themeName): mixed {
    return $this->themeSettingsProvider->getSetting($key, $themeName);
  }

}
