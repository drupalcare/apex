<?php

declare(strict_types=1);

namespace Drupal\apex_font\Service\Font;

/**
 * Builds dynamic library definitions for fonts.
 *
 * Generates Drupal library definitions for Google Fonts (CDN and local),
 * Font Awesome versions, and custom font imports.
 *
 * @package Drupal\apex_font\Service\Font
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class FontLibraryBuilder implements FontLibraryBuilderInterface {

  /**
   * Constructs a FontLibraryBuilder service.
   *
   * @param \Drupal\apex_font\Service\Font\FontDataProviderInterface $dataProvider
   *   The font data provider service.
   */
  public function __construct(
    private readonly FontDataProviderInterface $dataProvider,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function buildAllLibraries(): array {
    $libraries = [];

    // Build Google Font libraries for each category.
    $categories = [
      FontDataProviderInterface::CATEGORY_GLOBAL => $this->dataProvider->getGlobalFonts(),
      FontDataProviderInterface::CATEGORY_HEADING => $this->dataProvider->getHeadingFonts(),
      FontDataProviderInterface::CATEGORY_SITE_NAME => $this->dataProvider->getSiteNameFonts(),
      // Same font list as the site name, its own libraries: the page-title
      // libraries carry the font file only. See CATEGORY_PAGE_TITLE.
      FontDataProviderInterface::CATEGORY_PAGE_TITLE => $this->dataProvider->getSiteNameFonts(),
      FontDataProviderInterface::CATEGORY_SPECIAL => $this->dataProvider->getSpecialFonts(),
    ];

    foreach ($categories as $category => $fonts) {
      // @phpstan-ignore function.alreadyNarrowedType
      if (!is_string($category)) {
        continue;
      }
      foreach ($fonts as $fontId => $fontData) {
        // @phpstan-ignore function.alreadyNarrowedType
        if (!is_string($fontId)) {
          continue;
        }
        // Build external (CDN) library.
        $externalLibraryName = $this->getLibraryName($fontId, $category, TRUE);
        $libraries[$externalLibraryName] = $this->buildGoogleFontLibrary($fontId, $category, TRUE);

        // Build local library if available.
        if ($fontData['local_available']) {
          $localLibraryName = $this->getLibraryName($fontId, $category, FALSE);
          $libraries[$localLibraryName] = $this->buildGoogleFontLibrary($fontId, $category, FALSE);
        }
      }
    }

    // Both variants: the local/CDN choice is resolved at attach time.
    foreach (array_keys($this->dataProvider->getFontAwesomeVersions()) as $version) {
      $libraries[$this->getFontAwesomeLibraryName($version, FALSE)] =
        $this->buildFontAwesomeLibrary($version, FALSE);
      $libraries[$this->getFontAwesomeLibraryName($version, TRUE)] =
        $this->buildFontAwesomeLibrary($version, TRUE);
    }

    // Material Symbols, same contract: one library per style per variant.
    foreach (array_keys($this->dataProvider->getMaterialSymbolsStyles()) as $style) {
      $libraries[$this->getMaterialSymbolsLibraryName($style, FALSE)] =
        $this->buildMaterialSymbolsLibrary($style, FALSE);
      $libraries[$this->getMaterialSymbolsLibraryName($style, TRUE)] =
        $this->buildMaterialSymbolsLibrary($style, TRUE);
    }

    // Build import font library (dynamic, based on theme settings).
    $libraries['import-font'] = $this->buildImportFontLibrary('');

    return $libraries;
  }

  /**
   * {@inheritdoc}
   */
  public function buildGoogleFontLibrary(string $fontId, string $category, bool $external): array {
    $fontData = $this->dataProvider->getFontDefinition($fontId, $category);
    if ($fontData === NULL) {
      return [];
    }

    $assetsPath = $this->getAssetsPath();
    $cssSubfolder = $this->getCssSubfolder($category);

    $library = [
      'dependencies' => [
        'apex_font/base',
      ],
      'css' => [
        'base' => [],
        'theme' => [],
      ],
    ];

    // Font files load early in 'base' category.
    if ($external) {
      // CDN loading: Google Fonts URL with crossorigin for CORS.
      // Note: Google Fonts cannot use SRI because the response varies
      // by browser User-Agent (different font formats served).
      $library['css']['base'][$fontData['google_url']] = [
        'type' => 'external',
        'minified' => TRUE,
        'weight' => -200,
        'attributes' => [
          'crossorigin' => 'anonymous',
        ],
      ];
    }
    else {
      // Local loading: font-face CSS.
      $fontFaceCss = $assetsPath . '/font-face/google-font-' . $fontId . '.css';
      $library['css']['base'][$fontFaceCss] = [
        'weight' => -200,
      ];
    }

    // The page title ships no application CSS: reusing the site-name files
    // would overwrite --apex-font-site-name. FontTypographyBuilder emits
    // --apex-font-title inline instead.
    if ($category === FontDataProviderInterface::CATEGORY_PAGE_TITLE) {
      return $library;
    }

    // Application CSS loads in 'theme' category with weight 999 to load LAST.
    $applicationCss = $assetsPath . '/css/' . $cssSubfolder . '/apex-' . $fontId . '.css';
    $library['css']['theme'][$applicationCss] = [
      'weight' => 999,
    ];

    return $library;
  }

  /**
   * {@inheritdoc}
   */
  public function buildFontAwesomeLibrary(string $version, bool $local): array {
    $versionData = $this->dataProvider->getFontAwesomeVersions()[$version] ?? NULL;
    if ($versionData === NULL) {
      return [];
    }

    if ($local) {
      return [
        'css' => [
          'base' => [
            $this->getAssetsPath() . '/' . $versionData['local_css'] => [
              'weight' => -200,
            ],
          ],
        ],
      ];
    }

    $attributes = $this->buildSriAttributes($versionData, 'css');

    // No 'header' key: core reads it only in AssetResolver::getJsAssets()
    // (AssetResolver.php:342), which a CSS-only library never reaches.
    return [
      'css' => [
        'base' => [
          $versionData['cdn_css'] => [
            'type' => 'external',
            'minified' => TRUE,
            'weight' => -200,
            'attributes' => $attributes,
          ],
        ],
      ],
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function buildMaterialSymbolsLibrary(string $style, bool $local): array {
    $styleData = $this->dataProvider->getMaterialSymbolsStyles()[$style] ?? NULL;
    if ($styleData === NULL) {
      return [];
    }

    if ($local) {
      return [
        'css' => [
          'base' => [
            $this->getAssetsPath() . '/' . $styleData['local_css'] => [
              'weight' => -200,
            ],
          ],
        ],
      ];
    }

    // No SRI hash: Google's css2 response varies by User-Agent, so a fixed
    // hash would break the asset. The local option avoids the issue.
    // No 'header' key; see buildFontAwesomeLibrary().
    return [
      'css' => [
        'base' => [
          $styleData['cdn_css'] => [
            'type' => 'external',
            'minified' => TRUE,
            'weight' => -200,
            'attributes' => ['crossorigin' => 'anonymous'],
          ],
        ],
      ],
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function buildImportFontLibrary(string $googleFontUrl): array {
    // Empty structure; the actual URL is set at runtime via theme settings.
    return [
      'css' => [
        'base' => [],
      ],
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function getAssetsPath(): string {
    // Return relative path from module root for library definitions.
    // Drupal automatically prepends the module path to CSS/JS in libraries.
    return 'assets';
  }

  /**
   * Gets the library name for a font.
   *
   * @param string $fontId
   *   The font ID.
   * @param string $category
   *   The font category.
   * @param bool $external
   *   TRUE for CDN, FALSE for local.
   *
   * @return string
   *   The library name.
   */
  private function getLibraryName(string $fontId, string $category, bool $external): string {
    $prefix = $external ? 'gfex' : 'gfin';
    $categoryPrefix = $this->getCategoryPrefix($category);

    return $prefix . '-' . $categoryPrefix . '-' . $fontId;
  }

  /**
   * Gets the Font Awesome library name.
   *
   * @param string $version
   *   The version key. Only 'fa7' ships today.
   * @param bool $local
   *   TRUE for the copy this module ships, FALSE for the CDN.
   *
   * @return string
   *   The library name.
   */
  private function getFontAwesomeLibraryName(string $version, bool $local): string {
    // `-in` is the shipped copy, `-ex` the CDN one.
    return 'font-awesome-' . $version . ($local ? '-in' : '-ex');
  }

  /**
   * Builds the library name for a Material Symbols style.
   *
   * @param string $style
   *   The style key ('outlined', 'rounded', 'sharp').
   * @param bool $local
   *   TRUE for the shipped copy, FALSE for the Google Fonts one.
   *
   * @return string
   *   The library name, without the 'apex_font/' prefix.
   */
  private function getMaterialSymbolsLibraryName(string $style, bool $local): string {
    return 'material-symbols-' . $style . ($local ? '-in' : '-ex');
  }

  /**
   * Gets the category prefix for library names.
   *
   * @param string $category
   *   The font category.
   *
   * @return string
   *   The prefix string.
   */
  private function getCategoryPrefix(string $category): string {
    return FontDataProviderInterface::CATEGORY_LIBRARY_PREFIXES[$category];
  }

  /**
   * Gets the CSS subfolder for a category.
   *
   * @param string $category
   *   The font category.
   *
   * @return string
   *   The subfolder name.
   */
  private function getCssSubfolder(string $category): string {
    return match ($category) {
      FontDataProviderInterface::CATEGORY_GLOBAL => 'global',
      FontDataProviderInterface::CATEGORY_HEADING => 'head',
      FontDataProviderInterface::CATEGORY_SITE_NAME => 'site-name',
      // Unused — the page title ships no application CSS — but kept exhaustive
      // so a new category cannot fall through to 'global' unnoticed.
      FontDataProviderInterface::CATEGORY_PAGE_TITLE => 'site-name',
      FontDataProviderInterface::CATEGORY_SPECIAL => 'special',
      default => 'global',
    };
  }

  /**
   * Builds SRI integrity and crossorigin attributes for CDN resources.
   *
   * Adds Subresource Integrity (SRI) hash and crossorigin attribute
   * for security. SRI ensures the fetched resource hasn't been tampered
   * with. All external resources get crossorigin='anonymous' for CORS.
   *
   * @param array<string, mixed> $versionData
   *   The version data array containing optional 'integrity_css'
   *   and 'integrity_js' keys.
   * @param string $type
   *   The resource type: 'css' or 'js'.
   *
   * @return array<string, mixed>
   *   The attributes array with integrity and crossorigin if available.
   */
  private function buildSriAttributes(array $versionData, string $type): array {
    $attributes = [
      'crossorigin' => 'anonymous',
    ];

    $integrityKey = 'integrity_' . $type;
    if (!empty($versionData[$integrityKey])) {
      $attributes['integrity'] = $versionData[$integrityKey];
    }

    return $attributes;
  }

}
