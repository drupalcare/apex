<?php

declare(strict_types=1);

namespace Drupal\apex_style\Service\Style;

use Drupal\apex\Service\Security\CssClassValidatorInterface;
use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex_style\ApexStyleDefaults;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Core\Path\CurrentPathStack;
use Drupal\Core\Template\Attribute;

/**
 * Preprocesses page, HTML, and node template variables for style features.
 *
 * Extracted from ApexStyleHooks to separate preprocessing logic from
 * hook registration, improving testability and single responsibility.
 *
 * @package Drupal\apex_style\Service\Style
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class StylePreprocessor implements StylePreprocessorInterface {

  /**
   * Constructs StylePreprocessor.
   *
   * @param \Drupal\apex_style\Service\Style\RegionStyleInterface $regionStyle
   *   The region style service.
   * @param \Drupal\apex\Service\ThemeDetectionServiceInterface $themeDetection
   *   The theme detection service.
   * @param \Drupal\Core\Path\CurrentPathStack $currentPath
   *   The current path service.
   * @param \Drupal\apex\Service\Security\CssClassValidatorInterface $cssClassValidator
   *   The CSS class validator service.
   * @param \Drupal\apex_style\Service\Style\BodyClassBuilderInterface $bodyClassBuilder
   *   The body class builder service.
   * @param \Drupal\Core\Extension\ThemeSettingsProvider $themeSettingsProvider
   *   The theme settings provider.
   */
  public function __construct(
    private readonly RegionStyleInterface $regionStyle,
    private readonly ThemeDetectionServiceInterface $themeDetection,
    private readonly CurrentPathStack $currentPath,
    private readonly CssClassValidatorInterface $cssClassValidator,
    private readonly BodyClassBuilderInterface $bodyClassBuilder,
    private readonly ThemeSettingsProvider $themeSettingsProvider,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function processPageVariables(array &$variables): void {
    // Pass CSS classes and alignment for all regions to the template.
    $siteRegions = $this->regionStyle->getSiteRegions();

    foreach ($siteRegions as $region) {
      $classes = $this->regionStyle->getRegionCssClasses($region);
      $sanitizedClasses = $this->cssClassValidator->sanitize($classes);
      if ($region === 'apex_page') {
        // Stays a plain string: apex_studio's page.html.twig reads it and
        // appends its own identity class (page.html.twig:102-104). Moving it
        // onto attributes_apex_page would reorder it ahead of the duo-mode
        // class added below.
        $variables['classes_apex_page'] = $sanitizedClasses;
      }
      elseif ($sanitizedClasses !== '') {
        if (!isset($variables["attributes_{$region}"]) || !($variables["attributes_{$region}"] instanceof Attribute)) {
          $variables["attributes_{$region}"] = new Attribute();
        }
        $variables["attributes_{$region}"]->addClass(explode(' ', $sanitizedClasses));
      }
      $alignment = $this->regionStyle->getRegionAlignment($region);
      if ($alignment !== '') {
        $variables["style__{$region}_align"] = $alignment;
      }
      $valign = $this->regionStyle->getRegionVerticalAlignment($region);
      if ($valign !== '') {
        $variables["style__{$region}_valign"] = $valign;
      }
    }

    // Pass style feature settings to the template.
    $themeName = $this->themeDetection->getActiveThemeName();
    $flipOn = $this->setting('style__flip_header_menu_on', $themeName);
    $variables['style__flip_header_menu_on'] = $flipOn ?? FALSE;
    // Read by apex_theme's _header.html.twig, which adds the sticky class only
    // while the Primary Navigation region is empty.
    $variables['style__header_sticky_on'] = (bool) ($this->setting('style__header_sticky_on', $themeName)
      ?? ApexStyleDefaults::HEADER_STICKY);
    $variables['style__breadcrumb_before_title_on'] = (bool) ($this->setting('style__breadcrumb_before_title_on', $themeName)
      ?? ApexStyleDefaults::BREADCRUMB_BEFORE_TITLE);

    // Legacy stored values normalize via
    // ApexStyleDefaults::normalizeHeaderLayout().
    $layout = $this->setting('style__header_layout', $themeName)
      ?? ApexStyleDefaults::HEADER_LAYOUT;
    $headerLayout = ApexStyleDefaults::normalizeHeaderLayout($layout);
    $variables['header_layout_class'] = 'apex-header--layout-' . $headerLayout;

    // Header libraries: theme base + one layout library.
    $variables['header_libraries'] = ['apex_theme/header', 'apex_style/header-layout-' . $headerLayout];

    // Pass page title alignment setting to template.
    $titleAlign = $this->setting('style__title_align', $themeName)
      ?? ApexStyleDefaults::TITLE_ALIGN;

    if ($titleAlign === 'center') {
      $variables['site_pagetitle_center'] = 'pt-center';
    }

    // Duo style: the `apex-page--duo` modifier makes the theme CSS paint both
    // the outer container (a sibling tone of --r-background) and the inner one.
    if ($this->setting('style__duo_mode', $themeName)) {
      if (!isset($variables['attributes_apex_page']) || !($variables['attributes_apex_page'] instanceof Attribute)) {
        $variables['attributes_apex_page'] = new Attribute();
      }
      $variables['attributes_apex_page']->addClass('apex-page--duo');
    }

    // Centered login page: remove sidebars on
    // login/register/password/reset pages. An unset key is the owner default
    // (rule 34): the verticals seed none.
    if ($this->setting('style__login_centered_on', $themeName)
      ?? ApexStyleDefaults::LOGIN_CENTERED) {
      $currPath = $this->currentPath->getPath();
      $currPath = ltrim($currPath, '/');
      $isUserAuthPage = in_array($currPath, ['user/login', 'user/register', 'user/password'], TRUE)
        || str_starts_with($currPath, 'user/reset/');
      if ($isUserAuthPage) {
        unset($variables['page']['sidebar_first'], $variables['page']['sidebar_second']);
      }
    }
  }

  /**
   * {@inheritdoc}
   */
  public function processHtmlVariables(array &$variables): void {
    $themeName = $this->themeDetection->getActiveThemeName();
    // Add path classes for common pages.
    $currPath = $this->currentPath->getPath();
    $currPath = ltrim($currPath, '/');

    // Exact path matches.
    $exactPathClasses = [
      'user/login' => 'path-user-login',
      'user/register' => 'path-user-register',
      'user/password' => 'path-user-password',
      'contact' => 'path-contact',
    ];
    if (isset($exactPathClasses[$currPath])) {
      $this->addBodyClass($variables, $exactPathClasses[$currPath]);
    }

    // User authentication pages (login, register, password, reset).
    // Single class for all auth pages, useful for shared styling.
    $isUserAuthPage = in_array($currPath, ['user/login', 'user/register', 'user/password'], TRUE)
      || str_starts_with($currPath, 'user/reset/');
    if ($isUserAuthPage) {
      $this->addBodyClass($variables, 'path-user-auth');
    }

    // Pattern-based path matches.
    if (preg_match('#^user/(\d+)$#', $currPath)) {
      $this->addBodyClass($variables, 'path-user-profile');
    }
    elseif (preg_match('#^user/(\d+)/edit$#', $currPath)) {
      $this->addBodyClass($variables, 'path-user-edit');
    }
    elseif (preg_match('#^user/reset/#', $currPath)) {
      $this->addBodyClass($variables, 'path-user-reset');
    }
    elseif (preg_match('#^node/add/#', $currPath)) {
      $this->addBodyClass($variables, 'path-node-add');
    }
    elseif (preg_match('#^node/(\d+)/edit$#', $currPath)) {
      $this->addBodyClass($variables, 'path-node-edit');
    }
    elseif (preg_match('#^node/(\d+)/delete$#', $currPath)) {
      $this->addBodyClass($variables, 'path-node-delete');
    }
    elseif (preg_match('#^search/#', $currPath)) {
      $this->addBodyClass($variables, 'path-search');
    }

    // Add flip header menu class to body if enabled.
    if ($this->setting('style__flip_header_menu_on', $themeName)) {
      $this->addBodyClass($variables, 'apex-style__flip-header-menu');
    }

    // Add breadcrumb-before-title class to body if enabled.
    if ($this->setting('style__breadcrumb_before_title_on', $themeName)) {
      $this->addBodyClass($variables, 'apex-style__breadcrumb-before-title');
    }

    // Add page title alignment class to body if not default (left).
    $titleAlign = $this->setting(
      'style__title_align',
      $themeName,
    ) ?? ApexStyleDefaults::TITLE_ALIGN;

    if ($titleAlign !== ApexStyleDefaults::TITLE_ALIGN) {
      $this->addBodyClass($variables, 'apex-style-title-align--' . $titleAlign);
    }

    // Entity body classes; getActiveThemeName() is `: string`, so no NULL
    // guard.
    $entityClasses = $this->bodyClassBuilder->buildClasses($themeName);
    foreach ($entityClasses as $entityClass) {
      $this->addBodyClass($variables, $entityClass);
    }
  }

  /**
   * {@inheritdoc}
   */
  public function processNodeVariables(array &$variables): void {
    // Only apply reading mode in full view mode.
    $viewMode = $variables['view_mode'] ?? '';
    if ($viewMode !== 'full') {
      return;
    }

    // Add reading mode class and library if enabled for this content type.
    $themeName = $this->themeDetection->getActiveThemeName();
    $contentType = $variables['node']->getType();
    $readingModeEnabled = $this->setting(
      'style__reading_mode_list',
      $themeName,
    ) ?? [];
    // The stored value is a sequence of content-type machine names (the submit
    // handler flattens the checkboxes map), so look the type up as a value,
    // not a key. in_array() also matches a pre-flattening map.
    $readingModeEnabled = array_filter($readingModeEnabled);
    if (in_array($contentType, $readingModeEnabled, TRUE)) {
      if (!isset($variables['attributes']['class']) || !is_array($variables['attributes']['class'])) {
        $variables['attributes']['class'] = [];
      }
      $variables['attributes']['class'][] = 'apex-style-reading-mode';
      $variables['#attached']['library'][] = 'apex_style/reading-mode';
    }

    // A node has its own cache entry, so the page-level tag in
    // ApexStyleHooks::pageAttachmentsAlter() does not reach it. Tagged
    // unconditionally, outside the in_array() branch: a node rendered without
    // the class must also be invalidated when the content type is ticked.
    $variables['#cache']['tags'][] = 'config:' . $themeName . '.settings';
    $variables['#cache']['contexts'][] = 'theme';
  }

  /**
   * Adds a body class to the HTML template variables.
   *
   * @param array<string, mixed> &$variables
   *   The preprocess variables array.
   * @param string $class
   *   The CSS class to add.
   */
  private function addBodyClass(array &$variables, string $class): void {
    if (!isset($variables['attributes']['class'])) {
      $variables['attributes']['class'] = [];
    }
    elseif (!is_array($variables['attributes']['class'])) {
      $variables['attributes']['class'] = [$variables['attributes']['class']];
    }
    $variables['attributes']['class'][] = $class;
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
