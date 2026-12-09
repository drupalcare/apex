<?php

declare(strict_types=1);

namespace Drupal\apex_animation\Hook;

use Drupal\apex\Service\Security\CssColorSanitizerInterface;
use Drupal\apex\Service\Security\CssKeywordSanitizerInterface;
use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex_animation\ApexAnimationDefaults;
use Drupal\apex_animation\Service\Animation\AnimationAttacherInterface;
use Drupal\apex_animation\Service\Animation\AnimationLibraryBuilderInterface;
use Drupal\apex_animation\Service\Animation\AnimationOptionsProviderInterface;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\apex\Service\Css\ApexInlineCssInjectorInterface;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Template\Attribute;

/**
 * Hook implementations for apex_animation module.
 *
 * This class uses Drupal 11.1+ OOP hooks with autowired dependency injection.
 * Classes in src/Hook/ are auto-discovered - no service registration needed.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class ApexAnimationHooks {

  use StringTranslationTrait;

  /**
   * Constructs ApexAnimationHooks.
   *
   * @param \Drupal\apex_animation\Service\Animation\AnimationAttacherInterface $animationAttacher
   *   The animation attacher service.
   * @param \Drupal\apex_animation\Service\Animation\AnimationLibraryBuilderInterface $libraryBuilder
   *   The animation library builder service.
   * @param \Drupal\apex\Service\ThemeDetectionServiceInterface $themeDetection
   *   The theme detection service.
   * @param \Drupal\apex\Service\Css\ApexInlineCssInjectorInterface $inlineCssInjector
   *   The inline CSS injector service.
   * @param \Drupal\Core\Extension\ThemeSettingsProvider $themeSettingsProvider
   *   The theme settings provider.
   * @param \Drupal\apex\Service\Security\CssColorSanitizerInterface $cssColorSanitizer
   *   The canonical CSS color value sanitizer.
   * @param \Drupal\apex\Service\Security\CssKeywordSanitizerInterface $cssKeywordSanitizer
   *   The canonical CSS keyword allowlist check.
   */
  public function __construct(
    private readonly AnimationAttacherInterface $animationAttacher,
    private readonly AnimationLibraryBuilderInterface $libraryBuilder,
    private readonly ThemeDetectionServiceInterface $themeDetection,
    private readonly ApexInlineCssInjectorInterface $inlineCssInjector,
    private readonly ThemeSettingsProvider $themeSettingsProvider,
    private readonly CssColorSanitizerInterface $cssColorSanitizer,
    private readonly CssKeywordSanitizerInterface $cssKeywordSanitizer,
  ) {}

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
  private function setting(string $key, string $theme): mixed {
    return $this->themeSettingsProvider->getSetting($key, $theme);
  }

  /**
   * Implements hook_library_info_build().
   *
   * Dynamically generates animation library definitions.
   *
   * @return array<string, array<string, mixed>>
   *   Array of library definitions.
   */
  #[Hook('library_info_build')]
  public function libraryInfoBuild(): array {
    return $this->libraryBuilder->buildAllLibraries();
  }

  /**
   * Implements hook_css_alter().
   *
   * Ensures animation CSS loads after theme CSS by setting CSS_AGGREGATE_THEME
   * group and weight 900. This is required because hook_library_info_build()
   * alone doesn't guarantee loading order relative to theme CSS.
   *
   * @param array<string, array<string, mixed>> &$css
   *   An array of all CSS items keyed by file path.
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

      // Check if this is the page-load animation CSS.
      if (str_contains($item['data'], 'apex_animation/assets/css/page-load.css')) {
        $css[$key]['group'] = CSS_AGGREGATE_THEME;
        $css[$key]['weight'] = 900;
      }
    }
  }

  /**
   * Implements hook_page_attachments().
   *
   * Attaches animation libraries and injects animated border CSS variables
   * via a <style> tag in <head>.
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

    $this->animationAttacher->attachAnimations($attachments);

    // Build animated border CSS and attach libraries.
    $borderCss = '';
    $borderAttached = FALSE;
    $hoverAttached = FALSE;

    foreach (AnimationOptionsProviderInterface::ANIMATED_REGIONS as $region) {
      // Animated border.
      if ($this->setting("animation__region_{$region}_border_on", $themeName)) {
        if (!$borderAttached) {
          $attachments['#attached']['library'][] = 'apex_animation/region-border';
          $borderAttached = TRUE;
        }
        $borderCss .= $this->buildAnimatedBorderCss($region, $themeName);
      }

      // Hover animation.
      if (!$hoverAttached && $this->setting("animation__region_{$region}_hover_on", $themeName)) {
        $attachments['#attached']['library'][] = 'apex_animation/region-hover';
        $hoverAttached = TRUE;
      }
    }

    // Inject animated border CSS via <style> tag.
    if ($borderCss !== '') {
      $this->inlineCssInjector->inject($attachments, $borderCss, 'apex_animation', 'border', 'utilities');
    }

    // Both speeds are untrusted config concatenated into a custom property,
    // so each is allowlisted against the set the form offers.
    $siteNameSpeed = $this->cssKeywordSanitizer->sanitize(
      $this->setting('animation__site_name_speed', $themeName),
      AnimationOptionsProviderInterface::ANIMATION_SPEEDS,
      ApexAnimationDefaults::TEXT_ANIMATION_SPEED,
    );
    $pageTitleSpeed = $this->cssKeywordSanitizer->sanitize(
      $this->setting('animation__title_speed', $themeName),
      AnimationOptionsProviderInterface::ANIMATION_SPEEDS,
      ApexAnimationDefaults::TEXT_ANIMATION_SPEED,
    );
    $pageLoadDuration = (int) (
      $this->setting('animation__page_load_duration_value', $themeName)
      ?? ApexAnimationDefaults::PAGE_LOAD_DURATION
    );
    $viewTransitionsDuration = (int) (
      $this->setting('animation__view_transitions_duration_value', $themeName)
      ?? ApexAnimationDefaults::VIEW_TRANSITIONS_DURATION
    );

    // Scope to .apex-page. View transition duration is duplicated on :root
    // because ::view-transition-* pseudo-elements exist outside the DOM tree
    // and cannot inherit from .apex-page.
    $speedCss = '.apex-page{'
      . '--apex-animation-site-name-speed:' . $siteNameSpeed . ';'
      . '--apex-animation-title-speed:' . $pageTitleSpeed . ';'
      . '--apex-animation-page-load-duration:' . $pageLoadDuration . 'ms;'
      . '--apex-animation-view-transition-duration:' . $viewTransitionsDuration . 'ms;'
      . '}'
      . ':root{--apex-animation-view-transition-duration:' . $viewTransitionsDuration . 'ms;}';
    $this->inlineCssInjector->inject($attachments, $speedCss, 'apex_animation', 'speed', 'utilities');

    $cacheMetadata = new CacheableMetadata();
    $cacheMetadata->addCacheTags(['config:' . $themeName . '.settings']);
    $cacheMetadata->addCacheContexts(['theme']);
    CacheableMetadata::createFromRenderArray($attachments)
      ->merge($cacheMetadata)
      ->applyTo($attachments);
  }

  /**
   * Builds CSS variable declarations for a region's animated border.
   *
   * Generates scoped CSS for the container element with animated border
   * variables. Color uses CSS-native fallback to var(--r-border).
   *
   * @param string $region
   *   The region key (top, bottom, footer).
   * @param string $themeName
   *   The theme machine name.
   *
   * @return string
   *   CSS rule string
   *   (e.g., "#top-container{--apex-animated-border-width:2px;...}").
   */
  private function buildAnimatedBorderCss(string $region, string $themeName): string {
    $width = $this->setting("animation__region_{$region}_border_width", $themeName);
    $style = $this->setting("animation__region_{$region}_border_style", $themeName);
    $color = $this->setting("animation__region_{$region}_border_color", $themeName);
    $radius = $this->setting("animation__region_{$region}_border_radius", $themeName);

    $widthPx = ($width !== NULL && $width !== '')
      ? (int) $width
      : ApexAnimationDefaults::REGION_BORDER_WIDTH;

    // Untrusted config: allowlisted because the schema's Choice constraint is
    // not enforced on save, so config import and drush can store anything.
    $styleVal = $this->cssKeywordSanitizer->sanitize(
      $style,
      AnimationOptionsProviderInterface::REGION_BORDER_STYLES,
      ApexAnimationDefaults::REGION_BORDER_STYLE,
    );

    $declarations = '--apex-animated-border-width:' . $widthPx . 'px';
    $declarations .= ';--apex-animated-border-style:' . $styleVal;

    // Untrusted config: an unsafe value yields NULL and the declaration is
    // omitted, leaving the var(--r-border) fallback.
    $safeColor = ($color !== NULL && $color !== '')
      ? $this->cssColorSanitizer->sanitize((string) $color)
      : NULL;
    if ($safeColor !== NULL) {
      $declarations .= ';--apex-animated-border-color:' . $safeColor;
    }

    if ($radius !== NULL && $radius !== '' && (int) $radius > 0) {
      $declarations .= ';--apex-animated-border-radius:' . (int) $radius . 'px';
    }

    // Composite shorthand.
    $declarations .= ';--apex-animated-border:var(--apex-animated-border-width) var(--apex-animated-border-style) var(--apex-animated-border-color,var(--r-border))';

    return '#' . $region . '-container{' . $declarations . '}';
  }

  /**
   * Implements hook_preprocess_html().
   *
   * Adds body classes for text animations and sets animation speed.
   *
   * @param array<string, mixed> &$variables
   *   The template variables array.
   */
  #[Hook('preprocess_html')]
  public function preprocessHtml(array &$variables): void {
    if (!$this->themeDetection->isApexTheme()) {
      return;
    }

    // Ensure attributes class is an array.
    if (!isset($variables['attributes']['class'])) {
      $variables['attributes']['class'] = [];
    }
    elseif (!is_array($variables['attributes']['class'])) {
      $variables['attributes']['class'] = [$variables['attributes']['class']];
    }

    // Site name and page title classes, validated by the attacher. The
    // page-load class goes on #apex-page instead (see ::preprocessPage()).
    foreach ($this->animationAttacher->getAnimationClasses() as $class) {
      $variables['attributes']['class'][] = $class;
    }
  }

  /**
   * Implements hook_preprocess_page().
   *
   * Adds the page-load fade-in class to the #apex-page wrapper and animation
   * classes to each animated region's attributes_{region}_container Attribute
   * object. Uses the defensive isset()/instanceof pattern because hook order
   * between modules is not guaranteed.
   *
   * @param array<string, mixed> &$variables
   *   The template variables array.
   */
  #[Hook('preprocess_page')]
  public function preprocessPage(array &$variables): void {
    if (!$this->themeDetection->isApexTheme()) {
      return;
    }

    $themeName = $this->themeDetection->getActiveThemeName();

    // On #apex-page, not <body>: the duration property is declared on
    // .apex-page and custom properties inherit downward only. The instanceof
    // guard matters because apex_layout writes the same variable and the
    // second module would otherwise replace the first's Attribute object.
    if ($this->setting('animation__page_load_on', $themeName)) {
      if (!isset($variables['attributes_apex_page'])
        || !($variables['attributes_apex_page'] instanceof Attribute)) {
        $variables['attributes_apex_page'] = new Attribute();
      }
      $variables['attributes_apex_page']->addClass('apex-animation-page__fade-in');
    }

    // Check each supported region for animations.
    foreach (AnimationOptionsProviderInterface::ANIMATED_REGIONS as $region) {
      $classes = [];

      // Check for border animation.
      if ($this->setting("animation__region_{$region}_border_on", $themeName)) {
        $classes[] = 'apex-animation-border--active';
      }

      // Check for hover animation.
      if ($this->setting("animation__region_{$region}_hover_on", $themeName)) {
        $classes[] = 'apex-animation-hover--active';
      }

      // Add the animation classes to the region's own Attribute object if
      // any animations are enabled.
      if (empty($classes)) {
        continue;
      }

      $attrVar = "attributes_{$region}_container";
      if (!isset($variables[$attrVar]) || !($variables[$attrVar] instanceof Attribute)) {
        $variables[$attrVar] = new Attribute();
      }
      $variables[$attrVar]->addClass($classes);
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
    if ($route_name === 'help.page.apex_animation') {
      return '<p>' . $this->t('Adds scroll and hover animations for the APEX theme (AOS, scroll opacity, region hover). Configure under Appearance → Settings.') . '</p>';
    }
    return '';
  }

}
