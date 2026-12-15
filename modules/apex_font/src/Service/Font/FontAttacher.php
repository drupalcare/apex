<?php

declare(strict_types=1);

namespace Drupal\apex_font\Service\Font;

use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\Core\Extension\ThemeSettingsProvider;

/**
 * Attaches font libraries with smart deduplication.
 *
 * Handles attaching font libraries based on theme settings, preventing
 * duplicate library attachments when the same font is used for multiple
 * purposes (e.g., heading and page title using the same font).
 *
 * @package Drupal\apex_font\Service\Font
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class FontAttacher implements FontAttacherInterface {

  /**
   * Preload file per font id and weight, memoized for the request.
   *
   * @var array<string, string|null>
   */
  private array $preloadCache = [];

  /**
   * Constructs a FontAttacher service.
   *
   * @param \Drupal\apex_font\Service\Font\FontDataProviderInterface $dataProvider
   *   The font data provider service.
   * @param \Drupal\apex\Service\ThemeDetectionServiceInterface $themeDetection
   *   The theme detection service.
   * @param \Drupal\Core\Extension\ThemeSettingsProvider $themeSettingsProvider
   *   The theme settings provider.
   */
  public function __construct(
    private readonly FontDataProviderInterface $dataProvider,
    private readonly ThemeDetectionServiceInterface $themeDetection,
    private readonly ThemeSettingsProvider $themeSettingsProvider,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function attachFonts(array &$attachments): void {
    // Attach Google Fonts with deduplication.
    $this->attachGoogleFonts($attachments);

    // Attach Font Awesome.
    $this->attachFontAwesome($attachments);

    // Attach Material Symbols.
    $this->attachMaterialSymbols($attachments);

    // Attach custom import font.
    $this->attachImportFont($attachments);
  }

  /**
   * {@inheritdoc}
   */
  public function getSelectedFonts(): array {
    $fonts = [];
    $attached = [];

    // Global font.
    $global = $this->getThemeSetting(self::SETTING_GLOBAL_FONT);
    // @phpstan-ignore isset.offset
    if (!empty($global) && !isset($attached[$global])) {
      $fonts[$global] = [
        'category' => $this->slotFontCategory($global, FontDataProviderInterface::SLOT_GLOBAL),
        'purposes' => [FontDataProviderInterface::SLOT_GLOBAL],
      ];
      $attached[$global] = TRUE;
    }

    // Heading font.
    $heading = $this->getThemeSetting(self::SETTING_HEADING_FONT);
    if (!empty($heading)) {
      if (isset($attached[$heading])) {
        // Font already attached, add purpose.
        $fonts[$heading]['purposes'][] = FontDataProviderInterface::SLOT_HEADING;
      }
      else {
        $fonts[$heading] = [
          'category' => $this->slotFontCategory($heading, FontDataProviderInterface::SLOT_HEADING),
          'purposes' => [FontDataProviderInterface::SLOT_HEADING],
        ];
        $attached[$heading] = TRUE;
      }
    }

    // Site name font. Local vs CDN is SETTING_SITE_NAME_LOCAL_ON, resolved
    // per-font in shouldLoadLocally()/hasLocalSupport() like every category.
    $siteName = $this->getThemeSetting(self::SETTING_SITE_NAME_FONT);
    if (!empty($siteName)) {
      if (isset($attached[$siteName])) {
        $fonts[$siteName]['purposes'][] = FontDataProviderInterface::SLOT_SITE_NAME;
      }
      else {
        $fonts[$siteName] = [
          'category' => $this->slotFontCategory($siteName, FontDataProviderInterface::SLOT_SITE_NAME),
          'purposes' => [FontDataProviderInterface::SLOT_SITE_NAME],
        ];
        $attached[$siteName] = TRUE;
      }
    }

    // Page title font: same list as the site name but its own category
    // (FontDataProviderInterface::SLOT_LISTS), since CATEGORY_SITE_NAME would
    // overwrite --apex-font-site-name. Deduplication
    // stays correct because FontTypographyBuilder writes the title's own
    // property either way.
    $pageTitle = $this->getThemeSetting(self::SETTING_PAGE_TITLE_FONT);
    if (!empty($pageTitle)) {
      if (isset($attached[$pageTitle])) {
        $fonts[$pageTitle]['purposes'][] = FontDataProviderInterface::SLOT_TITLE;
      }
      else {
        $fonts[$pageTitle] = [
          'category' => $this->slotFontCategory($pageTitle, FontDataProviderInterface::SLOT_TITLE),
          'purposes' => [FontDataProviderInterface::SLOT_TITLE],
        ];
        $attached[$pageTitle] = TRUE;
      }
    }

    // Special font. Local vs CDN is SETTING_SPECIAL_LOCAL_ON.
    $special = $this->getThemeSetting(self::SETTING_SPECIAL_FONT);
    if (!empty($special)) {
      if (isset($attached[$special])) {
        $fonts[$special]['purposes'][] = FontDataProviderInterface::SLOT_SPECIAL;
      }
      else {
        $fonts[$special] = [
          'category' => $this->slotFontCategory($special, FontDataProviderInterface::SLOT_SPECIAL),
          'purposes' => [FontDataProviderInterface::SLOT_SPECIAL],
        ];
        $attached[$special] = TRUE;
      }
    }

    return $fonts;
  }

  /**
   * Gets the category whose file library serves a font chosen for a slot.
   *
   * The category of the list the font resolves in (SLOT_LISTS), so a body
   * font chosen for headings attaches the global category's file library.
   * An id no list holds keeps the slot's own category.
   *
   * @param mixed $settingValue
   *   The theme setting value (e.g., 'apex-roboto').
   * @param string $slot
   *   One of the FontDataProviderInterface::SLOT_* constants.
   *
   * @return string
   *   A FontDataProviderInterface::CATEGORY_* value.
   */
  private function slotFontCategory(mixed $settingValue, string $slot): string {
    $fontId = is_string($settingValue) ? $this->extractFontId($settingValue) : NULL;
    $resolved = $fontId === NULL ? NULL : $this->dataProvider->resolveSlotFont($fontId, $slot);
    return $resolved['category'] ?? FontDataProvider::slotCategory($slot);
  }

  /**
   * Whether any purpose a deduplicated font serves asks for local loading.
   *
   * GetSelectedFonts() merges one font used for several purposes into one
   * entry under the first purpose's category. Local wins if any purpose wants
   * it, so a toggle that promises no Google request keeps it.
   *
   * @param array{category: string, purposes: list<string>} $fontInfo
   *   One entry of getSelectedFonts().
   *
   * @return bool
   *   TRUE when any of the font's purposes is set to load locally.
   */
  private function wantsLocal(array $fontInfo): bool {
    $categories = [$fontInfo['category']];
    foreach ($fontInfo['purposes'] as $purpose) {
      $categories[] = isset(FontDataProviderInterface::SLOT_LISTS[$purpose])
        ? FontDataProvider::slotCategory($purpose)
        : $fontInfo['category'];
    }
    foreach (array_unique($categories) as $category) {
      if ($this->shouldLoadLocally($category)) {
        return TRUE;
      }
    }
    return FALSE;
  }

  /**
   * {@inheritdoc}
   */
  public function shouldLoadLocally(string $category): bool {
    return match ($category) {
      FontDataProviderInterface::CATEGORY_GLOBAL => (bool) $this->getThemeSetting(self::SETTING_GLOBAL_LOCAL_ON),
      FontDataProviderInterface::CATEGORY_HEADING => (bool) $this->getThemeSetting(self::SETTING_HEADING_LOCAL_ON),
      FontDataProviderInterface::CATEGORY_SITE_NAME => (bool) $this->getThemeSetting(self::SETTING_SITE_NAME_LOCAL_ON),
      FontDataProviderInterface::CATEGORY_PAGE_TITLE => (bool) $this->getThemeSetting(self::SETTING_PAGE_TITLE_LOCAL_ON),
      FontDataProviderInterface::CATEGORY_SPECIAL => (bool) $this->getThemeSetting(self::SETTING_SPECIAL_LOCAL_ON),
      default => FALSE,
    };
  }

  /**
   * {@inheritdoc}
   */
  public function getActiveCdnDomains(): array {
    $domains = [];

    // Google Fonts: any externally-loaded font, or a custom import URL.
    if ($this->usesExternalGoogleFonts()) {
      $domains[] = 'https://fonts.googleapis.com';
      $domains[] = 'https://fonts.gstatic.com';
    }

    // Font Awesome reaches cdnjs only when the local copy is off.
    $fa = (string) $this->getThemeSetting(self::SETTING_FONT_AWESOME);
    $faLocal = (bool) $this->getThemeSetting(self::SETTING_FONT_AWESOME_LOCAL);
    if (isset($this->dataProvider->getFontAwesomeVersions()[$fa]) && !$faLocal) {
      $domains[] = 'https://cdnjs.cloudflare.com';
    }

    // Same hosts as Google fonts, so possibly a duplicate (array_unique()
    // below).
    $symbols = (string) $this->getThemeSetting(self::SETTING_MATERIAL_SYMBOLS);
    $symbolsLocal = (bool) $this->getThemeSetting(self::SETTING_MATERIAL_SYMBOLS_LOCAL);
    if (isset($this->dataProvider->getMaterialSymbolsStyles()[$symbols]) && !$symbolsLocal) {
      $domains[] = 'https://fonts.googleapis.com';
      $domains[] = 'https://fonts.gstatic.com';
    }

    return array_values(array_unique($domains));
  }

  /**
   * Font slot => [its preload toggle, the weight to preload].
   *
   * The slot's own category (FontDataProvider::slotCategory()) decides "load
   * locally" (shouldLoadLocally()); the weight is the face the slot renders
   * with: 400 for body text, 700 for headings, the site name and the page
   * title (--apex-font-heading-weight).
   *
   * @var array<string, array{string, int}>
   */
  private const PRELOAD_PURPOSES = [
    FontDataProviderInterface::SLOT_GLOBAL => [
      'font__global_preload_on',
      FontFacePreloadResolver::GLOBAL_WEIGHT,
    ],
    FontDataProviderInterface::SLOT_HEADING => [
      'font__heading_preload_on',
      FontFacePreloadResolver::HEADING_WEIGHT,
    ],
    FontDataProviderInterface::SLOT_SITE_NAME => [
      'font__site_name_preload_on',
      FontFacePreloadResolver::HEADING_WEIGHT,
    ],
    FontDataProviderInterface::SLOT_TITLE => [
      'font__title_preload_on',
      FontFacePreloadResolver::HEADING_WEIGHT,
    ],
    FontDataProviderInterface::SLOT_SPECIAL => [
      'font__special_preload_on',
      FontFacePreloadResolver::GLOBAL_WEIGHT,
    ],
  ];

  /**
   * {@inheritdoc}
   */
  public function getPreloadFiles(): array {
    $files = [];

    foreach ($this->getSelectedFonts() as $fontSetting => $fontInfo) {
      // @phpstan-ignore function.alreadyNarrowedType
      if (!is_string($fontSetting)) {
        continue;
      }
      $fontId = $this->extractFontId($fontSetting);
      // Same decision as attachGoogleFonts(): only a file the page loads.
      if ($fontId === NULL || !$this->dataProvider->hasLocalSupport($fontId, $fontInfo['category'])) {
        continue;
      }
      foreach ($fontInfo['purposes'] as $purpose) {
        if (!isset(self::PRELOAD_PURPOSES[$purpose])) {
          continue;
        }
        [$preloadKey, $weight] = self::PRELOAD_PURPOSES[$purpose];
        $category = FontDataProvider::slotCategory($purpose);
        // Preload only where this slot's own "Load locally" box is on.
        if (!$this->shouldLoadLocally($category) || !(bool) $this->getThemeSetting($preloadKey)) {
          continue;
        }
        $file = $this->resolvePreloadFile($fontId, $weight);
        if ($file !== NULL) {
          $files[$file] = $file;
        }
      }
    }

    // Icon fonts: one file each, only when served locally and opted in.
    $fa = (string) $this->getThemeSetting(self::SETTING_FONT_AWESOME);
    $faVersions = $this->dataProvider->getFontAwesomeVersions();
    if (isset($faVersions[$fa]['local_css'])
      && (bool) $this->getThemeSetting(self::SETTING_FONT_AWESOME_LOCAL)
      && (bool) $this->getThemeSetting(self::PRELOAD_TOGGLES[self::SETTING_FONT_AWESOME_LOCAL])) {
      $file = $this->resolveIconPreloadFile((string) $faVersions[$fa]['local_css'], 'solid');
      if ($file !== NULL) {
        $files[$file] = $file;
      }
    }
    $ms = (string) $this->getThemeSetting(self::SETTING_MATERIAL_SYMBOLS);
    $msStyles = $this->dataProvider->getMaterialSymbolsStyles();
    if (isset($msStyles[$ms]['local_css'])
      && (bool) $this->getThemeSetting(self::SETTING_MATERIAL_SYMBOLS_LOCAL)
      && (bool) $this->getThemeSetting(self::PRELOAD_TOGGLES[self::SETTING_MATERIAL_SYMBOLS_LOCAL])) {
      $file = $this->resolveIconPreloadFile((string) $msStyles[$ms]['local_css'], $ms);
      if ($file !== NULL) {
        $files[$file] = $file;
      }
    }

    return array_values($files);
  }

  /**
   * Resolves an icon font's preload file from its bundled stylesheet.
   *
   * @param string $localCss
   *   The stylesheet file name under assets/ (FontDataProvider local_css).
   * @param string $prefer
   *   A word the wanted file name contains ('solid' for Font Awesome).
   *
   * @return string|null
   *   The module-relative woff2 path, or NULL.
   */
  private function resolveIconPreloadFile(string $localCss, string $prefer): ?string {
    $key = 'icon:' . $localCss . ':' . $prefer;
    if (!array_key_exists($key, $this->preloadCache)) {
      $sheet = dirname(__DIR__, 3) . '/assets/' . $localCss;
      $css = is_file($sheet) ? (string) file_get_contents($sheet) : '';
      $this->preloadCache[$key] = $css === '' ? NULL : FontFacePreloadResolver::resolveIcon($css, $prefer);
    }
    return $this->preloadCache[$key];
  }

  /**
   * Resolves one font's preload file from its bundled @font-face sheet.
   *
   * @param string $fontId
   *   The font id.
   * @param int $weight
   *   The wanted weight.
   *
   * @return string|null
   *   The module-relative woff2 path, or NULL.
   */
  private function resolvePreloadFile(string $fontId, int $weight): ?string {
    $key = $fontId . ':' . $weight;
    if (!array_key_exists($key, $this->preloadCache)) {
      $sheet = dirname(__DIR__, 3) . '/' . FontFacePreloadResolver::faceCssPath($fontId);
      $css = is_file($sheet) ? (string) file_get_contents($sheet) : '';
      $this->preloadCache[$key] = $css === '' ? NULL : FontFacePreloadResolver::resolve($css, $weight);
    }
    return $this->preloadCache[$key];
  }

  /**
   * Determines whether any font is loaded externally from Google Fonts.
   *
   * Mirrors attachGoogleFonts(): a font is external when its category does
   * not load locally, or local files are unavailable for it. Custom import
   * URLs also contact Google Fonts.
   *
   * @return bool
   *   TRUE if the page will connect to Google Fonts.
   */
  private function usesExternalGoogleFonts(): bool {
    $importKeys = [
      self::SETTING_IMPORT_URL_1,
      self::SETTING_IMPORT_URL_2,
      self::SETTING_IMPORT_URL_3,
    ];
    foreach ($importKeys as $key) {
      if (!empty($this->getThemeSetting($key))) {
        return TRUE;
      }
    }

    foreach ($this->getSelectedFonts() as $fontSetting => $fontInfo) {
      // @phpstan-ignore function.alreadyNarrowedType
      if (!is_string($fontSetting)) {
        continue;
      }
      $fontId = $this->extractFontId($fontSetting);
      if ($fontId === NULL) {
        continue;
      }
      $category = $fontInfo['category'];
      $loadLocally = $this->wantsLocal($fontInfo);
      $useLocal = $loadLocally
        && $this->dataProvider->hasLocalSupport($fontId, $category);
      if (!$useLocal) {
        return TRUE;
      }
    }

    return FALSE;
  }

  /**
   * Attaches Google Font libraries.
   *
   * @param array<string, mixed> $attachments
   *   The page attachments array.
   */
  private function attachGoogleFonts(array &$attachments): void {
    $fonts = $this->getSelectedFonts();

    foreach ($fonts as $fontSetting => $fontInfo) {
      // @phpstan-ignore function.alreadyNarrowedType
      if (!is_string($fontSetting)) {
        continue;
      }
      $category = $fontInfo['category'];

      // Extract font ID from setting value (remove 'apex-' prefix).
      $fontId = $this->extractFontId($fontSetting);
      if ($fontId === NULL) {
        continue;
      }

      // Determine if this font should load locally based on its category.
      $loadLocally = $this->wantsLocal($fontInfo);
      $useLocal = $loadLocally && $this->dataProvider->hasLocalSupport($fontId, $category);

      // Build library name.
      $libraryName = $this->buildLibraryName($fontId, $category, !$useLocal);

      $attachments['#attached']['library'][] = 'apex_font/' . $libraryName;
    }
  }

  /**
   * Attaches the Font Awesome library, local or CDN.
   *
   * @param array<string, mixed> $attachments
   *   The page attachments array.
   */
  private function attachFontAwesome(array &$attachments): void {
    $version = (string) $this->getThemeSetting(self::SETTING_FONT_AWESOME);

    if ($version === '' || $version === 'none') {
      return;
    }

    if (!isset($this->dataProvider->getFontAwesomeVersions()[$version])) {
      return;
    }

    $local = (bool) $this->getThemeSetting(self::SETTING_FONT_AWESOME_LOCAL);
    $suffix = $local ? '-in' : '-ex';
    $attachments['#attached']['library'][] = 'apex_font/font-awesome-' . $version . $suffix;
  }

  /**
   * Attaches the selected Material Symbols style, local or CDN.
   *
   * @param array<string, mixed> $attachments
   *   The page attachments array.
   */
  private function attachMaterialSymbols(array &$attachments): void {
    $style = (string) $this->getThemeSetting(self::SETTING_MATERIAL_SYMBOLS);

    if ($style === '' || $style === 'none') {
      return;
    }

    if (!isset($this->dataProvider->getMaterialSymbolsStyles()[$style])) {
      return;
    }

    $local = (bool) $this->getThemeSetting(self::SETTING_MATERIAL_SYMBOLS_LOCAL);
    $suffix = $local ? '-in' : '-ex';
    $attachments['#attached']['library'][] = 'apex_font/material-symbols-' . $style . $suffix;
  }

  /**
   * {@inheritdoc}
   */
  public function isAllowedFontImportUrl(string $url): bool {
    return $this->validateGoogleFontsUrl($url) !== NULL;
  }

  /**
   * Attaches custom import fonts.
   *
   * Supports up to 3 custom Google Fonts import URLs.
   *
   * @param array<string, mixed> $attachments
   *   The page attachments array.
   */
  private function attachImportFont(array &$attachments): void {
    $importSettings = [
      self::SETTING_IMPORT_URL_1 => 'apex_font_import_1',
      self::SETTING_IMPORT_URL_2 => 'apex_font_import_2',
      self::SETTING_IMPORT_URL_3 => 'apex_font_import_3',
    ];

    foreach ($importSettings as $settingKey => $headKey) {
      // @phpstan-ignore function.alreadyNarrowedType
      if (!is_string($settingKey)) {
        continue;
      }
      $importUrl = $this->getThemeSetting($settingKey);

      if (empty($importUrl)) {
        continue;
      }

      // Validate URL for security.
      $validatedUrl = $this->validateGoogleFontsUrl((string) $importUrl);
      if ($validatedUrl === NULL) {
        continue;
      }

      // Add as a link element in the head with crossorigin for CORS.
      $attachments['#attached']['html_head'][] = [
        [
          '#tag' => 'link',
          '#attributes' => [
            'rel' => 'stylesheet',
            'href' => $validatedUrl,
            'crossorigin' => 'anonymous',
          ],
        ],
        $headKey,
      ];
    }
  }

  /**
   * Validates and sanitizes a Google Fonts URL.
   *
   * Ensures the URL:
   * - Starts with https://fonts.googleapis.com/ or https://fonts.gstatic.com/
   * - Contains no JavaScript or data URIs
   * - Is a valid URL format.
   *
   * @param string $url
   *   The URL to validate.
   *
   * @return string|null
   *   The validated URL, or NULL if invalid.
   */
  private function validateGoogleFontsUrl(string $url): ?string {
    $url = trim($url);

    if (empty($url)) {
      return NULL;
    }

    // Must be HTTPS and start with Google Fonts domains.
    $allowedPrefixes = [
      'https://fonts.googleapis.com/',
      'https://fonts.gstatic.com/',
    ];

    $isValidDomain = FALSE;
    foreach ($allowedPrefixes as $prefix) {
      if (str_starts_with($url, $prefix)) {
        $isValidDomain = TRUE;
        break;
      }
    }

    if (!$isValidDomain) {
      return NULL;
    }

    // Check for dangerous patterns.
    $dangerousPatterns = [
      '/javascript:/i',
      '/vbscript:/i',
      '/data:/i',
      '/<script/i',
      '/\bon\w+=/i',
    ];

    foreach ($dangerousPatterns as $pattern) {
      if (preg_match($pattern, $url)) {
        return NULL;
      }
    }

    // Validate URL format.
    if (filter_var($url, FILTER_VALIDATE_URL) === FALSE) {
      return NULL;
    }

    return $url;
  }

  /**
   * Extracts font ID from theme setting value.
   *
   * @param string $settingValue
   *   The theme setting value (e.g., 'apex-roboto').
   *
   * @return string|null
   *   The font ID (e.g., 'roboto'), or NULL if invalid.
   */
  private function extractFontId(string $settingValue): ?string {
    if (!str_starts_with($settingValue, 'apex-')) {
      return NULL;
    }

    return substr($settingValue, 5);
  }

  /**
   * Builds a library name for a font.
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
  private function buildLibraryName(string $fontId, string $category, bool $external): string {
    $prefix = $external ? 'gfex' : 'gfin';
    $categoryPrefix =
      FontDataProviderInterface::CATEGORY_LIBRARY_PREFIXES[$category];

    return $prefix . '-' . $categoryPrefix . '-' . $fontId;
  }

  /**
   * Gets a theme setting value.
   *
   * @param string $key
   *   The setting key.
   *
   * @return mixed
   *   The setting value.
   */
  private function getThemeSetting(string $key): mixed {
    $themeName = $this->themeDetection->getActiveThemeName();
    return $this->themeSettingsProvider->getSetting($key, $themeName);
  }

}
