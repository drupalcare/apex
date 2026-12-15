<?php

declare(strict_types=1);

namespace Drupal\apex_font\Hook;

use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex_font\Service\Font\FontAttacherInterface;
use Drupal\apex_font\Service\Font\FontLibraryBuilderInterface;
use Drupal\apex_font\Service\Font\FontTypographyBuilderInterface;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Extension\ModuleExtensionList;
use Drupal\Core\File\FileUrlGeneratorInterface;
use Drupal\apex\Service\Css\ApexInlineCssInjectorInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;

/**
 * Hook implementations for apex_font module.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class ApexFontHooks {

  use StringTranslationTrait;

  /**
   * CDN domains used by APEX font module for preconnect hints.
   *
   * @var array<string, string>
   *   Keyed by domain, value is the head element key.
   */
  private const CDN_DOMAINS = [
    'https://cdnjs.cloudflare.com' => 'apex_font_preconnect_cdnjs',
    'https://fonts.googleapis.com' => 'apex_font_preconnect_gfonts',
    'https://fonts.gstatic.com' => 'apex_font_preconnect_gstatic',
  ];

  /**
   * Constructs ApexFontHooks.
   *
   * @param \Drupal\apex_font\Service\Font\FontAttacherInterface $fontAttacher
   *   The font attacher service.
   * @param \Drupal\apex_font\Service\Font\FontLibraryBuilderInterface $libraryBuilder
   *   The font library builder service.
   * @param \Drupal\apex\Service\ThemeDetectionServiceInterface $themeDetection
   *   The theme detection service.
   * @param \Drupal\apex_font\Service\Font\FontTypographyBuilderInterface $typographyBuilder
   *   The per-font typography CSS builder.
   * @param \Drupal\apex\Service\Css\ApexInlineCssInjectorInterface $inlineCssInjector
   *   The inline CSS injector service.
   * @param \Drupal\Core\File\FileUrlGeneratorInterface $fileUrlGenerator
   *   The file URL generator, for preload hrefs.
   * @param \Drupal\Core\Extension\ModuleExtensionList $moduleList
   *   The module extension list, for the apex_font path.
   */
  public function __construct(
    private readonly FontAttacherInterface $fontAttacher,
    private readonly FontLibraryBuilderInterface $libraryBuilder,
    private readonly ThemeDetectionServiceInterface $themeDetection,
    private readonly FontTypographyBuilderInterface $typographyBuilder,
    private readonly ApexInlineCssInjectorInterface $inlineCssInjector,
    private readonly FileUrlGeneratorInterface $fileUrlGenerator,
    private readonly ModuleExtensionList $moduleList,
  ) {}

  /**
   * Implements hook_library_info_build().
   *
   * Dynamically generates font library definitions for Google Fonts
   * and Font Awesome. Libraries are cached by Drupal's library system.
   *
   * @return array<string, array<string, mixed>>
   *   Array of library definitions.
   */
  #[Hook('library_info_build')]
  public function libraryInfoBuild(): array {
    return $this->libraryBuilder->buildAllLibraries();
  }

  /**
   * Implements hook_page_attachments().
   *
   * Attaches font libraries based on theme settings with proper cache metadata.
   * Adds preconnect resource hints for CDN domains to speed up loading.
   *
   * @param array<string, mixed> &$attachments
   *   The page attachments array.
   *
   * @param-out array<mixed> $attachments
   */
  #[Hook('page_attachments')]
  public function pageAttachments(array &$attachments): void {
    // Only process for APEX-based themes.
    if (!$this->themeDetection->isApexTheme()) {
      return;
    }

    $themeName = $this->themeDetection->getActiveThemeName();

    // Attach font libraries.
    $this->fontAttacher->attachFonts($attachments);

    // Per-font typography CSS (family, fallback, letter-spacing, line-height
    // adjustment and the utility classes).
    $typographyCss = $this->typographyBuilder->buildTypographyCss();
    if ($typographyCss !== '') {
      $this->inlineCssInjector->inject($attachments, $typographyCss, 'apex_font', 'typography', 'base');
    }

    $this->attachPreconnectHints($attachments);
    $this->attachFontPreloads($attachments);

    // Invalidate when theme settings change; vary by theme.
    $cacheMetadata = new CacheableMetadata();
    $cacheMetadata->addCacheTags([
      'config:' . $themeName . '.settings',
    ]);
    $cacheMetadata->addCacheContexts(['theme']);
    CacheableMetadata::createFromRenderArray($attachments)
      ->merge($cacheMetadata)
      ->applyTo($attachments);
  }

  /**
   * Attaches preconnect and dns-prefetch resource hints for CDN domains.
   *
   * Adds <link rel="preconnect"> and <link rel="dns-prefetch"> tags in <head>
   * for CDN domains used by APEX font libraries. This establishes early
   * connections to reduce latency when loading external CSS/JS resources.
   *
   * @param array<string, mixed> $attachments
   *   The page attachments array.
   */
  private function attachPreconnectHints(array &$attachments): void {
    // Only advertise origins the current configuration actually connects to,
    // so an unused third-party CDN is never disclosed in the page head.
    $activeDomains = $this->fontAttacher->getActiveCdnDomains();

    foreach (self::CDN_DOMAINS as $domain => $headKey) {
      if (!in_array($domain, $activeDomains, TRUE)) {
        continue;
      }
      // Preconnect: DNS + TCP + TLS in advance.
      $attachments['#attached']['html_head'][] = [
        [
          '#type' => 'html_tag',
          '#tag' => 'link',
          '#attributes' => [
            'rel' => 'preconnect',
            'href' => $domain,
            'crossorigin' => 'anonymous',
          ],
        ],
        $headKey,
      ];

      // DNS-prefetch: fallback for browsers that don't support preconnect.
      $attachments['#attached']['html_head'][] = [
        [
          '#type' => 'html_tag',
          '#tag' => 'link',
          '#attributes' => [
            'rel' => 'dns-prefetch',
            'href' => $domain,
          ],
        ],
        $headKey . '_dns',
      ];
    }
  }

  /**
   * Attaches <link rel="preload"> for each opted-in locally served font.
   *
   * Head links only (second element FALSE): no HTTP Link header, so a cached
   * response never advertises a file the page no longer uses. crossorigin is
   * required for font preloads even on the same origin, or the browser
   * fetches the file twice. Cacheability is the theme settings tag added by
   * pageAttachments(), which covers every `font__*_preload_on` and font key.
   *
   * @param array<string, mixed> $attachments
   *   The page attachments array.
   */
  private function attachFontPreloads(array &$attachments): void {
    $files = $this->fontAttacher->getPreloadFiles();
    if ($files === []) {
      return;
    }
    $modulePath = $this->moduleList->getPath('apex_font');
    foreach ($files as $file) {
      $attachments['#attached']['html_head_link'][] = [
        [
          'rel' => 'preload',
          'href' => $this->fileUrlGenerator->generateString($modulePath . '/' . $file),
          'as' => 'font',
          'type' => 'font/woff2',
          'crossorigin' => 'anonymous',
        ],
        FALSE,
      ];
    }
  }

  /**
   * Implements hook_help().
   *
   * @param string $route_name
   *   The route name.
   * @param \Drupal\Core\Routing\RouteMatchInterface $route_match
   *   The current route match.
   *
   * @return string
   *   The help text, or empty string.
   */
  #[Hook('help')]
  public function help(string $route_name, RouteMatchInterface $route_match): string {
    if ($route_name === 'help.page.apex_font') {
      return '<p>' . $this->t('Manages web fonts for the APEX theme. Add Google Fonts or other font libraries and configure typography under Appearance → Settings → Libraries & Fonts.') . '</p>';
    }
    return '';
  }

}
