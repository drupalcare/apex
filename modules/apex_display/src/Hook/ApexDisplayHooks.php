<?php

declare(strict_types=1);

namespace Drupal\apex_display\Hook;

use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex_display\Service\Display\RegionVisibilityInterface;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Extension\ExtensionPathResolver;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Path\PathMatcherInterface;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;

/**
 * Hook implementations for apex_display module.
 *
 * This class uses Drupal 11.1+ OOP hooks with autowired dependency injection.
 * Classes in src/Hook/ are auto-discovered - no service registration needed.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class ApexDisplayHooks {

  use StringTranslationTrait;

  /**
   * Constructs ApexDisplayHooks.
   *
   * @param \Drupal\apex\Service\ThemeDetectionServiceInterface $themeDetection
   *   The theme detection service.
   * @param \Drupal\apex_display\Service\Display\RegionVisibilityInterface $regionVisibility
   *   The region visibility service.
   * @param \Drupal\Core\Path\PathMatcherInterface $pathMatcher
   *   The path matcher service.
   * @param \Drupal\Core\Extension\ExtensionPathResolver $extensionPathResolver
   *   Resolves extension filesystem paths.
   * @param \Drupal\Core\Extension\ThemeSettingsProvider $themeSettingsProvider
   *   The theme settings provider.
   */
  public function __construct(
    private readonly ThemeDetectionServiceInterface $themeDetection,
    private readonly RegionVisibilityInterface $regionVisibility,
    private readonly PathMatcherInterface $pathMatcher,
    private readonly ExtensionPathResolver $extensionPathResolver,
    private readonly ThemeSettingsProvider $themeSettingsProvider,
  ) {}

  /**
   * Implements hook_preprocess_html().
   *
   * Passes display enhancement settings to html.html.twig for lazy
   * library loading.
   *
   * @param array<string, mixed> &$variables
   *   The template variables array.
   *
   * @param-out array<mixed> $variables
   */
  #[Hook('preprocess_html')]
  public function preprocessHtml(array &$variables): void {
    if (!$this->themeDetection->isApexTheme()) {
      return;
    }

    $themeName = $this->themeDetection->getActiveThemeName();
    $fileExtensionsOn = (bool) $this->themeSettingsProvider
      ->getSetting('display__file_extensions_on', $themeName);
    $variables['display_file_extensions'] = $fileExtensionsOn;
    $clickableOn = (bool) $this->themeSettingsProvider
      ->getSetting('display__clickable_images_on', $themeName);
    $variables['display_clickable_images'] = $clickableOn;

    $cacheMetadata = new CacheableMetadata();
    $cacheMetadata->addCacheTags(['config:' . $themeName . '.settings']);
    $cacheMetadata->addCacheContexts(['theme']);
    CacheableMetadata::createFromRenderArray($variables)
      ->merge($cacheMetadata)
      ->applyTo($variables);

    // Pass module path to JS for file icon resolution.
    if ($fileExtensionsOn) {
      $modulePath = '/' . $this->extensionPathResolver->getPath('module', 'apex_display');
      $variables['#attached']['drupalSettings']['apex_display']['modulePath'] = $modulePath;
    }
  }

  /**
   * Implements hook_preprocess_page().
   *
   * Adds boolean visibility variables for regions.
   *
   * @param array<string, mixed> &$variables
   *   The template variables array.
   *
   * @param-out array<mixed> $variables
   */
  #[Hook('preprocess_page')]
  public function preprocessPage(array &$variables): void {
    if (!$this->themeDetection->isApexTheme()) {
      return;
    }

    $isFront = $this->pathMatcher->isFrontPage();

    $visibilityStatus = $this->regionVisibility->getRegionVisibilityStatus($isFront);

    // Booleans let templates conditionally wrap region groups.
    $variables['show_top_region'] = $visibilityStatus['show_top_region'];
    $variables['show_bottom_region'] = $visibilityStatus['show_bottom_region'];
    $variables['show_footer_region'] = $visibilityStatus['show_footer_region'];
    $variables['show_highlight_region'] = $visibilityStatus['show_highlight_region'];
    $variables['show_hero_region'] = $visibilityStatus['show_hero_region'];

    // Removing hidden regions' render arrays is what enforces visibility and
    // avoids empty wrapper markup; the booleans are only a convenience.
    foreach ($this->regionVisibility->getHiddenRegions($isFront) as $region) {
      unset($variables['page'][$region]);
    }

    // Visibility depends on theme settings and the front-page status.
    $themeName = $this->themeDetection->getActiveThemeName();
    $cacheMetadata = new CacheableMetadata();
    $cacheMetadata->addCacheTags(['config:' . $themeName . '.settings']);
    $cacheMetadata->addCacheContexts(['theme', 'url.path.is_front']);
    CacheableMetadata::createFromRenderArray($variables)
      ->merge($cacheMetadata)
      ->applyTo($variables);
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
    if ($route_name === 'help.page.apex_display') {
      return '<p>' . $this->t('Controls visibility of top, bottom, footer, and highlight regions for the APEX theme (e.g. hide on front page). Configure under Appearance → Settings.') . '</p>';
    }
    return '';
  }

}
