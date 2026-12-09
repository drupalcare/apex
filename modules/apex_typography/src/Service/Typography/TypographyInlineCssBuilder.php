<?php

declare(strict_types=1);

namespace Drupal\apex_typography\Service\Typography;

use Drupal\apex\Service\Breakpoint\BreakpointLadder;
use Drupal\apex\Service\Breakpoint\SiteBreakpointServiceInterface;
use Drupal\apex\Service\FluidScale\FluidScaleCalculatorInterface;
use Drupal\apex\Service\Width\ResolvedWidthProviderInterface;
use Drupal\apex\Traits\ThemeSettingsAccessTrait;
use Drupal\apex_typography\ApexTypographyDefaults;
use Drupal\Core\Extension\ThemeSettingsProvider;

/**
 * Builds typography inline CSS for injection into the page head.
 *
 * Generates CSS custom property declarations and responsive rules for
 * base font size, headings, site name, and page title. Supports both
 * fluid auto mode (delegating to ApexTokenHooks) and manual mode
 * (generating heading variables per breakpoint).
 *
 * @package Drupal\apex_typography\Service\Typography
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class TypographyInlineCssBuilder implements TypographyInlineCssBuilderInterface {

  use ThemeSettingsAccessTrait;

  /**
   * Text steps around the body that manual mode writes per breakpoint.
   *
   * Every step but the body itself (written once, as the owner's size). The
   * heading variables are not written: apex_theme maps h1..h6 onto these
   * steps (apex-typography-base.css), so the page title and site name in
   * auto, which read --apex-text-4xl and -3xl, follow the fixed body too.
   *
   * @var string[]
   */
  private const TEXT_STEPS = ['2xs', 'xs', 'lg', 'xl', '2xl', '3xl', '4xl'];

  /**
   * Constructs TypographyInlineCssBuilder.
   *
   * @param \Drupal\apex_typography\Service\Typography\TypographyCssVariablesBuilderInterface $cssBuilder
   *   The CSS variables builder service.
   * @param \Drupal\apex\Service\Breakpoint\SiteBreakpointServiceInterface $breakpoint
   *   The site breakpoint service.
   * @param \Drupal\apex\Service\FluidScale\FluidScaleCalculatorInterface $calculator
   *   The fluid scale calculator for line-height and manual scale computation.
   * @param \Drupal\Core\Extension\ThemeSettingsProvider $themeSettingsProvider
   *   The theme settings provider.
   * @param \Drupal\apex\Service\Width\ResolvedWidthProviderInterface $resolvedWidthProvider
   *   The parent's resolved site width (the whole node > type > global
   *   cascade, which this service must not re-resolve).
   */
  public function __construct(
    private readonly TypographyCssVariablesBuilderInterface $cssBuilder,
    private readonly SiteBreakpointServiceInterface $breakpoint,
    private readonly FluidScaleCalculatorInterface $calculator,
    private readonly ThemeSettingsProvider $themeSettingsProvider,
    private readonly ResolvedWidthProviderInterface $resolvedWidthProvider,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function buildCss(string $themeName): string {
    $variables = $this->cssBuilder->buildVariablesArray($themeName);

    if (empty($variables)) {
      return '';
    }

    $fluidAutoOn = $this->isAutoOn('typography__fluid_auto_on', $themeName);

    $css = '';

    // Always set font-size and line-height on .apex-page. Auto uses the
    // fluid clamp() token from ApexTokenHooks; manual uses the admin's static
    // value. line-height references the same variable in both modes, times
    // apex_font's x-height adjustment, exactly as apex_theme's body rule does
    // (apex_theme declares the default of 1, so no fallback here).
    if ($fluidAutoOn) {
      $css .= '.apex-page{font-size:var(--apex-text-base);line-height:calc(var(--apex-body-line-height) * var(--apex-font-lh-adjust))}';
    }
    else {
      $globalFontSize = $variables['--apex-typography-global-font-size']
        ?? self::pxToRem(ApexTypographyDefaults::GLOBAL_FONT_SIZE);
      $css .= '.apex-page{--apex-text-base:' . $globalFontSize . ';font-size:var(--apex-text-base);line-height:calc(var(--apex-body-line-height) * var(--apex-font-lh-adjust))}';
      // Text outside the page wrapper follows the setting too. Only the
      // variables go on body: apex_theme's `:where(body)` rule reads them
      // for its font-size and line-height (apex-base.css), so the rule
      // itself is not restated here.
      $css .= 'body{--apex-text-base:' . $globalFontSize . '}';
    }

    // With fluid auto on, ApexTokenHooks owns the scale. The
    // --apex-typography-* names read above are a data carrier only and are
    // not declared on the page; CSS reads the --apex-h*-font-size family
    // mapped by apex_theme's apex-typography-base.css from the steps.
    if (!$fluidAutoOn) {
      $css .= $this->buildManualHeadingCss($themeName);
    }

    // Site name and page title rules are not here: they must be un-layered
    // to beat the theme's un-layered `h1` rule.
    // @see self::buildElementCss()
    return $css;
  }

  /**
   * {@inheritdoc}
   */
  public function buildElementCss(string $themeName): string {
    $variables = $this->cssBuilder->buildVariablesArray($themeName);

    if (empty($variables)) {
      return '';
    }

    return $this->buildSiteNameCss(
      $this->isAutoOn('typography__site_name_auto_on', $themeName),
      $variables,
    ) . $this->buildPageTitleCss(
      $this->isAutoOn('typography__title_auto_on', $themeName),
      $variables,
    );
  }

  /**
   * Builds responsive CSS rules for site name font sizes.
   *
   * @param bool $autoOn
   *   Whether auto mode is enabled for site name.
   * @param array<string, string> $variables
   *   The CSS variables array from the builder.
   *
   * @return string
   *   CSS string with responsive site name rules.
   */
  private function buildSiteNameCss(bool $autoOn, array $variables): string {
    $selector = '.site-branding__name,.site-name';
    $css = '';

    if ($autoOn) {
      $css .= $this->breakpoint->wrapInMinWidthQuery(
        $selector . '{font-size:var(--apex-site-name-lg)}'
      );
      $css .= $this->breakpoint->wrapInMaxWidthQuery(
        $selector . '{font-size:var(--apex-site-name-sm)}'
      );
    }
    else {
      $sm = $variables['--apex-typography-site-name-sm']
        ?? self::pxToRem(ApexTypographyDefaults::SITE_NAME_SM);
      $lg = $variables['--apex-typography-site-name-lg']
        ?? self::pxToRem(ApexTypographyDefaults::SITE_NAME_LG);

      $css .= $this->breakpoint->wrapInMinWidthQuery(
        $selector . '{font-size:' . $lg . '}'
      );
      $css .= $this->breakpoint->wrapInMaxWidthQuery(
        $selector . '{font-size:' . $sm . '}'
      );
    }

    return $css;
  }

  /**
   * Builds responsive CSS rules for page title font sizes.
   *
   * @param bool $autoOn
   *   Whether auto mode is enabled for page title.
   * @param array<string, string> $variables
   *   The CSS variables array from the builder.
   *
   * @return string
   *   CSS string with responsive page title rules.
   */
  private function buildPageTitleCss(bool $autoOn, array $variables): string {
    $selector = 'h1.title-text,.apex-title h1';
    $css = '';

    if ($autoOn) {
      $css .= $this->breakpoint->wrapInMinWidthQuery(
        $selector . '{font-size:var(--apex-title-lg)}'
      );
      $css .= $this->breakpoint->wrapInMaxWidthQuery(
        $selector . '{font-size:var(--apex-title-sm)}'
      );
    }
    else {
      $sm = $variables['--apex-typography-title-sm']
        ?? self::pxToRem(ApexTypographyDefaults::TITLE_SM);
      $lg = $variables['--apex-typography-title-lg']
        ?? self::pxToRem(ApexTypographyDefaults::TITLE_LG);

      $css .= $this->breakpoint->wrapInMinWidthQuery(
        $selector . '{font-size:' . $lg . '}'
      );
      $css .= $this->breakpoint->wrapInMaxWidthQuery(
        $selector . '{font-size:' . $sm . '}'
      );
    }

    return $css;
  }

  /**
   * Builds manual mode CSS for the type scale at each breakpoint.
   *
   * Computes the text steps, the heading margin and the body line height
   * from the base font size and line height via FluidScaleCalculator. A
   * saved line height is the body's; otherwise the typographic curve's value
   * for the owner's body size. Heading sizes and line heights are derived by
   * apex-typography-base.css from those values. Variables are scoped to
   * .apex-page, per breakpoint; the body line height and the text steps are
   * also written on body (see buildBreakpointRules()).
   *
   * @param string $themeName
   *   The active theme machine name.
   *
   * @return string
   *   CSS string with .apex-page variable declarations per breakpoint.
   */
  private function buildManualHeadingCss(string $themeName): string {
    $basePx = $this->getFloatSetting('typography__base_size_value', $themeName);
    $baseUnit = $this->getStringSetting('typography__base_size_unit', $themeName);

    // Convert rem to px if needed.
    if ($basePx !== NULL && $baseUnit === 'rem') {
      $basePx *= FluidScaleCalculatorInterface::ROOT_FONT_SIZE;
    }

    $basePx = $basePx ?? ApexTypographyDefaults::GLOBAL_FONT_SIZE;

    // Get max viewport from the resolved site width.
    $maxViewport = $this->getSiteWidthPx($themeName);

    // NULL means use computed values. Neither this nor $basePx is clamped
    // here: FluidScaleCalculator owns the bounds.
    $baseLineHeight = $this->getFloatSetting('typography__line_height', $themeName);

    // Compute heading values at each breakpoint.
    $scale = $this->calculator->buildManualTypeScale(
      $basePx,
      BreakpointLadder::PX,
      maxViewport: $maxViewport,
      baseLineHeight: $baseLineHeight,
    );

    $css = '';

    // Mobile-first (base) declarations.
    if (isset($scale['base'])) {
      $css .= $this->buildBreakpointRules($scale['base']);
    }

    // Breakpoint-specific overrides via min-width media queries.
    foreach (BreakpointLadder::PX as $bp) {
      $key = (string) (int) $bp;
      if (!isset($scale[$key])) {
        continue;
      }
      $remBp = round($bp / FluidScaleCalculatorInterface::ROOT_FONT_SIZE, 4);
      $css .= '@media(min-width:' . $remBp . 'rem){'
        . $this->buildBreakpointRules($scale[$key])
        . '}';
    }

    return $css;
  }

  /**
   * Builds the rules for one breakpoint of the manual scale.
   *
   * The whole scale goes on .apex-page. The text steps beside the body and
   * the body line height also go on body, so small, large and body text
   * outside the page wrapper follow the setting.
   *
   * @param array<string, string|float> $data
   *   Heading data from FluidScaleCalculator::buildManualTypeScale().
   *
   * @return string
   *   The .apex-page rule, then the body rule when it has declarations.
   */
  private function buildBreakpointRules(array $data): string {
    $css = '.apex-page{' . $this->buildHeadingVarDeclarations($data) . '}';

    $body = $this->buildTextStepDeclarations($data);
    if (isset($data['body_lh'])) {
      $body[] = '--apex-body-line-height:' . $data['body_lh'];
    }
    if ($body !== []) {
      $css .= 'body{' . implode(';', $body) . '}';
    }

    return $css;
  }

  /**
   * Builds the declarations for the text steps beside the body.
   *
   * @param array<string, string|float> $data
   *   Heading data from FluidScaleCalculator::buildManualTypeScale().
   *
   * @return list<string>
   *   One `--apex-text-<step>:<size>` declaration per step present.
   */
  private function buildTextStepDeclarations(array $data): array {
    $parts = [];
    foreach (self::TEXT_STEPS as $step) {
      if (isset($data[$step . '_size'])) {
        $parts[] = '--apex-text-' . $step . ':' . $data[$step . '_size'];
      }
    }
    return $parts;
  }

  /**
   * Builds CSS variable declarations for a single breakpoint's scale data.
   *
   * @param array<string, string|float> $data
   *   Scale data from FluidScaleCalculator::buildManualTypeScale().
   *
   * @return string
   *   Semicolon-separated CSS declarations (no outer braces).
   */
  private function buildHeadingVarDeclarations(array $data): string {
    $parts = [];

    if (isset($data['h_margin'])) {
      $parts[] = '--apex-heading-margin:' . $data['h_margin'];
    }

    // The text steps around the body, so small text, large text and the
    // headings mapped onto the steps follow the owner's base instead of the
    // :root defaults in apex-tokens.css.
    $parts = array_merge($parts, $this->buildTextStepDeclarations($data));

    // Body line-height computed from the body size at this breakpoint.
    if (isset($data['body_lh'])) {
      $parts[] = '--apex-body-line-height:' . $data['body_lh'];
    }

    return implode(';', $parts);
  }

  /**
   * The ceiling the manual heading scale interpolates up to, in pixels.
   *
   * Uses the whole width cascade from the parent's provider. An uncapped page
   * (site width 0) falls back to the calculator's own ceiling.
   *
   * @param string $themeName
   *   The theme being rendered, whose width the scale is built against.
   *
   * @return float
   *   The max viewport in pixels.
   */
  private function getSiteWidthPx(string $themeName): float {
    $width = $this->resolvedWidthProvider->getResolvedWidth($themeName);

    return $width->isUncapped()
      ? (float) FluidScaleCalculatorInterface::MAX_VIEWPORT
      : $width->toPx();
  }

  /**
   * Checks if auto mode is enabled for a typography setting.
   *
   * Auto is ON by default when the setting hasn't been saved yet (NULL)
   * or is explicitly TRUE. Auto is OFF when the setting is FALSE.
   *
   * @param string $settingKey
   *   The auto_on setting key.
   * @param string $themeName
   *   The theme machine name.
   *
   * @return bool
   *   TRUE if auto mode is on, FALSE if manual override.
   */
  private function isAutoOn(string $settingKey, string $themeName): bool {
    $value = $this->themeSettingsProvider->getSetting($settingKey, $themeName);
    return $value === TRUE || $value === NULL;
  }

  /**
   * Converts a pixel default constant to a rem-unit string.
   *
   * Derives the `??` fallbacks from ApexTypographyDefaults so they cannot
   * drift; the variables builder always populates every key.
   *
   * @param float $px
   *   The pixel value from ApexTypographyDefaults.
   *
   * @return string
   *   The value expressed in rem (e.g. "1.5rem").
   */
  private static function pxToRem(float $px): string {
    return ($px / ApexTypographyDefaults::BASE_FONT_SIZE) . 'rem';
  }

}
