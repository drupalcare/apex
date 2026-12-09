<?php

declare(strict_types=1);

namespace Drupal\apex_preloader\Hook;

use Drupal\apex\Service\Security\CssUrlEscaperInterface;
use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex_preloader\PreloaderDefaults;
use Drupal\apex_preloader\Service\Preloader\PreloaderDecisionServiceInterface;
use Drupal\Core\Render\BubbleableMetadata;
use Drupal\apex\Service\Css\ApexInlineCssInjectorInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Component\Render\MarkupInterface;
use Drupal\Core\Render\Markup;
use Drupal\Core\Render\RendererInterface;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Component\Utility\Color;
use Drupal\Component\Utility\Html;

/**
 * Hook implementations for apex_preloader.
 *
 * @package Drupal\apex_preloader\Hook
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class ApexPreloaderHooks {

  use StringTranslationTrait;

  /**
   * Constructs the hooks.
   *
   * @param \Drupal\apex_preloader\Service\Preloader\PreloaderDecisionServiceInterface $decision
   *   Preloader decision service.
   * @param \Drupal\apex\Service\ThemeDetectionServiceInterface $themeDetection
   *   Theme detection service.
   * @param \Drupal\Core\Render\RendererInterface $renderer
   *   The renderer (for filtered message output).
   * @param \Drupal\apex\Service\Css\ApexInlineCssInjectorInterface $inlineCssInjector
   *   The inline CSS injector service.
   * @param \Drupal\apex\Service\Security\CssUrlEscaperInterface $cssUrlEscaper
   *   Escapes the background-image URL for its CSS `url()` context.
   */
  public function __construct(
    private readonly PreloaderDecisionServiceInterface $decision,
    private readonly ThemeDetectionServiceInterface $themeDetection,
    private readonly RendererInterface $renderer,
    private readonly ApexInlineCssInjectorInterface $inlineCssInjector,
    private readonly CssUrlEscaperInterface $cssUrlEscaper,
  ) {}

  /**
   * Implements hook_preprocess_HOOK() for html.
   *
   * Sets preloader_show and preloader_config; attaches library and
   * injects critical CSS (--apex-preloader-*) and hide-below-width media query.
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

    $result = $this->decision->getDecision();
    if (!$result['show']) {
      return;
    }

    $config = $result['config'];
    $variables['preloader_show'] = TRUE;
    $variables['preloader_config'] = $config;

    if (isset($variables['html_attributes'])) {
      $variables['html_attributes']->addClass('apex-preloader-enabled');
    }

    $cacheMetadata = new BubbleableMetadata();
    $variables['preloader_message_html'] = NULL;
    if (!empty($config['message'])) {
      $variables['preloader_message_html'] = $this->renderMessage($config['message'], $config['message_format'], $cacheMetadata);
    }

    $themeName = $this->themeDetection->getActiveThemeName();
    // The SDC auto-attaches the overlay library via ComponentNodeVisitor at
    // template compile time; only drupalSettings and inline CSS are explicit.
    $variables['#attached']['drupalSettings']['apexPreloader'] = [
      'hideBelowWidth' => $config['hide_below_width_value'],
      'minDisplayTime' => $config['min_display_time_value'],
      'maxDisplayTime' => $config['max_display_time_value'],
      'transition' => $config['transition'],
      'progress' => $config['progress'],
      'forceShow30s' => $config['force_show_30s_on'],
      'hideOn' => $config['hide_on'],
    ];

    $css = $this->buildCriticalCss($config);
    $this->inlineCssInjector->inject($variables, $css, 'apex_preloader', 'variables', 'components');

    $hideBelow = $config['hide_below_width_value'];
    if ($hideBelow > 0) {
      $hideCss = '@media (max-width:' . $hideBelow . 'px){html.apex-preloader-enabled .apex-preloader{display:none!important}}';
      $this->inlineCssInjector->inject($variables, $hideCss, 'apex_preloader', 'hide-below-width', 'components');
    }

    $cacheMetadata->addCacheTags(['config:' . $themeName . '.settings']);
    $cacheMetadata->addCacheContexts(['theme', 'user.roles']);
    // @phpstan-ignore booleanAnd.rightAlwaysTrue
    if (isset($result['cache_contexts']) && is_array($result['cache_contexts'])) {
      foreach ($result['cache_contexts'] as $context) {
        $cacheMetadata->addCacheContexts([$context]);
      }
    }
    // Bubbleable, not just cacheable: the message's #attached (a filter's
    // library) must reach the page too. Core's pattern for preprocess
    // variables (UserThemeHooks::preprocessUsername()); ThemeManager::render()
    // then bubbles $variables['#attached'] and '#cache'.
    BubbleableMetadata::createFromRenderArray($variables)
      ->merge($cacheMetadata)
      ->applyTo($variables);
  }

  /**
   * Renders the welcome message as safe HTML.
   *
   * The format is the stored id, trusted as core's text formatter trusts it
   * (TextDefaultFormatter::viewElements()). A missing or disabled format
   * renders '' (ProcessedText::preRenderText()).
   *
   * `plain_text` is short-circuited: the message is HTML-escaped and
   * plain_text's own filters (line breaks, URL linking) do NOT run.
   *
   * @param string $message
   *   Raw message text.
   * @param string $format
   *   The stored text format id, or the module default when none is stored.
   * @param \Drupal\Core\Render\BubbleableMetadata $bubbleable
   *   Receives the processed text's bubbleable metadata: its cache metadata
   *   (the format's `config:filter.format.*` tag) and its attachments (a
   *   filter's library, e.g. `filter/caption`). renderInIsolation() leaves
   *   both on the build and bubbles neither to the page.
   *
   * @return \Drupal\Component\Render\MarkupInterface|string
   *   Safe markup for template.
   */
  private function renderMessage(
    string $message,
    string $format,
    BubbleableMetadata $bubbleable,
  ): MarkupInterface|string {
    if ($format === 'plain_text') {
      return Markup::create(Html::escape($message));
    }
    $build = [
      '#type' => 'processed_text',
      '#text' => $message,
      '#format' => $format,
    ];
    $rendered = (string) $this->renderer->renderInIsolation($build);
    $bubbleable->addCacheableDependency(
      BubbleableMetadata::createFromRenderArray($build),
    );
    return Markup::create($rendered);
  }

  /**
   * Builds critical CSS for .apex-preloader.
   *
   * Covers position, z-index, background, and colors.
   *
   * Color/URL values are sanitized by PreloaderDecisionService.
   * Image URLs are escaped for use inside CSS url().
   *
   * @param array<string, mixed> $config
   *   Validated config from PreloaderDecisionServiceInterface::getDecision().
   *
   * @return string
   *   Minified CSS.
   */
  private function buildCriticalCss(array $config): string {
    $vars = [];
    $type = $config['background_type'] ?? 'solid';
    $bgColor = $config['background_color']
      ?? PreloaderDecisionServiceInterface::DEFAULT_BACKGROUND_COLOR;
    $opacity = isset($config['background_opacity_value']) ? (int) $config['background_opacity_value'] : 100;
    $opacityDecimal = $opacity / 100;

    // Background opacity is merged into the background color/gradient so only
    // the background layer is semi-transparent; inner content (spinner, text,
    // logo) stays fully opaque.
    $solidBg = ($type === 'solid' && $opacity < 100)
      ? $this->hexToRgba($bgColor, $opacityDecimal)
      : $bgColor;
    $fromColor
      = $config['background_gradient_from']
      ?? PreloaderDecisionServiceInterface::DEFAULT_GRADIENT_FROM;
    $toColor
      = $config['background_gradient_to']
      ?? PreloaderDecisionServiceInterface::DEFAULT_GRADIENT_TO;
    $gradientFrom = ($type === 'gradient' && $opacity < 100)
      ? $this->hexToRgba($fromColor, $opacityDecimal)
      : $fromColor;
    $gradientTo = ($type === 'gradient' && $opacity < 100)
      ? $this->hexToRgba($toColor, $opacityDecimal)
      : $toColor;

    // When gradient uses opacity, avoid an opaque background-color underneath
    // so the gradient can show through.
    $bgVar = match (TRUE) {
      $type === 'transparent' => 'transparent',
      $type === 'gradient' && $opacity < 100 => 'transparent',
      default => $solidBg,
    };
    $vars[] = '--apex-preloader-bg:' . $bgVar;
    $vars[] = '--apex-preloader-spinner:' . $config['spinner_color'];
    $textSizePx = $config['text_font_size_value'] ?? 24;
    $vars[] = '--apex-preloader-text-size:' . (int) $textSizePx . 'px';
    $logoOpacity = isset($config['logo_opacity_value']) ? (int) $config['logo_opacity_value'] : 100;
    $logoOpacityDecimal = max(0, min(1, $logoOpacity / 100));
    $vars[] = '--apex-preloader-logo-opacity:' . $logoOpacityDecimal;
    // getDecision() already clamps these to 1-512. Emitted on the overlay's
    // own root class, never :root, so overlay.css reads the configured size.
    $logoWidthPx = isset($config['logo_width_value']) ? (int) $config['logo_width_value'] : PreloaderDefaults::LOGO_WIDTH;
    $logoHeightPx = isset($config['logo_height_value']) ? (int) $config['logo_height_value'] : PreloaderDefaults::LOGO_HEIGHT;
    $vars[] = '--apex-preloader-logo-width:' . $logoWidthPx . 'px';
    $vars[] = '--apex-preloader-logo-height:' . $logoHeightPx . 'px';

    $backgroundLines = match ($type) {
      'transparent' => ['background:transparent'],
      'gradient' => [
        'background-image:linear-gradient(to bottom,' . $gradientFrom . ',' . $gradientTo . ')',
      ],
      'image' => $this->buildImageBackgroundLines($config, $bgColor),
      default => ['background-color:' . $solidBg],
    };
    foreach ($backgroundLines as $line) {
      $vars[] = $line;
    }

    $vars[] = 'position:fixed';
    $vars[] = 'inset:0';
    $vars[] = 'z-index:var(--apex-z-overlay,420)';
    $vars[] = 'display:flex';
    $vars[] = 'align-items:center';
    $vars[] = 'justify-content:center';
    return '.apex-preloader{' . implode(';', $vars) . '}';
  }

  /**
   * Builds CSS lines for image background type (multiple declarations).
   *
   * @param array<string, mixed> $config
   *   Validated config from PreloaderDecisionServiceInterface::getDecision().
   * @param string $bgColor
   *   Fallback background color for image.
   *
   * @return array<int, string>
   *   CSS declaration strings (no semicolons).
   */
  private function buildImageBackgroundLines(array $config, string $bgColor): array {
    $lines = [];
    $imgUrl = $config['background_image_url'] ?? NULL;
    if ($imgUrl !== NULL && $imgUrl !== '') {
      $escaped = $this->cssUrlEscaper->escape($imgUrl);
      $lines[] = 'background-image:url("' . $escaped . '")';
      $lines[] = 'background-size:cover';
      $lines[] = 'background-position:center';
    }
    $lines[] = 'background-color:' . $bgColor;
    return $lines;
  }

  /**
   * Converts a hex color to rgba string for background-only opacity.
   *
   * @param string $hex
   *   Hex color (e.g. #ffffff or #fff).
   * @param float $alpha
   *   Alpha 0–1 (e.g. 0.8 for 80%).
   *
   * @return string
   *   rgba(r,g,b,alpha) or the original hex if parsing fails.
   */
  private function hexToRgba(string $hex, float $alpha): string {
    $hex = ltrim(trim($hex), '#');
    if (!Color::validateHex($hex)) {
      return 'rgba(255,255,255,' . $alpha . ')';
    }
    $rgb = Color::hexToRgb($hex);
    return sprintf('rgba(%d,%d,%d,%s)', $rgb['red'], $rgb['green'], $rgb['blue'], rtrim(rtrim(sprintf('%.4f', $alpha), '0'), '.'));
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
    if ($route_name === 'help.page.apex_preloader') {
      return '<p>' . $this->t('Full-page preloader for the APEX theme with configurable spinner, timing, visibility, and progress display. Configure under Appearance → Settings → APEX theme.') . '</p>';
    }
    return '';
  }

}
