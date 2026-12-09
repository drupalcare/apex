<?php

declare(strict_types=1);

namespace Drupal\apex_color\Service\Color;

use Drupal\apex\Service\Css\ApexCssFileManagerInterface;
use Drupal\apex\Service\Css\RegionVariableCssRendererInterface;
use Drupal\apex\Service\RegionsProviderInterface;
use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\Core\Asset\LibraryDiscoveryCollector;
use Drupal\Core\State\StateInterface;
use Psr\Log\LoggerInterface;

/**
 * Provides region-specific CSS generation for APEX theme.
 *
 * Generates per-region CSS custom properties from theme settings, delegating
 * to ColorOptimizer for minimal output.
 *
 * RegionColorController triggers regeneration after each save/reset/wipe;
 * attach() falls back to regeneration when the file is missing, or was
 * written by a renderer whose output has since changed (::STAMP_KEY).
 *
 * File lifecycle:
 * - Created/updated: on color save, reset, or fallback regeneration.
 * - Deleted: only by an explicit delete() (wipe-all or module uninstall).
 * - Never deleted by regenerate(): empty CSS means no colors are set, so no
 *   file is created but an existing one is preserved.
 *
 * @package Drupal\apex_color\Service\Color
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class RegionColorCssService implements RegionColorCssServiceInterface {

  /**
   * URI of the generated CSS file.
   *
   * The file is written at this exact path: `ApexCssFileManager::write()`
   * saves to the URI it is given and appends no hash
   * (`ApexCssFileManager.php:51-92`, "The filename is stable" at `:83`).
   *
   * Cache busting happens elsewhere: `write()` calls
   * `AssetQueryStringInterface::reset()` when the bytes change, and core's
   * `AssetGroupSetHashTrait` content-addresses the aggregate. Identical bytes
   * return early, so a no-op save does not bust every visitor's cache.
   */
  private const CSS_FILE_URI = 'public://apex/region-colors.css';

  /**
   * State key: the input hash for which the last render produced no CSS.
   *
   * With no colors configured nothing is written, so attach() would find the
   * file missing and re-render the same empty result on every request. The
   * hash covers the collected colors and the renderer fingerprint, so any
   * change to either invalidates it without an explicit reset. It is only
   * consulted while the file is missing.
   */
  private const EMPTY_KEY = 'apex_color.region_colors_empty';

  /**
   * State key: the renderer output fingerprint the file was written with.
   *
   * The file name is stable, so an existing file says nothing about which
   * renderer wrote it; a renderer change (the region `color` declaration,
   * QA 2026-10-08) would otherwise keep the old file served whenever the
   * cache-rebuild regeneration in apex_color.module did not run for this
   * theme. attach() compares this stamp with
   * RegionVariableCssRendererInterface::outputFingerprint().
   */
  public const STAMP_KEY = 'apex_color.region_colors_renderer_fingerprint';

  /**
   * Constructs a RegionColorCssService.
   *
   * @param \Drupal\apex\Service\ThemeDetectionServiceInterface $themeDetection
   *   The theme detection service.
   * @param \Psr\Log\LoggerInterface $logger
   *   The logger channel.
   * @param \Drupal\apex_color\Service\Color\ColorOptimizerInterface $colorOptimizer
   *   Reads per-region admin colors from theme config.
   * @param \Drupal\apex\Service\Css\RegionVariableCssRendererInterface $cssRenderer
   *   Shared renderer (parent module), also used for predefined schemes.
   * @param \Drupal\Core\Asset\LibraryDiscoveryCollector $libraryDiscovery
   *   Cleared after the CSS file is created or deleted so
   *   hook_library_info_alter() picks up the new file URL immediately.
   * @param \Drupal\apex\Service\Css\ApexCssFileManagerInterface $cssFileManager
   *   Owns the generated file's name, lookup, lifetime and content hash.
   * @param \Drupal\apex\Service\RegionsProviderInterface $regionsProvider
   *   Supplies each region's CSS selector for the background-override block.
   * @param \Drupal\Core\State\StateInterface $state
   *   Holds the renderer fingerprint the file was written with (::STAMP_KEY).
   */
  public function __construct(
    private readonly ThemeDetectionServiceInterface $themeDetection,
    private readonly LoggerInterface $logger,
    private readonly ColorOptimizerInterface $colorOptimizer,
    private readonly RegionVariableCssRendererInterface $cssRenderer,
    private readonly LibraryDiscoveryCollector $libraryDiscovery,
    private readonly ApexCssFileManagerInterface $cssFileManager,
    private readonly RegionsProviderInterface $regionsProvider,
    private readonly StateInterface $state,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function attach(array &$attachments): void {
    if (!$this->themeDetection->isApexTheme()) {
      return;
    }

    // If the file is missing or from an older renderer, attempt one
    // regeneration; isApexTheme() is TRUE here so the active theme name is
    // correct. The stamp read is a State cache hit and the fingerprint is
    // computed once per request.
    if (!$this->cssFileExists() || $this->isStale()) {
      $this->regenerate(TRUE, $this->themeDetection->getActiveThemeName());
    }

    if ($this->cssFileExists()) {
      $attachments['#attached']['library'][] = 'apex_color/region-colors';
    }
  }

  /**
   * {@inheritdoc}
   */
  public function regenerate(bool $skipThemeCheck = FALSE, ?string $themeName = NULL): bool {
    if (!$skipThemeCheck && !$this->themeDetection->isApexTheme()) {
      return FALSE;
    }

    // When NULL, use the active theme only if it is APEX-based, so the admin
    // theme never gets CSS generated.
    $themeName = $this->resolveApexThemeName($themeName);
    if ($themeName === NULL) {
      $this->logger->notice('Skipped CSS regeneration: could not resolve an APEX-based theme name.');
      return FALSE;
    }

    $regionColors = $this->colorOptimizer->collectColors($themeName);
    $inputHash = hash('sha256', $this->cssRenderer->outputFingerprint() . serialize($regionColors));
    if ($this->state->get(self::EMPTY_KEY) === $inputHash && !$this->cssFileExists()) {
      // Same inputs already rendered to nothing and there is no file to
      // preserve: skip the render.
      return FALSE;
    }
    // Rendered without the layer so the background-override block joins the
    // same `@layer apex.region-colors` wrapper below.
    $css = $this->cssRenderer->render($regionColors);
    $override = $this->buildBackgroundOverrideCss($regionColors);

    if ($css !== '' || $override !== '') {
      $css = '@layer apex.region-colors {' . "\n"
        . $css
        . ($override === '' ? '' : "\n" . $override)
        . "\n}\n";
    }

    // Empty CSS means no colors are configured. Never delete an existing file
    // here: settings may not be available yet (e.g. during cache rebuild).
    if ($css === '') {
      $this->state->set(self::EMPTY_KEY, $inputHash);
      return FALSE;
    }

    if ($this->cssFileManager->write(self::CSS_FILE_URI, $css) === NULL) {
      // The manager has already logged why.
      return FALSE;
    }
    $this->state->set(self::STAMP_KEY, $this->cssRenderer->outputFingerprint());

    // Re-run hook_library_info_alter() so the library points at the new file
    // rather than the placeholder, notably on the first save.
    $this->libraryDiscovery->clear();

    return TRUE;
  }

  /**
   * Emits real `background-*` properties for every stored background.
   *
   * A variable is not enough: a stored background arrives as
   * `--r-background`, which the theme feeds to `background-color`, but a
   * gradient scheme emits `background-image` plus `background-color:
   * transparent`, hiding the chosen color under an opaque image. The override
   * competes on the same properties, mirroring `apex_region_backgrounds`
   * (`background-color: <hex>; background-image: none;`).
   *
   * Precedence comes from the layer ladder: `apex.schemes` (6) <
   * `apex.region-colors` (7, this file) < `apex.region-backgrounds` (8), with
   * no `!important`.
   *
   * Only regions with a stored `background` are touched, so a region never
   * colored still shows its scheme gradient.
   *
   * @param array<string, array<string, string>> $regionColors
   *   Region machine name => attribute name => sanitized color.
   *
   * @return string
   *   The declaration blocks, or '' when no background is stored.
   */
  private function buildBackgroundOverrideCss(array $regionColors): string {
    $blocks = [];

    foreach ($regionColors as $regionId => $colors) {
      // Config cannot prove its key types.
      // @phpstan-ignore function.alreadyNarrowedType
      if (!is_string($regionId)) {
        continue;
      }
      $background = $colors['background'] ?? NULL;
      if (!is_string($background) || $background === '') {
        continue;
      }

      $selector = $this->regionsProvider->getRegionSelector($regionId);
      if ($selector === '') {
        continue;
      }

      // The inner wrapper is painted too: a scheme gradient clears it with
      // `background-color: transparent`.
      $blocks[] = $selector . ",\n"
        . $selector . " > .apex-container__inner {\n"
        . '  background-color: ' . $background . ";\n"
        . "  background-image: none;\n"
        . '}';
    }

    return $blocks === [] ? '' : implode("\n\n", $blocks);
  }

  /**
   * {@inheritdoc}
   */
  public function delete(): bool {
    // State goes first: a missing file still leaves the stamp and the empty
    // memo behind (uninstall after "no colors" never wrote a file).
    $this->state->delete(self::STAMP_KEY);
    $this->state->delete(self::EMPTY_KEY);
    if ($this->cssFileManager->getUri(self::CSS_FILE_URI) === NULL) {
      return TRUE;
    }
    $this->cssFileManager->delete(self::CSS_FILE_URI);
    // Rebuild the library definition without the deleted file.
    $this->libraryDiscovery->clear();
    return TRUE;
  }

  /**
   * {@inheritdoc}
   */
  public function getCssAssetUri(): ?string {
    return $this->cssFileManager->getUri(self::CSS_FILE_URI);
  }

  /**
   * Resolves the theme name to an APEX-based theme.
   *
   * A provided name must be APEX-based; NULL falls back to the active theme
   * only if it is APEX-based, so no CSS is generated for other themes.
   *
   * @param string|null $themeName
   *   The theme name to validate, or NULL to auto-detect.
   *
   * @return string|null
   *   A validated APEX-based theme name, or NULL if none could be resolved.
   */
  private function resolveApexThemeName(?string $themeName): ?string {
    if ($themeName !== NULL) {
      if ($this->themeDetection->isApexBasedTheme($themeName)) {
        return $themeName;
      }
      $this->logger->warning('Theme @theme is not APEX-based, cannot generate region colors CSS.', [
        '@theme' => $themeName,
      ]);
      return NULL;
    }

    if ($this->themeDetection->isApexTheme()) {
      return $this->themeDetection->getActiveThemeName();
    }

    return NULL;
  }

  /**
   * Whether the file was written by a renderer whose output has changed.
   *
   * @return bool
   *   TRUE when the stamp is missing or differs from the current renderer.
   */
  private function isStale(): bool {
    return $this->state->get(self::STAMP_KEY) !== $this->cssRenderer->outputFingerprint();
  }

  /**
   * Checks if the CSS file exists on disk.
   *
   * @return bool
   *   TRUE if the file exists, FALSE otherwise.
   */
  private function cssFileExists(): bool {
    return $this->cssFileManager->getUri(self::CSS_FILE_URI) !== NULL;
  }

}
