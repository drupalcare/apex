<?php

declare(strict_types=1);

namespace Drupal\apex_region_backgrounds\Hook;

use Drupal\apex\Service\Css\ApexCssFileManagerInterface;
use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex_region_backgrounds\Service\RegionBackground\RegionBackgroundCssServiceInterface;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Hook\Attribute\Hook;

/**
 * Hook implementations for the apex_region_backgrounds module.
 *
 * Wires three OOP hooks:
 * - `hook_config_schema_info_alter` adds one flat key per region and property to
 *   `apex_theme.settings` so new per-region background overrides
 *   pass Drupal's config schema validation without shipping a
 *   static schema YAML.
 * - `hook_library_info_alter` swaps the placeholder CSS library
 *   file for the generated `region-backgrounds.css` once it exists.
 * - `hook_page_attachments_alter` attaches the library and applies
 *   the required cache metadata to front-end pages.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ApexRegionBackgroundsHooks {

  /**
   * Constructs ApexRegionBackgroundsHooks.
   *
   * @param \Drupal\apex\Service\ThemeDetectionServiceInterface $themeDetection
   *   Theme detection service.
   * @param \Drupal\apex_region_backgrounds\Service\RegionBackground\RegionBackgroundCssServiceInterface $cssGenerator
   *   The CSS generator service.
   * @param \Drupal\apex\Service\Css\ApexCssFileManagerInterface $assets
   *   Owns how a generated asset is registered and pinned.
   */
  public function __construct(
    private readonly ThemeDetectionServiceInterface $themeDetection,
    private readonly RegionBackgroundCssServiceInterface $cssGenerator,
    private readonly ApexCssFileManagerInterface $assets,
  ) {}

  /**
   * Implements hook_library_info_alter().
   *
   * Swaps the placeholder CSS entry on the `region-backgrounds` library for
   * the generated file's stream URI. The swap belongs to
   * `ApexCssFileManagerInterface::registerCss()`; this hook supplies the
   * library, the placeholder and weight 1000.
   *
   * @param array<string, mixed> $libraries
   *   All registered libraries for the extension.
   * @param string $extension
   *   The module or theme name that registered them.
   */
  #[Hook('library_info_alter')]
  public function libraryInfoAlter(
    array &$libraries,
    string $extension,
  ): void {
    if ($extension !== 'apex_region_backgrounds') {
      return;
    }
    $this->assets->registerCss(
      $libraries,
      'region-backgrounds',
      'css/region-backgrounds-placeholder.css',
      $this->cssGenerator->getCssAssetUri(),
      1000,
    );
  }

  /**
   * Implements hook_css_alter().
   *
   * Pins the generated style sheet to the theme group with weight 1000 so it
   * loads after region-colors (weight 999) and every static theme/module CSS;
   * see `ApexCssFileManagerInterface::pin()`.
   *
   * @param array<string, array<string, mixed>> $css
   *   All CSS items keyed by file path, passed by reference.
   */
  #[Hook('css_alter')]
  public function cssAlter(array &$css): void {
    if (!$this->themeDetection->isApexTheme()) {
      return;
    }
    $this->assets->pin($css, $this->cssGenerator->getCssAssetUri(), 1000);
  }

  /**
   * Implements hook_page_attachments_alter().
   *
   * @param array<string, mixed> $attachments
   *   The page attachments array, passed by reference.
   *
   * @param-out array<mixed> $attachments
   */
  #[Hook('page_attachments_alter')]
  public function pageAttachmentsAlter(array &$attachments): void {
    if (!$this->themeDetection->isApexTheme()) {
      return;
    }
    $this->cssGenerator->attach($attachments);

    $cacheMetadata = new CacheableMetadata();
    $cacheMetadata->addCacheTags([
      'config:' . $this->themeDetection->getActiveThemeName()
      . '.settings',
    ]);
    $cacheMetadata->addCacheContexts(['theme']);
    CacheableMetadata::createFromRenderArray($attachments)
      ->merge($cacheMetadata)
      ->applyTo($attachments);
  }

}
