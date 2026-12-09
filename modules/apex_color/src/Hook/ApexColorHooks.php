<?php

declare(strict_types=1);

namespace Drupal\apex_color\Hook;

use Drupal\apex\Service\Css\ApexCssFileManagerInterface;
use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex_color\Service\Color\RegionColorCssServiceInterface;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Hook\Attribute\Hook;

/**
 * Hook implementations for apex_color module.
 *
 * Handles the CSS pipeline: library replacement, CSS aggregation and page
 * attachment. The live editor hooks are in apex_color_editor.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ApexColorHooks {

  /**
   * Constructs ApexColorHooks.
   *
   * @param \Drupal\apex\Service\ThemeDetectionServiceInterface $themeDetection
   *   The theme detection service.
   * @param \Drupal\apex_color\Service\Color\RegionColorCssServiceInterface $cssGenerator
   *   The CSS generator service.
   * @param \Drupal\apex\Service\Css\ApexCssFileManagerInterface $assets
   *   Owns how a generated asset is registered and pinned.
   */
  public function __construct(
    private readonly ThemeDetectionServiceInterface $themeDetection,
    private readonly RegionColorCssServiceInterface $cssGenerator,
    private readonly ApexCssFileManagerInterface $assets,
  ) {}

  /**
   * Implements hook_library_info_alter().
   *
   * Weight 999: region colors load last of the generated style sheets because
   * they override the color scheme. The swap belongs to
   * `ApexCssFileManagerInterface::registerCss()`.
   *
   * @param array<string, mixed> &$libraries
   *   An array of library definitions keyed by library name.
   * @param string $extension
   *   The name of the extension that registered the libraries.
   */
  #[Hook('library_info_alter')]
  public function libraryInfoAlter(
    array &$libraries,
    string $extension,
  ): void {
    if ($extension !== 'apex_color') {
      return;
    }

    if (!$this->themeDetection->isApexTheme()) {
      return;
    }

    $this->assets->registerCss(
      $libraries,
      'region-colors',
      'css/region-colors-placeholder.css',
      $this->cssGenerator->getCssAssetUri(),
      999,
    );
  }

  /**
   * Implements hook_css_alter().
   *
   * The marker lets the Live Editor find this sheet: `js/live-editor.js`
   * swaps or removes it without a reload, and an aggregated sheet has no
   * element of its own. See ::pin() for the cost (one un-aggregated request).
   *
   * @param array<string, array<string, mixed>> &$css
   *   An array of all CSS items keyed by file path.
   */
  #[Hook('css_alter')]
  public function cssAlter(array &$css): void {
    if (!$this->themeDetection->isApexTheme()) {
      return;
    }

    $this->assets->pin(
      $css,
      $this->cssGenerator->getCssAssetUri(),
      999,
      marker: 'region-colors',
    );
  }

  /**
   * Implements hook_page_attachments_alter().
   *
   * Attaches region color CSS with proper cache metadata.
   * The live editor attachment is handled by apex_color_editor.
   *
   * @param array<string, mixed> &$attachments
   *   The page attachments array.
   *
   * @param-out array<mixed> $attachments
   */
  #[Hook('page_attachments_alter')]
  public function pageAttachmentsAlter(array &$attachments): void {
    if (!$this->themeDetection->isApexTheme()) {
      return;
    }

    $themeName = $this->themeDetection->getActiveThemeName();

    $this->cssGenerator->attach($attachments);

    // The style sheet is a pure function of the theme's stored colors, so the
    // theme settings tag invalidates it, and `theme` is a real dimension.
    // There is no `user.permissions` context: nothing here reads a
    // permission, and the permission-gated attachment is apex_color_editor's.
    //
    // Built from the array, not empty: apex_color_editor sets its own
    // contexts and tags on the same array, and a bare `new CacheableMetadata()`
    // would drop them when this hook runs second.
    $cacheMetadata = CacheableMetadata::createFromRenderArray($attachments);
    $cacheMetadata->addCacheTags([
      'config:' . $themeName . '.settings',
    ]);
    $cacheMetadata->addCacheContexts([
      'theme',
    ]);
    $cacheMetadata->applyTo($attachments);
  }

}
