<?php

declare(strict_types=1);

namespace Drupal\apex_schemes\Service\ColorScheme;

use Drupal\apex_schemes\SchemeMode;
use Drupal\apex_schemes\SchemePaletteRootCss;
use Drupal\apex\Service\Css\ApexCssFileManagerInterface;
use Drupal\apex\Service\Css\RegionVariableCssRendererInterface;
use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex_schemes\ColorSchemeInterface;
use Drupal\apex_schemes\Service\SchemeEngine\SchemeGradientCssServiceInterface;
use Drupal\apex_schemes\Service\SchemeEngine\SelectifyBridgeCssServiceInterface;
use Drupal\apex\Service\Security\CssColorSanitizerInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Core\Logger\LoggerChannelInterface;

/**
 * Provides CSS generation for custom color schemes.
 *
 * Generates CSS files from custom color scheme entities and manages
 * their attachment to pages.
 *
 * @package Drupal\apex_schemes\Service\ColorScheme
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class CustomSchemeCssGenerator implements CustomSchemeCssGeneratorInterface {

  /**
   * Constructs a CustomSchemeCssGenerator service.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   * @param \Drupal\apex\Service\ThemeDetectionServiceInterface $themeDetection
   *   The theme detection service.
   * @param \Drupal\apex\Service\Css\RegionVariableCssRendererInterface $cssRenderer
   *   Shared CSS renderer (parent module). Same engine apex_schemes
   *   uses for predefined schemes, so custom AI schemes emit the
   *   same selector shape, grouping, and layer wrap.
   * @param \Drupal\Core\Logger\LoggerChannelInterface $logger
   *   The logger channel.
   * @param \Drupal\apex\Service\Css\ApexCssFileManagerInterface $cssFileManager
   *   Owns each scheme's generated filename, lookup and lifetime.
   * @param \Drupal\apex\Service\Security\CssColorSanitizerInterface $cssColorSanitizer
   *   Sanitizes hex values coming from an LLM before they land in
   *   the generated style sheet.
   * @param \Drupal\Core\Extension\ThemeSettingsProvider $themeSettingsProvider
   *   The theme settings provider.
   * @param \Drupal\apex_schemes\Service\SchemeEngine\SchemeGradientCssServiceInterface $gradientCss
   *   Paints each region's own ground as a fade when the scheme's stored
   *   ground set is `gradient`. Returns an empty string for every other
   *   ground set, so those schemes' style sheets are unchanged.
   * @param \Drupal\apex_schemes\Service\SchemeEngine\SelectifyBridgeCssServiceInterface $selectifyBridgeCss
   *   Feeds Selectify's color variables from this scheme's region
   *   variables. Returns an empty string when Selectify is not installed,
   *   so a site without it gets byte-identical output to today's.
   */
  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly ThemeDetectionServiceInterface $themeDetection,
    private readonly RegionVariableCssRendererInterface $cssRenderer,
    private readonly LoggerChannelInterface $logger,
    private readonly ApexCssFileManagerInterface $cssFileManager,
    private readonly CssColorSanitizerInterface $cssColorSanitizer,
    private readonly ThemeSettingsProvider $themeSettingsProvider,
    private readonly SchemeGradientCssServiceInterface $gradientCss,
    private readonly SelectifyBridgeCssServiceInterface $selectifyBridgeCss,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function generate(ColorSchemeInterface $scheme): bool {
    $css = $this->generateCss($scheme);

    if (empty($css)) {
      return FALSE;
    }

    $baseUri = $scheme->getCssFileUri();
    if (empty($baseUri)) {
      return FALSE;
    }

    // The shared renderer already wraps output in @layer apex.schemes.
    //
    // This runs on every save (`color_scheme_insert` and `_update`). The
    // filename is stable, so the manager compares bytes, does nothing when
    // they match, and resets core's asset query string when they differ. The
    // predefined YAML path would regenerate fifty schemes per registry build,
    // so it folds an input hash into the filename instead.
    // The filename carries the mode and ground set, so changing either
    // writes a new file and leaves the old one. It is not deleted here: a
    // cached page may still link it. Once no selection in use names it,
    // SchemeFileGarbageCollector deletes it after core's
    // `aggregate_gc_threshold` (owner ruling Q1).
    return $this->cssFileManager->write($baseUri, $css) !== NULL;
  }

  /**
   * {@inheritdoc}
   *
   * Sanitizes every LLM-emitted hex value through
   * `CssColorSanitizer`, drops regions that end up empty, then
   * delegates rendering to the shared `RegionVariableCssRenderer`.
   * That renderer groups identical regions, emits architecture-aware
   * selectors (`.apex-X + > .apex-container__inner` etc.), and wraps
   * output in `@layer apex.schemes` — all identical to how predefined
   * YAML schemes are rendered.
   */
  public function generateCss(ColorSchemeInterface $scheme): string {
    $regions = $scheme->getRegions();
    if ($regions === []) {
      return '';
    }

    $sanitized = [];
    foreach ($regions as $region => $colors) {
      if (!is_string($region) || !is_array($colors)) {
        continue;
      }
      $clean = [];
      foreach ($colors as $attr => $value) {
        if (!is_string($attr) || !is_string($value)) {
          continue;
        }
        $safeValue = $this->cssColorSanitizer->sanitize($value);
        if ($safeValue !== '') {
          $clean[$attr] = $safeValue;
        }
      }
      if ($clean !== []) {
        $sanitized[$region] = $clean;
      }
    }

    if ($sanitized === []) {
      return '';
    }

    $css = $this->cssRenderer->render($sanitized, 'apex.schemes');
    if ($css === '') {
      return '';
    }

    // A custom scheme carries its own ground set (a predefined one follows
    // the site-wide setting), so the fade is asked for from the entity.
    $gradientCss = $this->gradientCss->render(
      $sanitized,
      $scheme->getGroundSet(),
    );

    if ($gradientCss !== '') {
      $css .= "\n" . $gradientCss;
    }

    // Selectify's variables, fed from the region variables above (empty
    // unless installed). Written here, not as a shipped style sheet, so it
    // reaches dynamic schemes only and is deleted with this scheme's file.
    $selectifyCss = $this->selectifyBridgeCss->render();
    if ($selectifyCss !== '') {
      $css .= "\n" . $selectifyCss;
    }

    // The five palette colors and polarity on :root, for markup outside
    // every region.
    return $css . "\n" . (new SchemePaletteRootCss(
      $scheme->getEnginePalette(),
      SchemeMode::coerce($scheme->getSchemeMode()),
    ))->render();
  }

  /**
   * {@inheritdoc}
   */
  public function getCssAssetUri(ColorSchemeInterface $scheme): ?string {
    $baseUri = $scheme->getCssFileUri();

    if (empty($baseUri)) {
      return NULL;
    }

    return $this->cssFileManager->getUri($baseUri);
  }

  /**
   * {@inheritdoc}
   */
  public function cssFileExists(ColorSchemeInterface $scheme): bool {
    return $this->getCssAssetUri($scheme) !== NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function getActiveScheme(): ?ColorSchemeInterface {
    $themeName = $this->themeDetection->getActiveThemeName();
    $schemeId = $this->themeSettingsProvider
      ->getSetting('schemes__active', $themeName);

    if (empty($schemeId)) {
      return NULL;
    }

    // Only process custom schemes (scheme_id starts with "custom:").
    if (!str_starts_with($schemeId, 'custom:')) {
      return NULL;
    }

    // Extract the actual custom scheme ID.
    $customSchemeId = substr($schemeId, 7);

    if (empty($customSchemeId)) {
      return NULL;
    }

    try {
      $storage = $this->entityTypeManager->getStorage('color_scheme');
      $scheme = $storage->load($customSchemeId);

      if ($scheme instanceof ColorSchemeInterface && $scheme->status()) {
        return $scheme;
      }
    }
    catch (\Exception $e) {
      $this->logger->error('Error loading active custom color scheme: @message', [
        '@message' => $e->getMessage(),
      ]);
    }

    return NULL;
  }

}
