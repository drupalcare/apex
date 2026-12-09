<?php

declare(strict_types=1);

namespace Drupal\apex_off_canvas\Hook;

use Drupal\apex\Service\Css\ApexInlineCssInjectorInterface;
use Drupal\apex\Service\Security\SvgSanitizerInterface;
use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex_off_canvas\Service\OffCanvas\OffCanvasConfigInterface;
use Drupal\apex_off_canvas\Service\OffCanvas\OffCanvasCssVariablesBuilderInterface;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;

/**
 * Hook implementations for apex_off_canvas module.
 *
 * This class uses Drupal 11.1+ OOP hooks with autowired dependency injection.
 * Classes in src/Hook/ are auto-discovered - no service registration needed.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class ApexOffCanvasHooks {

  use StringTranslationTrait;

  /**
   * Constructs ApexOffCanvasHooks.
   *
   * @param \Drupal\apex\Service\ThemeDetectionServiceInterface $themeDetection
   *   The theme detection service.
   * @param \Drupal\apex_off_canvas\Service\OffCanvas\OffCanvasConfigInterface $config
   *   The off-canvas config service.
   * @param \Drupal\apex_off_canvas\Service\OffCanvas\OffCanvasCssVariablesBuilderInterface $cssBuilder
   *   The CSS variables builder service.
   * @param \Drupal\apex\Service\Security\SvgSanitizerInterface $svgSanitizer
   *   The SVG sanitizer service.
   * @param \Drupal\apex\Service\Css\ApexInlineCssInjectorInterface $inlineCssInjector
   *   The inline CSS injector service.
   * @param \Drupal\Core\Extension\ThemeSettingsProvider $themeSettingsProvider
   *   The theme settings provider.
   */
  public function __construct(
    private readonly ThemeDetectionServiceInterface $themeDetection,
    private readonly OffCanvasConfigInterface $config,
    private readonly OffCanvasCssVariablesBuilderInterface $cssBuilder,
    private readonly SvgSanitizerInterface $svgSanitizer,
    private readonly ApexInlineCssInjectorInterface $inlineCssInjector,
    private readonly ThemeSettingsProvider $themeSettingsProvider,
  ) {}

  /**
   * Implements hook_preprocess_page().
   *
   * Adds off-canvas position class and custom SVG to template.
   * Dynamic CSS variables are injected via pageAttachmentsAlter().
   *
   * @param array<string, mixed> &$variables
   *   The template variables array.
   */
  #[Hook('preprocess_page')]
  public function preprocessPage(array &$variables): void {
    if (!$this->themeDetection->isApexTheme()) {
      return;
    }

    // Add position class (always set - either left or right).
    $position = $this->config->getPosition();
    $variables['offcanvas_position_class'] = 'offcanvas-position-' . $position;

    // Add custom SVG for trigger button if configured.
    // Sanitize SVG to prevent XSS attacks.
    $themeName = $this->themeDetection->getActiveThemeName();
    $customSvg = $this->themeSettingsProvider
      ->getSetting('off_canvas__trigger_svg', $themeName);
    if (!empty($customSvg)) {
      $sanitizedSvg = $this->svgSanitizer->sanitize((string) $customSvg);
      if (!empty($sanitizedSvg)) {
        $variables['offcanvas_trigger_svg'] = $sanitizedSvg;
      }
    }
  }

  /**
   * Implements hook_page_attachments_alter().
   *
   * Injects off-canvas CSS variables via a scoped style tag.
   * Library is attached via _nav-offcanvas.html.twig only when region has
   * content.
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

    // Inject dynamic CSS variables (no inline style) onto the panel and the
    // overlay. The overlay is appended to <body> by apex-off-canvas.js, so it
    // inherits nothing from #nav-offcanvas and has token defaults declared on
    // it directly. The selector list matches the tokens-layer rule in
    // apex-off-canvas.css.
    //
    // The component stylesheet's defaults live in @layer apex.tokens; in
    // apex.components (this injection's layer, at the same specificity) the
    // style sheet <link>, which parses after the head <style>, would beat the
    // stored settings.
    $settings = $this->config->getAllSettings();
    $cssVars = $this->cssBuilder->buildCssVariables($settings);
    if ($cssVars !== '') {
      $css = '#nav-offcanvas,.apex-offcanvas-overlay{' . $cssVars . '}';
      $this->inlineCssInjector->inject($attachments, $css, 'apex_off_canvas', 'variables', 'components');
    }

    $cacheMetadata = new CacheableMetadata();
    $cacheMetadata->addCacheTags(['config:' . $themeName . '.settings']);
    $cacheMetadata->addCacheContexts(['theme']);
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
    if ($route_name === 'help.page.apex_off_canvas') {
      return '<p>' . $this->t('Provides off-canvas (slide-out) navigation for the APEX theme. Configure position and styles under Appearance → Settings.') . '</p>';
    }
    return '';
  }

}
