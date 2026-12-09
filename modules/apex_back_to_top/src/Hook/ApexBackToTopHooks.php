<?php

declare(strict_types=1);

namespace Drupal\apex_back_to_top\Hook;

use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex_back_to_top\Service\BackToTop\BackToTopDecisionServiceInterface;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\apex\Service\Css\ApexInlineCssInjectorInterface;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;

/**
 * Hook implementations for apex_back_to_top.
 *
 * @package Drupal\apex_back_to_top\Hook
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class ApexBackToTopHooks {

  use StringTranslationTrait;

  /**
   * Constructs the hooks.
   *
   * @param \Drupal\apex_back_to_top\Service\BackToTop\BackToTopDecisionServiceInterface $decision
   *   Back-to-top decision service.
   * @param \Drupal\apex\Service\ThemeDetectionServiceInterface $themeDetection
   *   Theme detection service.
   * @param \Drupal\apex\Service\Css\ApexInlineCssInjectorInterface $inlineCssInjector
   *   The inline CSS injector service.
   */
  public function __construct(
    private readonly BackToTopDecisionServiceInterface $decision,
    private readonly ThemeDetectionServiceInterface $themeDetection,
    private readonly ApexInlineCssInjectorInterface $inlineCssInjector,
  ) {}

  /**
   * Implements hook_preprocess_HOOK() for html.
   *
   * Sets back_to_top_show and back_to_top_config; attaches library and
   * injects CSS variables (--apex-back-to-top-*) when the button is shown.
   *
   * @param array<string, mixed> $variables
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
    $variables['back_to_top_show'] = TRUE;
    $variables['back_to_top_config'] = $config;

    $themeName = $this->themeDetection->getActiveThemeName();
    // The library is attached in partials/back-to-top.html.twig. The scroll
    // threshold is not in this payload: the JS observes a sentinel whose
    // height (--apex-back-to-top-sentinel-height, set in buildScopedCss())
    // is the threshold.
    $variables['#attached']['drupalSettings']['apexBackToTop'] = [
      'scrollDuration' => $config['scroll_duration_value'],
      'hideBelowWidth' => $config['hide_below_width_value'],
    ];

    $css = $this->buildScopedCss($config);
    $this->inlineCssInjector->inject($variables, $css, 'apex_back_to_top', 'variables', 'components');

    $hideBelow = $config['hide_below_width_value'];
    if ($hideBelow > 0) {
      $hideCss = '@media (max-width:' . $hideBelow . 'px){.apex-back-to-top{display:none!important}}';
      $this->inlineCssInjector->inject($variables, $hideCss, 'apex_back_to_top', 'hide-below-width', 'components');
    }

    $cacheMetadata = new CacheableMetadata();
    $cacheMetadata->addCacheTags(['config:' . $themeName . '.settings']);
    $cacheMetadata->addCacheContexts(['theme', 'user.roles']);
    CacheableMetadata::createFromRenderArray($variables)
      ->merge($cacheMetadata)
      ->applyTo($variables);
  }

  /**
   * Builds CSS scoped to .apex-back-to-top with variable names matching config.
   *
   * Color values are already sanitized by
   * BackToTopDecisionService::sanitizeHex().
   * Integer values are clamped by the decision service. No additional escaping
   * is needed here — only validated data reaches this method.
   *
   * A NULL value writes nothing: `apex_theme/css/components/back-to-top.css`
   * declares every property in `@layer apex.tokens`, and this block lands in
   * the outranking `@layer apex.components`, so a written declaration would
   * hide the theme default and give the fact two owners.
   *
   * The radius (derived from the shape keyword) and the sentinel height
   * (from the scroll threshold) are unconditional; the theme's
   * `BackToTopThemeDefaultsDriftTest` pins them to this module's constants.
   *
   * @param array<string, mixed> $config
   *   Validated config from BackToTopDecisionServiceInterface::getDecision().
   *
   * @return string
   *   Minified CSS rule with scoped custom properties.
   */
  private function buildScopedCss(array $config): string {
    // Property suffix, value, unit, as a list of triples rather than a keyed
    // map (which would trip the recursive-domain-guard sniff).
    $declarations = [
      ['background', $config['background_color'], ''],
      ['border', $config['border_color'], ''],
      ['icon', $config['icon_color'], ''],
      ['progress', $config['progress_color'], ''],
      ['hover', $config['hover_color'], ''],
      ['margin-vertical', $config['margin_vertical_value'], 'px'],
      ['margin-horizontal', $config['margin_horizontal_value'], 'px'],
      ['size', $config['button_size_value'], 'px'],
      ['border-size', $config['border_size_value'], 'px'],
      ['icon-size', $config['icon_size_value'], 'px'],
      ['progress-size', $config['progress_size_value'], 'px'],
    ];

    $vars = [];
    foreach ($declarations as [$property, $value, $unit]) {
      if ($value === NULL) {
        continue;
      }
      $vars[] = '--apex-back-to-top-' . $property . ':' . $value . $unit;
    }

    $borderRadius = match ($config['shape']) {
      'square' => '0',
      'rounded-square' => '12px',
      default => '9999px',
    };
    $vars[] = '--apex-back-to-top-radius:' . $borderRadius;

    $buttonBlock = '.apex-back-to-top{' . implode(';', $vars) . '}';
    $wrapperVars = '.apex-back-to-top-sentinel-wrapper{--apex-back-to-top-sentinel-height:' . $config['scroll_threshold_value'] . 'px}';
    $sentinelRule = '.apex-back-to-top-sentinel{height:var(--apex-back-to-top-sentinel-height)}';
    return $wrapperVars . $buttonBlock . $sentinelRule;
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
    if ($route_name === 'help.page.apex_back_to_top') {
      return '<p>' . $this->t('Adds a configurable back-to-top button and optional scroll progress indicator for the APEX theme. Configure under Appearance → Settings.') . '</p>';
    }
    return '';
  }

}
