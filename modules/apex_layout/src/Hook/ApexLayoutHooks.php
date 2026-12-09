<?php

declare(strict_types=1);

namespace Drupal\apex_layout\Hook;

use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex\Service\Width\ResolvedWidthProviderInterface;
use Drupal\apex_layout\Service\Layout\LayoutCalculatorInterface;
use Drupal\apex_layout\Service\Layout\LayoutCssGeneratorInterface;
use Drupal\apex_layout\Service\Layout\LayoutOptionsProviderInterface;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\apex\Service\Css\ApexInlineCssInjectorInterface;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Hook\Order\Order;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Template\Attribute;
use Drupal\node\NodeInterface;

/**
 * Hook implementations for apex_layout module.
 *
 * Uses OOP hooks with autowired dependency injection.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class ApexLayoutHooks {

  use StringTranslationTrait;

  /**
   * Constructs ApexLayoutHooks.
   *
   * @param \Drupal\apex_layout\Service\Layout\LayoutCalculatorInterface $calculator
   *   The layout calculator service.
   * @param \Drupal\apex\Service\ThemeDetectionServiceInterface $themeDetection
   *   The theme detection service.
   * @param \Drupal\Core\Routing\RouteMatchInterface $routeMatch
   *   The current route match.
   * @param \Drupal\apex\Service\Css\ApexInlineCssInjectorInterface $inlineCssInjector
   *   The inline CSS injector service.
   * @param \Drupal\apex_layout\Service\Layout\LayoutCssGeneratorInterface $cssGenerator
   *   The layout CSS generator service.
   * @param \Drupal\Core\Extension\ThemeSettingsProvider $themeSettingsProvider
   *   The theme settings provider.
   * @param \Drupal\apex\Service\Width\ResolvedWidthProviderInterface $resolvedWidthProvider
   *   The resolved site width, injected for its cacheability only.
   */
  public function __construct(
    private readonly LayoutCalculatorInterface $calculator,
    private readonly ThemeDetectionServiceInterface $themeDetection,
    private readonly RouteMatchInterface $routeMatch,
    private readonly ApexInlineCssInjectorInterface $inlineCssInjector,
    private readonly LayoutCssGeneratorInterface $cssGenerator,
    private readonly ThemeSettingsProvider $themeSettingsProvider,
    private readonly ResolvedWidthProviderInterface $resolvedWidthProvider,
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
  private function themeSetting(string $key, string $theme): mixed {
    return $this->themeSettingsProvider->getSetting($key, $theme);
  }

  /**
   * Implements hook_preprocess_page().
   *
   * Calculates and attaches layout variables based on region content.
   *
   * Runs last (Order::Last) so the layout is computed from the final region
   * set: paragraph_bundle_content unsets regions on pb_content nodes in its own
   * preprocess_page, and counting them first would emit a stale grid.
   *
   * @param array<string, mixed> &$variables
   *   The template variables array.
   */
  #[Hook('preprocess_page', order: Order::Last)]
  public function preprocessPage(array &$variables): void {
    if (!$this->themeDetection->isApexTheme()) {
      return;
    }

    $themeName = $this->themeDetection->getActiveThemeName();

    // Get current node for per-content-type overrides.
    $node = $this->routeMatch->getParameter('node');
    $contentType = NULL;
    if ($node instanceof NodeInterface) {
      $contentType = $node->bundle();
    }

    // Calculate layouts for each container region.
    // Also compute --apex-grid-dynamic value so Twig partials can set it as an
    // inline style, allowing a single CSS rule to handle all grid layouts.
    $containers = ['top', 'main', 'bottom', 'footer'];
    foreach ($containers as $container) {
      $layoutClass = $this->calculator->calculateLayout($container, $variables['page'], $contentType);
      $variables["{$container}_layout"] = $layoutClass;
      $variables["{$container}_grid_columns"] = $this->calculator->classToGridColumns($layoutClass);
    }

    // Add mobile layout order class.
    // Skip the default order — it matches natural HTML source order.
    $mobileOrder = $this->calculator->getMobileLayoutOrder();
    if ($mobileOrder
      && $mobileOrder !== LayoutOptionsProviderInterface::DEFAULT_MOBILE_ORDER) {
      $variables['main_layout_order'] = str_replace('_', '-', $mobileOrder);
    }

    // Add collapse order class to page wrapper if enabled.
    if ((bool) $this->themeSetting('layout__collapse_on', $themeName)) {
      if (!isset($variables['attributes_apex_page']) || !($variables['attributes_apex_page'] instanceof Attribute)) {
        $variables['attributes_apex_page'] = new Attribute();
      }
      $variables['attributes_apex_page']->addClass('apex-layout__collapse-order');
    }

    // Add sidebar collapsible class to main container when enabled.
    if ((bool) $this->themeSetting('layout__sidebar_collapse_on', $themeName)) {
      $variables['sidebar_collapsible'] = TRUE;

      // Scroll-toggle mode: bar slides from bottom on scroll, no top padding.
      if ((bool) $this->themeSetting('layout__sidebar_scroll_toggle_on', $themeName)) {
        $variables['sidebar_scroll_toggle'] = TRUE;
      }
    }
  }

  /**
   * Implements hook_preprocess_html().
   *
   * Sets data-apex-breakpoint attribute on the HTML element for sidebar JS.
   *
   * @param array<string, mixed> &$variables
   *   The template variables array.
   */
  #[Hook('preprocess_html')]
  public function preprocessHtml(array &$variables): void {
    if (!$this->themeDetection->isApexTheme()) {
      return;
    }

    $themeName = $this->themeDetection->getActiveThemeName();
    $mainBreakpoint = $this->cssGenerator->getRegionBreakpoint('main', $themeName);
    $variables['html_attributes']->setAttribute('data-apex-breakpoint', $mainBreakpoint);
  }

  /**
   * Implements hook_page_attachments_alter().
   *
   * Injects per-region collapse CSS and attaches libraries.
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

    // Build per-region collapse CSS.
    $css = $this->cssGenerator->buildCollapseCss($themeName);

    // Build header responsive CSS if apex_style provides responsive layouts.
    $css .= $this->cssGenerator->buildHeaderResponsiveCss($themeName);

    if ($css !== '') {
      // Injected into apex.layout, the layer the grid rules belong to;
      // unlayered CSS would beat every layer.
      $this->inlineCssInjector->inject($attachments, $css, 'apex_layout', 'collapse', 'layout');
    }

    // Attach sidebar collapse library when enabled.
    if ((bool) $this->themeSetting('layout__sidebar_collapse_on', $themeName)) {
      $attachments['#attached']['library'][] = 'apex_layout/sidebar-collapse';

      // Attach scroll-toggle library when enabled.
      if ((bool) $this->themeSetting('layout__sidebar_scroll_toggle_on', $themeName)) {
        $attachments['#attached']['library'][] = 'apex_layout/sidebar-scroll-toggle';
      }
    }

    // Add cache metadata so pages are invalidated when theme settings change.
    $cacheMetadata = new CacheableMetadata();
    $cacheMetadata->addCacheTags(['config:' . $themeName . '.settings']);
    $cacheMetadata->addCacheContexts(['theme']);
    // The collapse CSS is width-aware, so it varies with the resolved width.
    $cacheMetadata->addCacheableDependency(
      $this->resolvedWidthProvider->getResolvedWidth($themeName),
    );
    CacheableMetadata::createFromRenderArray($attachments)
      ->merge($cacheMetadata)
      ->applyTo($attachments);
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
    if ($route_name === 'help.page.apex_layout') {
      return '<p>' . $this->t('Controls region layout and grid options for the APEX theme: per-region collapse breakpoints, column layouts for top/main/bottom/footer, and per-content-type overrides. Configure under Appearance → Settings.') . '</p>';
    }
    return '';
  }

}
