<?php

declare(strict_types=1);

namespace Drupal\apex_a11y\Hook;

use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex_a11y\ApexA11yDefaults;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\StringTranslation\TranslationInterface;
use Drupal\Core\Template\Attribute;

/**
 * Hook implementations for apex_a11y module.
 *
 * Handles:
 * - ARIA landmark attributes for regions
 *   (role="region" with customizable labels)
 * - ARIA label customization for semantic regions (banner, navigation, etc.)
 * - Skip link settings for keyboard navigation
 * - Skip links CSS library attachment.
 *
 * This class uses Drupal 11.1+ OOP hooks with autowired dependency injection.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class ApexA11yHooks {

  /**
   * ARIA landmark configuration for configurable regions.
   *
   * These regions get role="region" when enabled, with customizable labels.
   * Maps attribute variable name =>
   * [enable setting, label setting, default label].
   */
  private const ARIA_REGION_LANDMARKS = [
    'attributes_hero' => [
      'enable' => 'a11y__aria_hero_on',
      'label' => 'a11y__aria_hero_label',
      'default' => 'Hero Section',
    ],
    'attributes_highlight' => [
      'enable' => 'a11y__aria_highlight_on',
      'label' => 'a11y__aria_highlight_label',
      'default' => 'Highlight Section',
    ],
    'attributes_top_container' => [
      'enable' => 'a11y__aria_top_on',
      'label' => 'a11y__aria_top_label',
      'default' => 'Top Section',
    ],
    'attributes_bottom_container' => [
      'enable' => 'a11y__aria_bottom_on',
      'label' => 'a11y__aria_bottom_label',
      'default' => 'Bottom Section',
    ],
    'attributes_footer_container' => [
      'enable' => 'a11y__aria_footer_on',
      'label' => 'a11y__aria_footer_label',
      'default' => 'Footer Section',
    ],
  ];

  /**
   * ARIA label customization for semantic regions.
   *
   * These regions always have proper semantic roles hardcoded in templates,
   * but the aria-label can be customized when enabled via checkbox.
   * Maps template variable name =>
   * [enable setting, label setting, default label].
   */
  private const ARIA_SEMANTIC_LABELS = [
    'aria_label_header' => [
      'enable' => 'a11y__aria_header_on',
      'setting' => 'a11y__aria_header_label',
      'default' => 'Site header',
    ],
    'aria_label_nav_primary' => [
      'enable' => 'a11y__aria_nav_primary_on',
      'setting' => 'a11y__aria_nav_primary_label',
      'default' => 'Main Navigation',
    ],
    'aria_label_nav_footer' => [
      'enable' => 'a11y__aria_nav_footer_on',
      'setting' => 'a11y__aria_nav_footer_label',
      'default' => 'Footer Navigation',
    ],
    'aria_label_nav_offcanvas' => [
      'enable' => 'a11y__aria_nav_offcanvas_on',
      'setting' => 'a11y__aria_nav_offcanvas_label',
      'default' => 'Off-Canvas Navigation',
    ],
    'aria_label_copyright' => [
      'enable' => 'a11y__aria_copyright_on',
      'setting' => 'a11y__aria_copyright_label',
      'default' => 'Site information',
    ],
    'aria_label_main' => [
      'enable' => 'a11y__aria_main_on',
      'setting' => 'a11y__aria_main_label',
      'default' => '',
    ],
    'aria_label_sidebar_first' => [
      'enable' => 'a11y__aria_sidebar_first_on',
      'setting' => 'a11y__aria_sidebar_first_label',
      'default' => 'Sidebar First',
    ],
    'aria_label_sidebar_second' => [
      'enable' => 'a11y__aria_sidebar_second_on',
      'setting' => 'a11y__aria_sidebar_second_label',
      'default' => 'Sidebar Second',
    ],
  ];

  /**
   * Skip link configuration.
   *
   * Maps template variable key => theme setting key.
   */
  private const SKIP_LINKS = [
    'skip_header_content' => 'a11y__skip_header_on',
    'skip_navigation_content' => 'a11y__skip_navigation_on',
    'skip_main_content' => 'a11y__skip_main_on',
    'skip_footer_content' => 'a11y__skip_footer_on',
  ];

  /**
   * Constructs ApexA11yHooks.
   *
   * @param \Drupal\apex\Service\ThemeDetectionServiceInterface $themeDetection
   *   The theme detection service.
   * @param \Drupal\Core\StringTranslation\TranslationInterface $stringTranslation
   *   The string translation service.
   * @param \Drupal\Core\Extension\ThemeSettingsProvider $themeSettingsProvider
   *   The theme settings provider.
   */
  public function __construct(
    private readonly ThemeDetectionServiceInterface $themeDetection,
    private readonly TranslationInterface $stringTranslation,
    private readonly ThemeSettingsProvider $themeSettingsProvider,
  ) {}

  /**
   * Implements hook_preprocess_html().
   *
   * Passes skip link and broken-image placeholder settings to
   * html.html.twig.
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

    $enabledSkipLinks = [];

    foreach (self::SKIP_LINKS as $templateKey => $settingKey) {
      // Unset falls back to the per-link schema default (skip-to-main is on).
      $on = (bool) ($this->read($settingKey, $themeName)
        ?? ApexA11yDefaults::SKIP_LINK_DEFAULTS[$settingKey]);
      $enabledSkipLinks[$templateKey] = $on;
    }

    $variables['enabled_skip_links'] = $enabledSkipLinks;

    $cacheMetadata = new CacheableMetadata();
    $cacheMetadata->addCacheTags(['config:' . $themeName . '.settings']);
    $cacheMetadata->addCacheContexts(['theme']);
    CacheableMetadata::createFromRenderArray($variables)
      ->merge($cacheMetadata)
      ->applyTo($variables);

    // The library is attached in html.html.twig (lazy), keyed off this flag.
    $brokenImageOn = (bool) $this->read(
      'a11y__broken_image_placeholder_on',
      $themeName,
    );
    $variables['a11y_broken_image_placeholder'] = $brokenImageOn;

    // Pass custom placeholder message to JS via drupalSettings.
    if ($brokenImageOn) {
      $customMessage = (string) ($this->read(
        'a11y__broken_image_placeholder_message',
        $themeName,
      ) ?? '');
      if ($customMessage !== '') {
        $variables['#attached']['drupalSettings']['apex_a11y']['brokenImageMessage'] = $customMessage;
      }
    }

  }

  /**
   * Implements hook_page_attachments().
   *
   * Attaches the WCAG AAA enhancements library when the admin opts in via
   * `a11y__aaa_on`. When unchecked there is zero CSS cost; touch devices and
   * `prefers-contrast: more` users still get the enhancements via component
   * CSS.
   *
   * @param array<string, mixed> &$attachments
   *   The page attachments array.
   *
   * @param-out array<mixed> $attachments
   */
  #[Hook('page_attachments')]
  public function pageAttachments(array &$attachments): void {
    if (!$this->themeDetection->isApexTheme()) {
      return;
    }

    $themeName = $this->themeDetection->getActiveThemeName();

    if ((bool) $this->read('a11y__aaa_on', $themeName)) {
      $attachments['#attached']['library'][] = 'apex_a11y/aaa';
    }

    $cacheMetadata = new CacheableMetadata();
    $cacheMetadata->addCacheTags(['config:' . $themeName . '.settings']);
    $cacheMetadata->addCacheContexts(['theme']);
    CacheableMetadata::createFromRenderArray($attachments)
      ->merge($cacheMetadata)
      ->applyTo($attachments);
  }

  /**
   * Implements hook_preprocess_page().
   *
   * - Adds ARIA landmark attributes to configurable region attribute objects
   * - Passes custom ARIA labels for semantic regions to templates
   * - Passes skip link settings to page partials.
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

    $themeName = $this->themeDetection->getActiveThemeName();

    $this->addRegionLandmarks($variables, $themeName);
    $this->addSemanticAriaLabels($variables, $themeName);
    $this->addSkipLinkSettings($variables, $themeName);

    $cacheMetadata = new CacheableMetadata();
    $cacheMetadata->addCacheTags(['config:' . $themeName . '.settings']);
    $cacheMetadata->addCacheContexts(['theme']);
    CacheableMetadata::createFromRenderArray($variables)
      ->merge($cacheMetadata)
      ->applyTo($variables);
  }

  /**
   * Adds ARIA landmarks to configurable regions.
   *
   * These regions get role="region" and aria-label when enabled.
   * Default labels use t() for code translation; custom labels are passed
   * as-is for Configuration Translation module to handle.
   *
   * @param array<string, mixed> $variables
   *   The preprocess variables.
   * @param string $themeName
   *   The theme machine name.
   */
  private function addRegionLandmarks(array &$variables, string $themeName): void {
    foreach (self::ARIA_REGION_LANDMARKS as $attrVar => $config) {
      if (!$this->read($config['enable'], $themeName)) {
        continue;
      }

      // Custom labels pass as-is (Configuration Translation handles them);
      // defaults are translated here.
      $customLabel = $this->read($config['label'], $themeName);
      $label = !empty($customLabel) ? $customLabel : $this->stringTranslation->translate($config['default']);

      if (!isset($variables[$attrVar])) {
        $variables[$attrVar] = new Attribute();
      }
      elseif (!$variables[$attrVar] instanceof Attribute) {
        $variables[$attrVar] = new Attribute((array) $variables[$attrVar]);
      }

      $variables[$attrVar]->setAttribute('role', 'region');
      $variables[$attrVar]->setAttribute('aria-label', $label);
    }
  }

  /**
   * Adds custom ARIA labels for semantic regions.
   *
   * These regions have proper semantic roles hardcoded in templates,
   * but allow customizing the aria-label via theme settings.
   * Custom labels are only applied when checkbox is enabled.
   * Templates have translated defaults via |default('...'|t) for fallback.
   *
   * @param array<string, mixed> $variables
   *   The preprocess variables.
   * @param string $themeName
   *   The theme machine name.
   */
  private function addSemanticAriaLabels(array &$variables, string $themeName): void {
    foreach (self::ARIA_SEMANTIC_LABELS as $varName => $config) {
      if (!$this->read($config['enable'], $themeName)) {
        // The template falls back to its translated default.
        $variables[$varName] = '';
        continue;
      }

      // Custom labels pass as-is (Configuration Translation handles them).
      $customLabel = $this->read($config['setting'], $themeName);

      // Empty means the template adds no role and no label.
      $variables[$varName] = !empty($customLabel) ? $customLabel : '';
    }
  }

  /**
   * Adds skip link settings to template variables.
   *
   * @param array<string, mixed> $variables
   *   The preprocess variables.
   * @param string $themeName
   *   The theme machine name.
   */
  private function addSkipLinkSettings(array &$variables, string $themeName): void {
    $enabledSkipLinks = [];
    foreach (self::SKIP_LINKS as $templateKey => $settingKey) {
      // Unset falls back to the per-link schema default.
      $on = (bool) ($this->read($settingKey, $themeName)
        ?? ApexA11yDefaults::SKIP_LINK_DEFAULTS[$settingKey]);
      $enabledSkipLinks[$templateKey] = $on;
    }
    $variables['enabled_skip_links'] = $enabledSkipLinks;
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
    if ($route_name === 'help.page.apex_a11y') {
      return '<p>' . $this->stringTranslation->translate('Provides accessibility features for the APEX theme: ARIA landmarks and labels for regions, configurable skip links for keyboard navigation, a placeholder for broken images, and an opt-in WCAG AAA enhancement bundle.')->render() . '</p>';
    }
    return '';
  }

  /**
   * Reads a theme setting for the given theme.
   *
   * @param string $key
   *   The theme-settings key.
   * @param string $theme
   *   The theme machine name.
   *
   * @return mixed
   *   The stored setting value, or NULL when unset.
   */
  private function read(string $key, string $theme): mixed {
    return $this->themeSettingsProvider->getSetting($key, $theme);
  }

}
