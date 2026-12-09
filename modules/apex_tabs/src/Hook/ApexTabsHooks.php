<?php

declare(strict_types=1);

namespace Drupal\apex_tabs\Hook;

use Drupal\apex_tabs\ApexTabsDefaults;
use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\Template\Attribute;
use Drupal\Core\Url;

/**
 * Hook implementations for apex_tabs module.
 *
 * Adds tab style modifier classes and per-tab-type detection from theme
 * settings.
 *
 * @package Drupal\apex_tabs\Hook
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ApexTabsHooks {

  /**
   * Constructs ApexTabsHooks.
   *
   * @param \Drupal\apex\Service\ThemeDetectionServiceInterface $themeDetection
   *   The theme detection service.
   * @param \Drupal\Core\Extension\ThemeSettingsProvider $themeSettingsProvider
   *   The theme settings provider.
   */
  public function __construct(
    private readonly ThemeDetectionServiceInterface $themeDetection,
    private readonly ThemeSettingsProvider $themeSettingsProvider,
  ) {}

  /**
   * Implements hook_preprocess_menu_local_tasks().
   *
   * Adds style modifier classes and alignment to primary and secondary
   * tab containers. Passes variables to templates for lazy library loading.
   *
   * @param array<string, mixed> $variables
   *   The preprocess variables.
   *
   * @param-out array<mixed> $variables
   */
  #[Hook('preprocess_menu_local_tasks')]
  public function preprocessMenuLocalTasks(array &$variables): void {
    // A module hook runs for every theme, so the APEX guard is the module's
    // job, not the template's.
    if (!$this->themeDetection->isApexTheme()) {
      return;
    }

    $themeName = $this->themeDetection->getActiveThemeName();

    // Each becomes a CSS class, and the styles also become
    // `attach_library('apex_tabs/<style>')` calls in the theme's template, so
    // an unrecognized keyword would render a class with no style sheet.
    // ApexTabsDefaults::keyword() is the allowlist.
    $style = ApexTabsDefaults::keyword(
      'tabs__style_value',
      $this->themeSettingsProvider->getSetting('tabs__style_value', $themeName),
    );
    $secondaryStyle = ApexTabsDefaults::keyword(
      'tabs__secondary_style_value',
      $this->themeSettingsProvider->getSetting('tabs__secondary_style_value', $themeName),
    );
    $align = ApexTabsDefaults::keyword(
      'tabs__align_value',
      $this->themeSettingsProvider->getSetting('tabs__align_value', $themeName),
    );

    $primaryClasses = ['apex-tabs--' . $style];
    $secondaryClasses = ['apex-tabs--' . $secondaryStyle];

    if ($align !== ApexTabsDefaults::ALIGN) {
      $alignClass = 'apex-tabs--align-' . $align;
      $primaryClasses[] = $alignClass;
      $secondaryClasses[] = $alignClass;
    }

    // Attribute objects, not raw class arrays: the template calls ->addClass()
    // on these to fold in its structural classes, as core does.
    $variables['primary_attributes'] = (new Attribute())->addClass($primaryClasses);
    $variables['secondary_attributes'] = (new Attribute())->addClass($secondaryClasses);
    $variables['apex_tabs_has_style'] = TRUE;
    $variables['apex_tabs_primary_style'] = $style;
    $variables['apex_tabs_secondary_style'] = $secondaryStyle;
    $variables['apex_tabs_has_align'] = $align !== ApexTabsDefaults::ALIGN;

    // Add cache metadata for theme settings dependency.
    $cacheMetadata = new CacheableMetadata();
    $cacheMetadata->addCacheTags(['config:' . $themeName . '.settings']);
    $cacheMetadata->addCacheContexts(['theme']);
    CacheableMetadata::createFromRenderArray($variables)
      ->merge($cacheMetadata)
      ->applyTo($variables);
  }

  /**
   * Implements hook_preprocess_menu_local_task().
   *
   * Detects tab type from route and sets the tab_type variable
   * used by the template for per-tab-type classes and icons.
   *
   * @param array<string, mixed> $variables
   *   The preprocess variables.
   */
  #[Hook('preprocess_menu_local_task')]
  public function preprocessMenuLocalTask(array &$variables): void {
    if (!$this->themeDetection->isApexTheme()) {
      return;
    }

    $variables['tab_type'] = $this->detectTabType($variables);
  }

  /**
   * Implements hook_help().
   *
   * @param string $route_name
   *   The route name of the help page.
   * @param \Drupal\Core\Routing\RouteMatchInterface $route_match
   *   The current route match.
   *
   * @return string
   *   The help page content, or an empty string.
   */
  #[Hook('help')]
  public function help(string $route_name, RouteMatchInterface $route_match): string {
    if ($route_name === 'help.page.apex_tabs') {
      return '<p>Provides configurable visual styles for Drupal local task tabs with color-coded tab type detection. Configure under Appearance &rarr; Settings.</p>'
        . '<ul>'
        . '<li>Multiple tab styles: default, pills, underline, minimal, boxed, and more</li>'
        . '<li>Independent primary and secondary tab style selection</li>'
        . '<li>Configurable tab alignment (start, justify, end)</li>'
        . '<li>Automatic per-tab-type icons and color coding (view, edit, delete, revisions)</li>'
        . '</ul>';
    }
    return '';
  }

  /**
   * Detects the tab type from the link URL.
   *
   * Supported tab types:
   * - view: Canonical/view page
   * - edit: Edit form
   * - delete: Delete form
   * - revisions: Revision history
   * - clone: Entity clone (entity_clone module)
   * - translate: Translation overview (content_translation module)
   * - devel: Devel tools (devel module)
   * - layout: Layout builder (layout_builder module)
   * - login: User login page
   * - register: User registration page
   * - reset-password: Password reset page.
   *
   * @param array<string, mixed> $variables
   *   The preprocess variables array.
   *
   * @return string|null
   *   The tab type or NULL if unknown.
   */
  private function detectTabType(array $variables): ?string {
    $link = $variables['link'] ?? [];
    if (empty($link['#url'])) {
      return NULL;
    }

    $url = $link['#url'];

    // Try to get route name first (most reliable).
    if ($url instanceof Url && $url->isRouted()) {
      $routeName = $url->getRouteName();

      // User authentication tabs (must check before generic patterns).
      if ($routeName === 'user.login') {
        return 'login';
      }
      if ($routeName === 'user.register') {
        return 'register';
      }
      if ($routeName === 'user.pass') {
        return 'reset-password';
      }
      if (str_contains($routeName, '.clone') || str_contains($routeName, '_clone')) {
        return 'clone';
      }
      if (str_contains($routeName, '.content_translation') || str_contains($routeName, '_translation')) {
        return 'translate';
      }
      if (str_contains($routeName, '.devel') || str_contains($routeName, '_devel')) {
        return 'devel';
      }
      if (str_contains($routeName, 'layout_builder') || str_contains($routeName, '.layout')) {
        return 'layout';
      }
      if (str_contains($routeName, '.edit') || str_contains($routeName, '_edit')) {
        return 'edit';
      }
      if (str_contains($routeName, '.delete') || str_contains($routeName, '_delete')) {
        return 'delete';
      }
      if (str_contains($routeName, '.revision') || str_contains($routeName, '_revision')) {
        return 'revisions';
      }
      if (str_contains($routeName, '.canonical') || str_contains($routeName, '.view')) {
        return 'view';
      }
    }

    // Fallback: check URL path.
    try {
      $path = $url instanceof Url ? $url->toString() : (string) $url;

      if (str_ends_with($path, '/user/login') || $path === '/user/login') {
        return 'login';
      }
      if (str_ends_with($path, '/user/register') || $path === '/user/register') {
        return 'register';
      }
      if (str_ends_with($path, '/user/password') || $path === '/user/password') {
        return 'reset-password';
      }
      if (str_contains($path, '/clone')) {
        return 'clone';
      }
      if (str_contains($path, '/translations') || str_contains($path, '/translate')) {
        return 'translate';
      }
      if (str_contains($path, '/devel')) {
        return 'devel';
      }
      if (str_contains($path, '/layout')) {
        return 'layout';
      }
      if (str_contains($path, '/edit')) {
        return 'edit';
      }
      if (str_contains($path, '/delete')) {
        return 'delete';
      }
      if (str_contains($path, '/revision')) {
        return 'revisions';
      }
    }
    catch (\Exception) {
      // URL generation failed.
    }

    return NULL;
  }

}
