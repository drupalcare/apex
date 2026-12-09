<?php

declare(strict_types=1);

namespace Drupal\apex_injector\Hook;

use Drupal\apex\Service\Css\ApexCssFileManagerInterface;
use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex_injector\Service\Injector\InjectorAttacherInterface;
use Drupal\apex_injector\Service\Injector\InjectorFileManagerInterface;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;

/**
 * Hook implementations for apex_injector module.
 *
 * File-based architecture:
 * - Code content read from files (public://apex_injector/)
 * - Enable flags stored in theme settings
 * - Files written only on form submit, not on page load.
 *
 * This class uses Drupal 11.1+ OOP hooks with autowired dependency injection.
 * Classes in src/Hook/ are auto-discovered - no service registration needed.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class ApexInjectorHooks {

  use StringTranslationTrait;

  /**
   * Constructs ApexInjectorHooks.
   *
   * @param \Drupal\apex\Service\ThemeDetectionServiceInterface $themeDetection
   *   The theme detection service.
   * @param \Drupal\apex_injector\Service\Injector\InjectorAttacherInterface $attacher
   *   The injector attacher service.
   * @param \Drupal\apex_injector\Service\Injector\InjectorFileManagerInterface $fileManager
   *   The file manager service.
   * @param \Drupal\apex\Service\Css\ApexCssFileManagerInterface $assets
   *   Owns how a generated asset is registered and pinned.
   */
  public function __construct(
    private readonly ThemeDetectionServiceInterface $themeDetection,
    private readonly InjectorAttacherInterface $attacher,
    private readonly InjectorFileManagerInterface $fileManager,
    private readonly ApexCssFileManagerInterface $assets,
  ) {}

  /**
   * Implements hook_page_attachments_alter().
   *
   * Attaches custom CSS and JavaScript based on theme settings.
   * Files are read from public://apex_injector/.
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

    // Attach injections from files.
    $this->attacher->attachInjections($attachments, $themeName);

    // Add cache metadata so pages are invalidated when theme settings change.
    $cacheMetadata = new CacheableMetadata();
    $cacheMetadata->addCacheTags(['config:' . $themeName . '.settings']);
    $cacheMetadata->addCacheContexts(['theme']);
    CacheableMetadata::createFromRenderArray($attachments)
      ->merge($cacheMetadata)
      ->applyTo($attachments);
  }

  /**
   * Implements hook_library_info_alter().
   *
   * Replaces placeholder files with the generated dynamic CSS and JS.
   * Both swaps belong to `ApexCssFileManagerInterface`; this is the only
   * generator module that also registers a script (::registerJs()).
   *
   * @param array<string, mixed> &$libraries
   *   The library definitions array.
   * @param string $extension
   *   The extension name (module or theme).
   */
  #[Hook('library_info_alter')]
  public function libraryInfoAlter(array &$libraries, string $extension): void {
    if ($extension !== 'apex_injector') {
      return;
    }

    if (!$this->themeDetection->isApexTheme()) {
      return;
    }

    $themeName = $this->themeDetection->getActiveThemeName();

    $this->assets->registerCss(
      $libraries,
      'css-dynamic',
      'css/css-dynamic-placeholder.css',
      $this->fileManager->getDynamicCssAssetUri($themeName),
      950,
    );
    $this->assets->registerJs(
      $libraries,
      'js-dynamic',
      'js/js-dynamic-placeholder.js',
      $this->fileManager->getDynamicJsAssetUri($themeName),
    );
  }

  /**
   * Implements hook_css_alter().
   *
   * Ensures dynamic CSS loads after theme CSS. Weight 950: after sub-module
   * CSS (900) but before schemes (998) and region-colors (999).
   *
   * `::pin()` matches by identity rather than substring, since the `data`
   * value holds a generated URL.
   *
   * @param array<string, array<string, mixed>> &$css
   *   The CSS asset array.
   */
  #[Hook('css_alter')]
  public function cssAlter(array &$css): void {
    if (!$this->themeDetection->isApexTheme()) {
      return;
    }

    $this->assets->pin(
      $css,
      $this->fileManager->getDynamicCssAssetUri($this->themeDetection->getActiveThemeName()),
      950,
    );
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
   *   The help page content, or an empty string.
   */
  #[Hook('help')]
  public function help(string $route_name, RouteMatchInterface $route_match): string {
    if ($route_name === 'help.page.apex_injector') {
      // Must match the accordion's title, "Code Injection".
      return '<p>' . $this->t('Inject custom CSS and JavaScript into the APEX theme. Code is stored in files; enable and configure under Appearance, Settings, Code Injection.') . '</p>';
    }
    return '';
  }

}
