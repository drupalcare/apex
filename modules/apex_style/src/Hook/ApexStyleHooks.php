<?php

declare(strict_types=1);

namespace Drupal\apex_style\Hook;

use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex_style\ApexStyleDefaults;
use Drupal\apex_style\Service\Style\AdminBarOffsetInterface;
use Drupal\apex_style\Service\Style\RegionStyleInterface;
use Drupal\apex_style\Service\Style\StylePreprocessorInterface;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Path\CurrentPathStack;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\apex\Service\Css\ApexInlineCssInjectorInterface;

/**
 * Hook implementations for apex_style module.
 *
 * This class uses Drupal 11.1+ OOP hooks with autowired dependency injection.
 * Classes in src/Hook/ are auto-discovered - no service registration needed.
 *
 * Preprocess logic is delegated to StylePreprocessorInterface for
 * single responsibility and testability.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class ApexStyleHooks {

  use StringTranslationTrait;

  /**
   * Feature libraries that require high weight to override theme CSS.
   *
   * Conditionally attached; weight 900 overrides theme styles without
   * !important. Header layout uses dynamic header-layout-* libraries instead.
   */
  private const FEATURE_LIBRARIES = [
    'login-centered',
    'flip-header-menu',
    'title-align',
    'reading-mode',
    'region-alignment',
    'region-valign',
    'nav-sticky',
    'header-sticky',
  ];

  /**
   * Constructs ApexStyleHooks.
   *
   * @param \Drupal\apex_style\Service\Style\RegionStyleInterface $regionStyle
   *   The region style service.
   * @param \Drupal\apex\Service\ThemeDetectionServiceInterface $themeDetection
   *   The theme detection service.
   * @param \Drupal\Core\Path\CurrentPathStack $currentPath
   *   The current path service.
   * @param \Drupal\apex\Service\Css\ApexInlineCssInjectorInterface $inlineCssInjector
   *   The inline CSS injector service.
   * @param \Drupal\apex_style\Service\Style\StylePreprocessorInterface $stylePreprocessor
   *   The style preprocessor service.
   * @param \Drupal\Core\Extension\ThemeSettingsProvider $themeSettingsProvider
   *   The theme settings provider.
   * @param \Drupal\apex_style\Service\Style\AdminBarOffsetInterface $adminBarOffset
   *   Attaches the admin bar offset script for users with a top admin bar.
   */
  public function __construct(
    private readonly RegionStyleInterface $regionStyle,
    private readonly ThemeDetectionServiceInterface $themeDetection,
    private readonly CurrentPathStack $currentPath,
    private readonly ApexInlineCssInjectorInterface $inlineCssInjector,
    private readonly StylePreprocessorInterface $stylePreprocessor,
    private readonly ThemeSettingsProvider $themeSettingsProvider,
    private readonly AdminBarOffsetInterface $adminBarOffset,
  ) {}

  /**
   * Implements hook_library_info_alter().
   *
   * Sets weight 900 on feature libraries so they override theme CSS
   * without needing !important declarations.
   *
   * @param array<string, mixed> &$libraries
   *   The library definitions array.
   * @param string $extension
   *   The extension name (module or theme).
   */
  #[Hook('library_info_alter')]
  public function libraryInfoAlter(array &$libraries, string $extension): void {
    if ($extension !== 'apex_style') {
      return;
    }

    foreach (self::FEATURE_LIBRARIES as $libraryName) {
      if (!isset($libraries[$libraryName])) {
        continue;
      }

      // Update CSS weight in each category (component, layout, theme, etc.).
      foreach (['base', 'layout', 'component', 'state', 'theme'] as $category) {
        if (!isset($libraries[$libraryName]['css'][$category])) {
          continue;
        }

        foreach ($libraries[$libraryName]['css'][$category] as $file => $options) {
          // Move to 'theme' category with weight 900 for proper override.
          unset($libraries[$libraryName]['css'][$category][$file]);
          $libraries[$libraryName]['css']['theme'][$file] = is_array($options)
            ? array_merge(array_diff_key($options, ['weight' => TRUE]), ['apex_weight' => 900])
            : ['apex_weight' => 900];
        }

        // Remove empty category.
        if (empty($libraries[$libraryName]['css'][$category])) {
          unset($libraries[$libraryName]['css'][$category]);
        }
      }
    }
  }

  /**
   * Implements hook_library_info_build().
   *
   * Builds one header layout library per layout; only the selected one is
   * attached in Twig.
   *
   * @return array<string, array<string, mixed>>
   *   An array of library definitions.
   */
  #[Hook('library_info_build')]
  public function libraryInfoBuild(): array {
    $libraries = [];

    // Weight 950: after sub-module CSS (900), before region-colors (999).
    $layoutNames = [
      'default', 'nav-center', 'flipped', 'center', 'stacked',
      'default-center', 'default-stacked',
    ];
    foreach ($layoutNames as $name) {
      $libraries['header-layout-' . $name] = [
        'css' => [
          'theme' => [
            'css/header/layout-' . $name . '.css' => ['apex_weight' => 950],
          ],
        ],
      ];
    }

    return $libraries;
  }

  /**
   * Implements hook_css_alter().
   *
   * Ensures apex_style header CSS loads after theme CSS by setting
   * CSS_AGGREGATE_THEME. Weight 950: after sub-module CSS (900) but
   * before schemes (998) and region-colors (999).
   *
   * @param array<string, array<string, mixed>> &$css
   *   The CSS asset array.
   */
  #[Hook('css_alter')]
  public function cssAlter(array &$css): void {
    if (!$this->themeDetection->isApexTheme()) {
      return;
    }

    foreach ($css as $key => $item) {
      if (!isset($item['data']) || !is_string($item['data'])) {
        continue;
      }

      $path = $item['data'];

      // Header layout/responsive: after theme, before region-colors.
      if (str_contains($path, 'apex_style/css/header/')) {
        $css[$key]['group'] = CSS_AGGREGATE_THEME;
        $css[$key]['weight'] = 950;
      }
    }
  }

  /**
   * Implements hook_preprocess_page().
   *
   * Passes CSS classes and feature settings to page template.
   * Border CSS injection is handled by pageAttachmentsAlter() via <style> tag.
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

    $this->stylePreprocessor->processPageVariables($variables);
  }

  /**
   * Implements hook_page_attachments_alter().
   *
   * Attaches style libraries with proper cache metadata.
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

    // Inject region border CSS via <style> tag in <head>.
    // Scoped per container — no inline styles on elements.
    $borderCss = $this->regionStyle->buildBorderCss($themeName);
    if ($borderCss !== '') {
      $attachments['#attached']['library'][] = 'apex_style/region-style';
      $this->inlineCssInjector->inject($attachments, $borderCss, 'apex_style', 'border', 'tokens');
    }

    // Attach centered login library on login/register/password/reset pages.
    // An unset key is the owner default (rule 34): the verticals seed none.
    if ($this->setting('style__login_centered_on', $themeName)
      ?? ApexStyleDefaults::LOGIN_CENTERED) {
      $currPath = $this->currentPath->getPath();
      $currPath = ltrim($currPath, '/');
      $isUserAuthPage = in_array($currPath, ['user/login', 'user/register', 'user/password'], TRUE)
        || str_starts_with($currPath, 'user/reset/');
      if ($isUserAuthPage) {
        $attachments['#attached']['library'][] = 'apex_style/login-centered';
      }
    }

    // Attach flip header menu library if enabled.
    if ($this->setting('style__flip_header_menu_on', $themeName)) {
      $attachments['#attached']['library'][] = 'apex_style/flip-header-menu';
    }

    // Attach page title alignment library if not default (left).
    $titleAlign = $this->setting(
      'style__title_align',
      $themeName,
    ) ?? ApexStyleDefaults::TITLE_ALIGN;

    if ($titleAlign !== ApexStyleDefaults::TITLE_ALIGN) {
      $attachments['#attached']['library'][] = 'apex_style/title-align';
    }

    // Sticky navigation, with or without the flipped header/menu order. When
    // both are on, nav-sticky.css re-asserts `position: sticky` over the flip
    // rule's `position: relative` by specificity, not by attach order.
    $stickyOn = (bool) ($this->setting('style__nav_sticky_on', $themeName)
      ?? ApexStyleDefaults::NAV_STICKY);
    if ($stickyOn) {
      $attachments['#attached']['library'][] = 'apex_style/nav-sticky';
    }

    // Sticky header. The class it styles is printed by apex_theme's
    // _header.html.twig only while the Primary Navigation region is empty, so
    // attaching on a page whose menu region has content styles nothing.
    $headerStickyOn = (bool) ($this->setting('style__header_sticky_on', $themeName)
      ?? ApexStyleDefaults::HEADER_STICKY);
    if ($headerStickyOn) {
      $attachments['#attached']['library'][] = 'apex_style/header-sticky';
    }

    // A sticky nav or header sticks below a top admin bar. The script that
    // measures the bar goes only to users who can have one.
    if ($stickyOn || $headerStickyOn) {
      $this->adminBarOffset->attach($attachments);
    }

    // Attach region alignment library only when a non-default alignment exists.
    if ($this->regionStyle->hasNonDefaultAlignment()) {
      $attachments['#attached']['library'][] = 'apex_style/region-alignment';
    }

    // Attach region vertical alignment library only when non-default.
    if ($this->regionStyle->hasNonDefaultVerticalAlignment()) {
      $attachments['#attached']['library'][] = 'apex_style/region-valign';
    }

    // Inject reading mode width CSS variable if any content types are enabled.
    $readingModeEnabled = $this->setting(
      'style__reading_mode_list',
      $themeName,
    ) ?? [];
    $readingModeEnabled = array_filter($readingModeEnabled);
    if (!empty($readingModeEnabled)) {
      $readingWidth = (int) ($this->setting(
        'style__reading_mode_width',
        $themeName,
      ) ?? ApexStyleDefaults::READING_MODE_WIDTH);
      $css = '.apex-style-reading-mode{--apex-style-reading-width:'
        . $readingWidth . 'ch}';
      $this->inlineCssInjector->inject($attachments, $css, 'apex_style', 'reading', 'base');
    }

    // Add cache metadata so pages are invalidated when theme settings change.
    $cacheMetadata = new CacheableMetadata();
    $cacheMetadata->addCacheTags(['config:' . $themeName . '.settings']);
    $cacheMetadata->addCacheContexts(['theme', 'url.path']);
    CacheableMetadata::createFromRenderArray($attachments)
      ->merge($cacheMetadata)
      ->applyTo($attachments);
  }

  /**
   * Implements hook_preprocess_node().
   *
   * Adds reading mode class and library if enabled for the content type.
   * Only applies to full view mode to avoid affecting teasers
   * and other displays.
   *
   * @param array<string, mixed> &$variables
   *   The template variables array.
   *
   * @param-out array<mixed> $variables
   */
  #[Hook('preprocess_node')]
  public function preprocessNode(array &$variables): void {
    if (!$this->themeDetection->isApexTheme()) {
      return;
    }

    $this->stylePreprocessor->processNodeVariables($variables);
  }

  /**
   * Implements hook_preprocess_html().
   *
   * Adds body classes for style features.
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

    $this->stylePreprocessor->processHtmlVariables($variables);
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
    if ($route_name === 'help.page.apex_style') {
      return '<p>' . $this->t('Adds style options for the APEX theme: header layout, sticky nav, and other display features. Configure under Appearance → Settings.') . '</p>';
    }
    return '';
  }

  /**
   * Reads a style theme setting for the given theme.
   *
   * @param string $key
   *   The theme-settings key.
   * @param string $themeName
   *   The theme machine name.
   *
   * @return mixed
   *   The stored setting value, or NULL when unset.
   */
  private function setting(string $key, string $themeName): mixed {
    return $this->themeSettingsProvider->getSetting($key, $themeName);
  }

}
