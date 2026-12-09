<?php

declare(strict_types=1);

namespace Drupal\apex_typography\Hook;

use Drupal\apex\Service\Css\ApexInlineCssInjectorInterface;
use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex\Service\Width\ResolvedWidthProviderInterface;
use Drupal\apex_typography\Service\Typography\TypographyConfigInterface;
use Drupal\apex_typography\Service\Typography\TypographyInlineCssBuilderInterface;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Routing\RouteMatchInterface;

/**
 * Hook implementations for apex_typography module.
 *
 * This class uses Drupal 11.1+ OOP hooks with autowired dependency injection.
 * Classes in src/Hook/ are auto-discovered - no service registration needed.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class ApexTypographyHooks {

  /**
   * Constructs ApexTypographyHooks.
   *
   * @param \Drupal\apex_typography\Service\Typography\TypographyInlineCssBuilderInterface $inlineCssBuilder
   *   The typography inline CSS builder service.
   * @param \Drupal\apex_typography\Service\Typography\TypographyConfigInterface $config
   *   The typography config service.
   * @param \Drupal\apex\Service\ThemeDetectionServiceInterface $themeDetection
   *   The theme detection service.
   * @param \Drupal\Core\Datetime\DateFormatterInterface $dateFormatter
   *   The date formatter service.
   * @param \Drupal\apex\Service\Css\ApexInlineCssInjectorInterface $inlineCssInjector
   *   The inline CSS injector service.
   * @param \Drupal\apex\Service\Width\ResolvedWidthProviderInterface $resolvedWidthProvider
   *   The resolved site width, read here only for its cacheability: the CSS
   *   built above scales against it, so the page varies with it.
   */
  public function __construct(
    private readonly TypographyInlineCssBuilderInterface $inlineCssBuilder,
    private readonly TypographyConfigInterface $config,
    private readonly ThemeDetectionServiceInterface $themeDetection,
    private readonly DateFormatterInterface $dateFormatter,
    private readonly ApexInlineCssInjectorInterface $inlineCssInjector,
    private readonly ResolvedWidthProviderInterface $resolvedWidthProvider,
  ) {}

  /**
   * Implements hook_page_attachments().
   *
   * Injects typography CSS via a style tag in the head.
   * Generates smart CSS targeting .apex-page, .site-name, and .page-title
   * with responsive media queries based on user's selected breakpoint.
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
    $css = $this->inlineCssBuilder->buildCss($themeName);
    $elementCss = $this->inlineCssBuilder->buildElementCss($themeName);

    if ($css === '' && $elementCss === '') {
      return;
    }

    $this->inlineCssInjector->inject($attachments, $css, 'apex_typography', 'css', 'base');

    // Un-layered (the omitted layer argument): they compete with apex_theme's
    // un-layered `h1` rule in apex-typography-base.css, which a layered rule
    // loses to at any specificity.
    // @see \Drupal\apex_typography\Service\Typography\TypographyInlineCssBuilderInterface::buildElementCss()
    $this->inlineCssInjector->inject($attachments, $elementCss, 'apex_typography', 'elements');

    $cacheMetadata = new CacheableMetadata();
    $cacheMetadata->addCacheTags(['config:' . $themeName . '.settings']);
    $cacheMetadata->addCacheContexts(['theme']);
    // The heading scale is built against the resolved site width, which
    // carries its own tags and contexts (per-node overrides included).
    $cacheMetadata->addCacheableDependency(
      $this->resolvedWidthProvider->getResolvedWidth($themeName),
    );
    CacheableMetadata::createFromRenderArray($attachments)
      ->merge($cacheMetadata)
      ->applyTo($attachments);
  }

  /**
   * Implements hook_preprocess_node().
   *
   * Applies custom date format to node dates.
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

    // The theme rendering this node, which the node's render cache already
    // varies by (the required `theme` context).
    $themeName = $this->themeDetection->getActiveThemeName();
    $dateFormat = $this->config->getDateFormat($themeName);

    // The date depends on that theme's setting, so a saved change must
    // invalidate the rendered node. ThemeManager bubbles $variables['#cache']
    // from preprocess (ThemeManager.php:351-364).
    $cacheMetadata = CacheableMetadata::createFromRenderArray($variables);
    $cacheMetadata->addCacheTags(['config:' . $themeName . '.settings']);
    $cacheMetadata->addCacheContexts(['theme']);
    $cacheMetadata->applyTo($variables);

    // Apply custom date format if not 'none'.
    // The !empty() check prevents an AssertionError loading a date_format
    // entity with an empty ID on fresh installs.
    if (
      $dateFormat !== 'none' &&
      !empty($dateFormat) &&
      !empty($variables['date']) &&
      !empty($variables['display_submitted']) &&
      $variables['display_submitted'] === TRUE
    ) {
      $variables['date'] = $this->dateFormatter->format(
        $variables['node']->getCreatedTime(),
        $dateFormat
      );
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
   *   The help page content, or an empty string.
   */
  #[Hook('help')]
  public function help(string $route_name, RouteMatchInterface $route_match): string {
    if ($route_name === 'help.page.apex_typography') {
      return '<p>Typography settings for the APEX theme: base font size, line height, site name and page title sizes, date format. Configure under Appearance → Settings → Global → Typography.</p>';
    }
    return '';
  }

}
