<?php

declare(strict_types=1);

namespace Drupal\apex_region_backgrounds\Service\RegionBackground;

use Drupal\apex\Service\Css\ApexCssFileManagerInterface;
use Drupal\apex\Service\RegionsProviderInterface;
use Drupal\apex\Service\Security\CssUrlEscaperInterface;
use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\Component\Utility\Color;
use Drupal\Core\Asset\LibraryDiscoveryCollector;

/**
 * Default implementation of the region background CSS generator.
 *
 * Walks the regions that have a `shell_outer` layer, composes
 * each region's background-image layer stack (overlay, gradient,
 * image), and writes one CSS file at
 * `public://apex/region-backgrounds.css`.
 *
 * Emission rules:
 * - Every region paints the same way, on its own selector: real
 *   `background-*` declarations, not the theme's region variables.
 * - Solid color (opacity = 100) → `background-color: #hex;` plus
 *   `background-image: none;`.
 * - Color overlay (opacity < 100), gradient, or image → a layered
 *   `background-image` stack, stored first in a per-region scoped
 *   variable (`--r-bg-<region>-image`) so one region's stack cannot
 *   leak into a sibling, then applied on the same selector.
 * - An uploaded image suppresses the scheme color
 *   (`background-color: transparent`) and takes over the shell.
 *
 * Properties rather than the `--r-background*` / `--r-background-outer*`
 * region variables: those are mode-dependent (`apex-variables-regions.css`
 * paints the Duo shell from `--r-background-outer*` but the Mono shell from
 * `--r-background*`), so writing one pair is inert in the other mode. The
 * cascade ladder gives this module the last word (theme paint sits in
 * `apex.base`, layer 3; this file opens `apex.region-backgrounds`, layer 8),
 * and the variable contract stays owned by the scheme engine.
 *
 * @package Drupal\apex_region_backgrounds\Service
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class RegionBackgroundCssService implements RegionBackgroundCssServiceInterface {

  /**
   * Base URI naming the generated CSS file.
   *
   * No file is ever written at this exact path — it supplies the
   * directory, stem and extension to `ApexCssFileManagerInterface`,
   * which appends the content hash: `region-backgrounds.<hash>.css`.
   */
  private const CSS_FILE_URI = 'public://apex/region-backgrounds.css';

  /**
   * Breakpoint name → min-width media query.
   *
   * @var array<string, string|null>
   */
  private const BREAKPOINT_QUERY = [
    'mobile' => NULL,
    'tablet' => '(min-width: 48em)',
    'desktop' => '(min-width: 75em)',
    'hd' => '(min-width: 120em)',
  ];

  /**
   * Constructs a RegionBackgroundCssService.
   *
   * @param \Drupal\apex\Service\ThemeDetectionServiceInterface $themeDetection
   *   The theme detection service.
   * @param \Drupal\apex\Service\RegionsProviderInterface $regionsProvider
   *   The canonical regions provider.
   * @param \Drupal\apex_region_backgrounds\Service\RegionBackground\RegionBackgroundSettingsLoaderInterface $loader
   *   The per-region settings loader.
   * @param \Drupal\apex_region_backgrounds\Service\RegionBackground\ImageStyleUrlResolverInterface $imageStyleResolver
   *   The image-style URL resolver.
   * @param \Drupal\Core\Asset\LibraryDiscoveryCollector $libraryDiscovery
   *   The library discovery collector, cleared after the CSS file is written.
   * @param \Drupal\apex\Service\Css\ApexCssFileManagerInterface $cssFileManager
   *   Owns the generated file's name, lookup, lifetime and content hash.
   * @param \Drupal\apex\Service\Security\CssUrlEscaperInterface $cssUrlEscaper
   *   Escapes the image URL for its CSS `url()` context.
   */
  public function __construct(
    private readonly ThemeDetectionServiceInterface $themeDetection,
    private readonly RegionsProviderInterface $regionsProvider,
    private readonly RegionBackgroundSettingsLoaderInterface $loader,
    private readonly ImageStyleUrlResolverInterface $imageStyleResolver,
    private readonly LibraryDiscoveryCollector $libraryDiscovery,
    private readonly ApexCssFileManagerInterface $cssFileManager,
    private readonly CssUrlEscaperInterface $cssUrlEscaper,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function attach(array &$attachments): void {
    if (!$this->themeDetection->isApexTheme()) {
      return;
    }
    if (!$this->cssFileExists()) {
      $this->regenerate(TRUE, $this->themeDetection->getActiveThemeName());
    }
    if ($this->cssFileExists()) {
      $attachments['#attached']['library'][]
        = 'apex_region_backgrounds/region-backgrounds';
    }
  }

  /**
   * {@inheritdoc}
   */
  public function regenerate(
    bool $skipThemeCheck = FALSE,
    ?string $themeName = NULL,
  ): bool {
    if (!$skipThemeCheck && !$this->themeDetection->isApexTheme()) {
      return FALSE;
    }
    $themeName ??= $this->themeDetection->getActiveThemeName();
    if ($themeName === '') {
      return FALSE;
    }
    if (!$this->themeDetection->isApexBasedTheme($themeName)) {
      return FALSE;
    }

    $css = $this->buildCss($themeName);
    if ($css === '') {
      // No regions configured — delete the old file so stale rules
      // don't linger after the last image is removed.
      $this->delete();
      return TRUE;
    }

    if ($this->cssFileManager->write(self::CSS_FILE_URI, $css) === NULL) {
      // The manager has already logged why.
      return FALSE;
    }

    // The filename carries the content hash, so library discovery must be
    // rebuilt for the new URI to reach the page.
    $this->libraryDiscovery->clear();
    return TRUE;
  }

  /**
   * {@inheritdoc}
   */
  public function getCssAssetUri(): ?string {
    // The hash is in the filename, so this is a directory lookup. It returns a
    // URI rather than a URL so core resolves the base path exactly once.
    return $this->cssFileManager->getUri(self::CSS_FILE_URI);
  }

  /**
   * {@inheritdoc}
   */
  public function delete(): bool {
    if ($this->cssFileManager->getUri(self::CSS_FILE_URI) === NULL) {
      return TRUE;
    }
    $this->cssFileManager->delete(self::CSS_FILE_URI);
    $this->libraryDiscovery->clear();
    return TRUE;
  }

  /**
   * Builds the full CSS string for all configured regions.
   *
   * @param string $themeName
   *   The theme to read settings from.
   *
   * @return string
   *   The CSS body (empty when no region has anything configured).
   */
  private function buildCss(string $themeName): string {
    $allSettings = $this->loader->loadAll($themeName);
    $blocks = [];
    $painted = [];
    foreach ($allSettings as $regionId => $settings) {
      // Recursive Domain Guard: reject non-string keys.
      // @phpstan-ignore function.alreadyNarrowedType
      if (!is_string($regionId)) {
        continue;
      }
      if (!$settings->hasAny()) {
        continue;
      }
      $blocks[] = $this->buildRegionBlock($regionId, $settings);
      $selector = $this->regionsProvider->getRegionSelector($regionId);
      $paintsLayers = $settings->hasGradient() || $settings->hasImage();
      if ($selector !== '' && $paintsLayers) {
        $painted[] = $selector;
      }
    }
    $blocks = array_values(array_filter(
      $blocks,
      static fn (string $block): bool => $block !== '',
    ));
    if ($blocks === []) {
      return '';
    }
    $inner = "/* Generated by apex_region_backgrounds. Do not edit. */\n\n"
      . implode("\n\n", $blocks) . "\n";

    // Accessibility + print guards.
    $inner .= "\n" . $this->mediaQueryBlocks($painted) . "\n";

    return "@layer apex.region-backgrounds {\n" . $inner . "}\n";
  }

  /**
   * Returns the four required accessibility / print media guards.
   *
   * Print and forced colors clear the image and gradient layers on the
   * selectors that paint them. They are reset there, not through a variable
   * on :root: each region paints `background-image` on its own selector,
   * and those declarations would outrank any inherited value.
   * Prefers-contrast and prefers-reduced-motion are no-ops for this module
   * (no animations; the scheme colors already honor system colors), but the
   * blocks are required in every APEX style sheet.
   *
   * @param list<string> $painted
   *   Selectors of regions that paint a gradient or an image.
   *
   * @return string
   *   The CSS fragment containing all four media blocks.
   */
  private function mediaQueryBlocks(array $painted): string {
    $reset = $painted === []
      ? "  /* No region paints an image or a gradient. */
"
      : '  ' . implode(",
  ", $painted) . " {\n    background-image: none;\n  }\n";

    return "@media print {\n" . $reset . "}\n\n"
      . "@media (prefers-reduced-motion: reduce) {\n"
      . "  /* No animated backgrounds in this module. */\n}\n\n"
      . "@media (prefers-contrast: more) {\n"
      . "  /* Scheme defaults already honor system colors. */\n}\n\n"
      . "@media (forced-colors: active) {\n" . $reset . "}";
  }

  /**
   * Builds one region's CSS — base rule plus breakpoint variants.
   *
   * @param string $regionId
   *   The region id.
   * @param \Drupal\apex_region_backgrounds\Service\RegionBackground\RegionBackgroundSettings $settings
   *   The region's settings.
   *
   * @return string
   *   The CSS block for the region, or empty string on failure.
   */
  private function buildRegionBlock(
    string $regionId,
    RegionBackgroundSettings $settings,
  ): string {
    $selector = $this->regionsProvider->getRegionSelector($regionId);
    if ($selector === '') {
      return '';
    }
    $varPrefix = $this->varPrefix($regionId);

    $mediaUrls = NULL;
    if ($settings->hasImage()) {
      $mediaUrls = $this->imageStyleResolver->resolve(
        $settings->imageFileUri,
      );
    }
    $baseUrl = $mediaUrls['mobile'] ?? NULL;

    $declarations = $this->buildDeclarations(
      $settings,
      $varPrefix,
      $baseUrl,
    );
    if ($declarations === []) {
      return '';
    }

    // Base rule (mobile-first) comes FIRST.
    $out = $selector . " {\n  "
      . implode("\n  ", $declarations) . "\n}";

    // Then clear the Duo inner layer, or the paint above is covered by it:
    // apex_theme `apex-variables-regions.css` (the Duo inner rule) paints
    // `.apex-page--duo .apex-container > .apex-container__inner` with an
    // opaque `background-color: var(--r-background)`. Mono paints no inner.
    //
    // Only where something would be covered: a solid color needs no clearing
    // (Duo's inner paints the same scheme color, and clearing would strip the
    // Duo framing), and `apex_page` is the cascade root with no shell/inner
    // pair.
    //
    // Set the `background-color` property, never `--r-background:
    // transparent`: the variable would hand `rgba(0, 0, 0, 0)` to every
    // descendant's `--r-background` (so `color-mix()` surfaces inside the
    // region resolve against transparent) and make this module a second
    // author of a variable the scheme engine owns
    // (::assertDoesNotWriteRegionVariables()).
    if ($regionId !== 'apex_page'
      && ($settings->hasGradient() || $settings->hasImage())
    ) {
      $out .= "\n\n" . $selector . " > .apex-container__inner {\n"
        . "  background-color: transparent;\n}";
    }

    // Breakpoint overrides only swap the image URL; all other properties are
    // set once in the base rule. Driven by the resolved URL set rather than
    // the query map, since resolve() returns all four keys or NULL.
    if ($mediaUrls !== NULL) {
      foreach ($mediaUrls as $key => $url) {
        $query = self::BREAKPOINT_QUERY[$key] ?? NULL;
        if ($query === NULL) {
          continue;
        }
        $imageValue = $this->buildImageLayerValue($settings, $url);
        if ($imageValue === NULL) {
          continue;
        }
        $out .= "\n\n@media " . $query . " {\n"
          . '  ' . $selector . " {\n"
          . '    background-image: ' . $imageValue . ";\n"
          . "  }\n"
          . '}';
      }
    }

    return $out;
  }

  /**
   * Builds declarations for one region's base rule.
   *
   * Sets a per-region scoped CSS variable AND applies it to the
   * actual `background-*` properties on the same selector. This
   * prevents cascade leaking between regions.
   *
   * @param \Drupal\apex_region_backgrounds\Service\RegionBackground\RegionBackgroundSettings $settings
   *   The region's settings.
   * @param string $varPrefix
   *   Per-region variable prefix (e.g. `--r-bg-header`).
   * @param string|null $baseUrl
   *   The mobile-breakpoint image URL, or NULL if no image.
   *
   * @return array<int, string>
   *   Declaration strings (`property: value;`).
   */
  private function buildDeclarations(
    RegionBackgroundSettings $settings,
    string $varPrefix,
    ?string $baseUrl,
  ): array {
    $decls = [];
    $imgVar = $varPrefix . '-image';

    // This layer owns the region's background whenever a site builder sets
    // one, so it always emits a background-color. The ladder ranks
    // apex.region-backgrounds after apex.region-colors and apex.schemes, but
    // only for properties this file declares; staying silent would leave
    // apex.base's `background-color: var(--r-background)` painting the scheme
    // color underneath.
    //
    // An uploaded image takes over the shell; otherwise an opaque solid color
    // paints itself; a gradient or semi-transparent color is still an image
    // layer this module owns, so it clears the color slot like an image does.
    //
    // The hasAny() condition is not redundant with ::buildCss()'s guard: a
    // region with nothing set must emit nothing, or it would stay see-through
    // and the toggle would not reset what it gates.
    if ($settings->hasImage()) {
      $decls[] = 'background-color: transparent;';
    }
    elseif ($settings->hasSolidColor()) {
      $decls[] = 'background-color: ' . $settings->colorHex . ';';
    }
    elseif ($settings->hasAny()) {
      $decls[] = 'background-color: transparent;';
    }

    $imageValue = $this->buildImageLayerValue($settings, $baseUrl);
    if ($imageValue !== NULL) {
      // Store in scoped variable + apply.
      $decls[] = $imgVar . ': ' . $imageValue . ';';
      $decls[] = 'background-image: var(' . $imgVar . ');';
      $decls[] = 'background-size: '
        . $this->imageSizeStack($settings) . ';';
      $decls[] = 'background-position: '
        . $this->imagePositionStack($settings) . ';';
      $decls[] = 'background-repeat: '
        . $this->imageRepeatStack($settings) . ';';
      if ($settings->hasImage()
        && $settings->blendMode !== 'normal') {
        $decls[] = 'background-blend-mode: '
          . $settings->blendMode . ';';
      }
    }
    elseif ($settings->hasSolidColor()) {
      $decls[] = 'background-image: none;';
    }

    return $decls;
  }

  /**
   * Builds the comma-separated background-image layer stack.
   *
   * Layer order (painted top → bottom):
   *   1. color overlay (when opacity < 100)
   *   2. gradient (when toggle on and both stops valid)
   *   3. image url (when media id set and URL resolved)
   *
   * @param \Drupal\apex_region_backgrounds\Service\RegionBackground\RegionBackgroundSettings $settings
   *   The settings.
   * @param string|null $imageUrl
   *   Resolved image URL for the breakpoint, or NULL.
   *
   * @return string|null
   *   The full CSS value, or NULL when no layers apply.
   */
  private function buildImageLayerValue(
    RegionBackgroundSettings $settings,
    ?string $imageUrl,
  ): ?string {
    $layers = [];
    if ($settings->hasColorOverlay()) {
      $rgba = $this->rgba($settings->colorHex, $settings->colorAlpha());
      $layers[] = 'linear-gradient(' . $rgba . ', ' . $rgba . ')';
    }
    if ($settings->hasGradient()) {
      $stop1 = $this->rgba(
        $settings->colorHex,
        $settings->colorAlpha(),
      );
      $stop2 = $this->rgba(
        $settings->gradientColor2,
        $settings->gradientAlpha2(),
      );
      $layers[] = 'linear-gradient('
        . $settings->gradientAngle . 'deg, '
        . $stop1 . ', ' . $stop2 . ')';
    }
    if ($settings->hasImage() && $imageUrl !== NULL) {
      $layers[] = "url('" . $this->cssUrlEscaper->escape($imageUrl) . "')";
    }
    if ($layers === []) {
      return NULL;
    }
    return implode(', ', $layers);
  }

  /**
   * Builds the background-size stack matching the image layer order.
   *
   * @param \Drupal\apex_region_backgrounds\Service\RegionBackground\RegionBackgroundSettings $settings
   *   The settings.
   *
   * @return string
   *   The comma-separated size stack.
   */
  private function imageSizeStack(RegionBackgroundSettings $settings): string {
    $parts = [];
    if ($settings->hasColorOverlay()) {
      $parts[] = 'auto';
    }
    if ($settings->hasGradient()) {
      $parts[] = 'auto';
    }
    if ($settings->hasImage()) {
      $parts[] = $settings->imageSize;
    }
    return $parts === [] ? 'auto' : implode(', ', $parts);
  }

  /**
   * Builds the background-position stack.
   *
   * @param \Drupal\apex_region_backgrounds\Service\RegionBackground\RegionBackgroundSettings $settings
   *   The settings.
   *
   * @return string
   *   The comma-separated position stack.
   */
  private function imagePositionStack(
    RegionBackgroundSettings $settings,
  ): string {
    $parts = [];
    if ($settings->hasColorOverlay()) {
      $parts[] = '0% 0%';
    }
    if ($settings->hasGradient()) {
      $parts[] = '0% 0%';
    }
    if ($settings->hasImage()) {
      $parts[] = $settings->imagePositionX . '% '
        . $settings->imagePositionY . '%';
    }
    return $parts === [] ? '0% 0%' : implode(', ', $parts);
  }

  /**
   * Builds the background-repeat stack.
   *
   * @param \Drupal\apex_region_backgrounds\Service\RegionBackground\RegionBackgroundSettings $settings
   *   The settings.
   *
   * @return string
   *   The comma-separated repeat stack.
   */
  private function imageRepeatStack(
    RegionBackgroundSettings $settings,
  ): string {
    $parts = [];
    if ($settings->hasColorOverlay()) {
      $parts[] = 'no-repeat';
    }
    if ($settings->hasGradient()) {
      $parts[] = 'no-repeat';
    }
    if ($settings->hasImage()) {
      $parts[] = $settings->imageRepeat;
    }
    return $parts === [] ? 'no-repeat' : implode(', ', $parts);
  }

  /**
   * Returns the per-region CSS variable prefix.
   *
   * Each region gets its own scoped namespace so variables don't
   * cascade between regions. Example: `--r-bg-header`,
   * `--r-bg-main-container`, `--r-bg-page`.
   *
   * @param string $regionId
   *   The region id (e.g. `header`, `main_container`, `apex_page`).
   *
   * @return string
   *   The variable prefix (e.g. `--r-bg-header`).
   */
  private function varPrefix(string $regionId): string {
    $slug = str_replace('_', '-', $regionId);
    // apex_page → page (drop the apex_ prefix for brevity).
    if (str_starts_with($slug, 'apex-')) {
      $slug = substr($slug, 5);
    }
    return '--r-bg-' . $slug;
  }

  /**
   * Converts a hex color + alpha (0..1) to a CSS `rgba()` string.
   *
   * @param string $hex
   *   The `#RRGGBB` hex value.
   * @param float $alpha
   *   Alpha in [0, 1].
   *
   * @return string
   *   The `rgba(r, g, b, a)` string.
   */
  private function rgba(string $hex, float $alpha): string {
    // Every caller is gated by RegionBackgroundSettings::hasColor() or
    // ::hasGradient(), so $hex is valid; core still throws on anything else.
    $rgb = Color::hexToRgb($hex);
    $r = $rgb['red'];
    $g = $rgb['green'];
    $b = $rgb['blue'];
    $alphaStr = rtrim(rtrim(sprintf('%.3f', $alpha), '0'), '.');
    if ($alphaStr === '') {
      $alphaStr = '0';
    }
    return 'rgba(' . $r . ', ' . $g . ', ' . $b . ', ' . $alphaStr . ')';
  }

  /**
   * Checks whether the generated CSS file currently exists.
   *
   * @return bool
   *   TRUE if the file exists, FALSE otherwise.
   */
  private function cssFileExists(): bool {
    return $this->cssFileManager->getUri(self::CSS_FILE_URI) !== NULL;
  }

}
