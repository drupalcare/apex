<?php

declare(strict_types=1);

namespace Drupal\apex\Hook;

use Drupal\apex\Service\FluidScale\FluidScaleCalculatorInterface;
use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex\Service\Css\ApexInlineCssInjectorInterface;
use Drupal\apex\Service\Width\ResolvedWidth;
use Drupal\apex\Service\Width\ResolvedWidthProviderInterface;
use Drupal\apex\Traits\ThemeSettingsAccessTrait;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Hook\Attribute\Hook;

/**
 * Hook implementations for APEX fluid design token injection.
 *
 * Recalculates the fluid token scale from the admin's base font size and
 * injects the override CSS via a <style> tag in <head>.
 *
 * Overrides are scoped to .apex-page rather than :root so they do not bleed
 * into elements outside the theme wrapper (e.g., the admin toolbar). Static
 * defaults in apex-tokens.css stay on :root as the baseline.
 *
 * The exception is BODY_TOKENS: when the owner changed the scale, the body
 * size and the steps beside it are also written on body, so reading text
 * outside the page wrapper follows the setting. Admin chrome mostly keeps
 * its own sizes, for two different reasons. Core's toolbar sets font-size and
 * line-height on `#toolbar-administration` (toolbar.module.css). Navigation
 * does NOT block inheritance: its reset is `all: revert` on the descendants
 * of `[data-drupal-admin-styles]` (admin-reset-styles.css), and reverting an
 * inherited property with no user-agent value inherits from body. What keeps
 * its text fixed is that each text component sets its own font-size and
 * line-height from `--admin-toolbar-*` rem tokens (toolbar-button.css,
 * toolbar-menu.css, badge.css, ...). Navigation text without such a rule
 * (e.g. `.toolbar-title--xs` sets font-size only) inherits body's values.
 * No core CSS reads an --apex-* property.
 *
 * The heading variables (--apex-h1-font-size etc.) are not written here:
 * apex_theme maps them onto the type scale steps in apex-typography-base.css,
 * in both modes, so writing the steps is enough. Only the heading margin is
 * written, in auto, from the space scale.
 *
 * Auto toggles:
 * - typography__fluid_auto_on: the whole fluid type/space scale.
 * - typography__site_name_auto_on: site name follows the type scale when ON;
 *   apex_typography sizes it when OFF.
 * - typography__title_auto_on: same for the page title.
 *
 * Shadow geometry is recalculated whenever the site width differs from the
 * 1400px default, independent of the auto toggle.
 *
 * The resolved site width (node > type > global cascade, from
 * ResolvedWidthProviderInterface) is the max viewport for all calculations.
 *
 * @see \Drupal\apex\Service\Width\ResolvedWidthProviderInterface
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ApexTokenHooks {

  use ThemeSettingsAccessTrait;

  /**
   * The default base font size in pixels.
   *
   * When the admin's base matches this, no override CSS is needed.
   */
  private const DEFAULT_BASE = 16.0;

  /**
   * Text steps written on body as well as .apex-page, when written at all.
   *
   * They are in the override only when the owner changed the base or width
   * (the :root defaults in apex-tokens.css equal the scale at the default,
   * pinned by TypeScaleTokenDefaultsDriftTest). The heading steps are here
   * too: apex_theme maps the heading variables on body as well as
   * .apex-page, so a heading outside the page wrapper reads the same scale.
   * The body line height is not written in auto at all (see
   * buildUnifiedHeadingVars()).
   *
   * @var list<string>
   */
  private const BODY_TOKENS = [
    '--apex-text-base',
    '--apex-text-xs',
    '--apex-text-2xs',
    '--apex-text-lg',
    '--apex-text-xl',
    '--apex-text-2xl',
    '--apex-text-3xl',
    '--apex-text-4xl',
  ];

  /**
   * The default max viewport width in pixels.
   *
   * Matches the static defaults in apex-tokens.css. When the admin's
   * site width matches this, no regeneration is needed (assuming base
   * also matches).
   */
  private const DEFAULT_MAX_VIEWPORT = 1400.0;

  /**
   * The default min viewport width in pixels.
   *
   * Matches FluidScaleCalculatorInterface::MIN_VIEWPORT. Used as the
   * lower bound for fluid shadow geometry calculations.
   */
  private const DEFAULT_MIN_VIEWPORT = 320.0;

  /**
   * Shadow geometry definitions for fluid scaling.
   *
   * Maps private CSS custom property names to their min/max pixel values.
   * These scale between 320px and the admin's site width using clamp().
   * Only lg and xl shadows use fluid geometry — sm, md, inner are static.
   *
   * @var array<string, array{min: float, max: float}>
   */
  private const SHADOW_GEOMETRY = [
    '--apex-shadow-lg-y' => ['min' => 6.0, 'max' => 10.0],
    '--apex-shadow-lg-blur' => ['min' => 10.0, 'max' => 15.0],
    '--apex-shadow-xl-y' => ['min' => 12.0, 'max' => 20.0],
    '--apex-shadow-xl-blur' => ['min' => 15.0, 'max' => 25.0],
  ];

  /**
   * Constructs ApexTokenHooks.
   *
   * @param \Drupal\apex\Service\FluidScale\FluidScaleCalculatorInterface $calculator
   *   The fluid scale calculator service.
   * @param \Drupal\apex\Service\ThemeDetectionServiceInterface $themeDetection
   *   The theme detection service.
   * @param \Drupal\apex\Service\Css\ApexInlineCssInjectorInterface $inlineCssInjector
   *   The inline CSS injector service.
   * @param \Drupal\apex\Service\Width\ResolvedWidthProviderInterface $resolvedWidthProvider
   *   The resolved site width (owner of the node > type > global cascade).
   */
  public function __construct(
    private readonly FluidScaleCalculatorInterface $calculator,
    private readonly ThemeDetectionServiceInterface $themeDetection,
    private readonly ApexInlineCssInjectorInterface $inlineCssInjector,
    private readonly ResolvedWidthProviderInterface $resolvedWidthProvider,
  ) {}

  /**
   * Implements hook_page_attachments().
   *
   * Injects recalculated fluid tokens when admin settings differ from
   * the static defaults in apex-tokens.css.
   *
   * @param array<string, mixed> &$attachments
   *   The page attachments array.
   *
   * @param-out array<mixed> $attachments
   */
  #[Hook('page_attachments')]
  public function pageAttachments(array &$attachments): void {
    if (!$this->themeDetection->isApexTheme()) {
      return;
    }

    $themeName = $this->themeDetection->getActiveThemeName();
    $width = $this->resolvedWidthProvider->getResolvedWidth($themeName);
    $css = $this->buildOverrideCss($themeName, $this->maxViewportPx($width));

    if ($css !== '') {
      $this->inlineCssInjector->inject($attachments, $css, 'apex_tokens', 'variables', 'tokens');
    }

    // Always add cache metadata so changes to theme settings invalidate.
    $cacheMetadata = new CacheableMetadata();
    $cacheMetadata->addCacheTags(['config:' . $themeName . '.settings']);
    $cacheMetadata->addCacheContexts(['theme']);
    // The CSS varies with the resolved width; the width carries its own
    // tags and contexts.
    $cacheMetadata->addCacheableDependency($width);
    CacheableMetadata::createFromRenderArray($attachments)
      ->merge($cacheMetadata)
      ->applyTo($attachments);
  }

  /**
   * The ceiling fluid tokens interpolate up to, in pixels.
   *
   * An uncapped page (site width 0) has no container width to scale against,
   * so the static ceiling from apex-tokens.css stands in.
   *
   * @param \Drupal\apex\Service\Width\ResolvedWidth $width
   *   The width in force for this page.
   *
   * @return float
   *   The max viewport in px.
   */
  private function maxViewportPx(ResolvedWidth $width): float {
    return $width->isUncapped()
      ? self::DEFAULT_MAX_VIEWPORT
      : $width->toPx();
  }

  /**
   * Builds the override CSS for fluid tokens.
   *
   * When fluid auto is ON, regenerates the type/space scale if the base
   * font size or site width differs from defaults. The sm/lg pairs (site
   * name, title) follow their own auto toggles.
   *
   * @param string $themeName
   *   The active theme machine name.
   * @param float $maxViewport
   *   The ceiling fluid tokens interpolate up to, in px (the resolved site
   *   width, already substituted for an uncapped page).
   *
   * @return string
   *   The override CSS string, or empty string if no overrides needed.
   */
  private function buildOverrideCss(string $themeName, float $maxViewport): string {
    $base = $this->getFloatSetting('typography__base_size_value', $themeName);
    $baseUnit = $this->getStringSetting('typography__base_size_unit', $themeName);

    // Convert rem to px if needed (calculator works in px).
    if ($base !== NULL && $baseUnit === 'rem') {
      $base *= FluidScaleCalculatorInterface::ROOT_FONT_SIZE;
    }

    $basePx = $base ?? self::DEFAULT_BASE;

    $tokens = [];

    // Check global fluid auto toggle.
    $fluidAutoOn = $this->isAutoOn('typography__fluid_auto_on', $themeName);

    if ($fluidAutoOn) {
      // The space scale is always built: the heading margin reads it.
      $typeTokens = $this->calculator->buildTypeScale($basePx, maxViewport: $maxViewport);
      $spaceTokens = $this->calculator->buildSpaceScale($basePx, maxViewport: $maxViewport);
      $pairSpaceTokens = $this->calculator->buildSpacePairs($basePx, maxViewport: $maxViewport);

      // Check if fluid token overrides are needed (base/viewport differs).
      $needsRegeneration = abs($basePx - self::DEFAULT_BASE) > 0.01
        || abs($maxViewport - self::DEFAULT_MAX_VIEWPORT) > 0.01;

      if ($needsRegeneration) {
        $tokens = array_merge($typeTokens, $spaceTokens, $pairSpaceTokens);
      }

      // The heading margin follows the fluid space scale. The heading sizes
      // and line heights need no write: apex_theme maps them onto the steps.
      $tokens = array_merge($tokens, $this->buildUnifiedHeadingVars($spaceTokens));
    }

    // Shadow geometry — fluid lg/xl shadow dimensions scale with site width.
    // Independent of fluid auto toggle (shadows are always fluid).
    // Only recalculates when site width differs from the default 1400px.
    if (abs($maxViewport - self::DEFAULT_MAX_VIEWPORT) > 0.01) {
      $tokens = array_merge($tokens, $this->buildShadowGeometry($maxViewport));
    }

    // sm/lg pair overrides (site name, page title) — per-element auto.
    $pairTokens = $this->buildSmLgOverrides($themeName);
    $tokens = array_merge($tokens, $pairTokens);

    if ($tokens === []) {
      return '';
    }

    // Build compressed CSS.
    $declarations = '';
    foreach ($tokens as $name => $value) {
      $declarations .= $name . ':' . $value . ';';
    }

    $css = '.apex-page{' . $declarations . '}';

    $bodyDeclarations = '';
    foreach (array_intersect_key($tokens, array_flip(self::BODY_TOKENS)) as $name => $value) {
      $bodyDeclarations .= $name . ':' . $value . ';';
    }
    if ($bodyDeclarations !== '') {
      $css .= 'body{' . $bodyDeclarations . '}';
    }

    return $css;
  }

  /**
   * Builds the auto-mode heading variable apex_theme does not map itself.
   *
   * Only --apex-heading-margin. The heading sizes and line heights are
   * declared by apex_theme (apex-typography-base.css, on `body,
   * .apex-page`) from the --apex-text-* steps and the body line height, so a
   * write here would restate them. The body line height is not written
   * either: in auto it is `var(--apex-leading-base)`, which apex-tokens.css
   * already declares on :root, and the scale's leading-base is the same
   * fixed value, so the write would be a no-op (rule 34).
   *
   * @param array<string, string> $spaceTokens
   *   Space scale tokens from buildSpaceScale().
   *
   * @return array<string, string>
   *   The heading margin as a var() reference, or empty.
   */
  private function buildUnifiedHeadingVars(array $spaceTokens): array {
    $vars = [];

    // Heading margin from the fluid space-s token.
    if (isset($spaceTokens['--apex-space-s'])) {
      $vars['--apex-heading-margin'] = 'var(--apex-space-s)';
    }

    return $vars;
  }

  /**
   * Builds fluid shadow geometry tokens for the admin's site width.
   *
   * Recalculates the private --apex-shadow-* helper variables against the
   * site width instead of the 1400px default in apex-variables.css.
   *
   * @param float $maxViewport
   *   The admin's site width in pixels (max viewport for clamp).
   *
   * @return array<string, string>
   *   Associative array of CSS property name => clamp() value.
   */
  private function buildShadowGeometry(float $maxViewport): array {
    $tokens = [];

    foreach (self::SHADOW_GEOMETRY as $property => $sizes) {
      $tokens[$property] = $this->calculator->calculateClamp(
        $sizes['min'],
        $sizes['max'],
        self::DEFAULT_MIN_VIEWPORT,
        $maxViewport,
      );
    }

    return $tokens;
  }

  /**
   * Maps site name to a fluid type scale token.
   *
   * When auto is ON, site name follows the type scale (h2 level = 3xl).
   */
  private const SITE_NAME_AUTO_TOKEN = '3xl';

  /**
   * Maps page title to a fluid type scale token.
   *
   * When auto is ON, page title follows the type scale (h1 level = 4xl).
   * Since the page title IS an h1, it should match --apex-h1-font-size.
   */
  private const TITLE_AUTO_TOKEN = '4xl';

  /**
   * Builds override tokens for sm/lg pairs (site name, page title).
   *
   * When auto is ON, maps to the unified fluid type scale. When auto is OFF
   * this emits nothing: apex_typography owns that state.
   *
   * @param string $themeName
   *   The active theme machine name.
   *
   * @return array<string, string>
   *   Associative array of CSS property name => var() reference, empty
   *   when both pairs have auto switched off.
   */
  private function buildSmLgOverrides(string $themeName): array {
    $tokens = [];

    $pairs = [
      [
        'auto_key' => 'typography__site_name_auto_on',
        'auto_token' => self::SITE_NAME_AUTO_TOKEN,
        'sm_token' => '--apex-site-name-sm',
        'lg_token' => '--apex-site-name-lg',
      ],
      [
        'auto_key' => 'typography__title_auto_on',
        'auto_token' => self::TITLE_AUTO_TOKEN,
        'sm_token' => '--apex-title-sm',
        'lg_token' => '--apex-title-lg',
      ],
    ];

    foreach ($pairs as $pair) {
      $isAuto = $this->isAutoOn($pair['auto_key'], $themeName);

      if ($isAuto) {
        // Auto ON: Map to the unified fluid type scale token.
        // Both sm and lg use the same fluid clamp() token, which already
        // handles responsive scaling. No separate sm/lg media queries needed.
        $tokenRef = 'var(--apex-text-' . $pair['auto_token'] . ')';
        $tokens[$pair['sm_token']] = $tokenRef;
        $tokens[$pair['lg_token']] = $tokenRef;
        continue;
      }

      // Auto OFF: emit nothing. The only reader of these tokens is
      // apex_typography's TypographyInlineCssBuilder in its auto-ON branch;
      // with auto OFF it emits the user's sm/lg as literal lengths, and a
      // fluid clamp() here would contradict the toggle.
    }

    return $tokens;
  }

  /**
   * Checks if auto mode is enabled for a setting.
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
    $value = $this->themeSettingsProvider()
      ->getSetting($settingKey, $themeName);
    return $value === TRUE || $value === NULL;
  }

}
