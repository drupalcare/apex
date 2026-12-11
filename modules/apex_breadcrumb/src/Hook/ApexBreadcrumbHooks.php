<?php

declare(strict_types=1);

namespace Drupal\apex_breadcrumb\Hook;

use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\Component\Utility\Html;
use Drupal\Core\Breadcrumb\Breadcrumb;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Entity\EntityRepositoryInterface;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Link;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\taxonomy\TermBreadcrumbBuilder;
use Drupal\taxonomy\TermInterface;

/**
 * Hook implementations for apex_breadcrumb module.
 *
 * OOP hooks, auto-discovered from src/Hook/.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ApexBreadcrumbHooks {

  use StringTranslationTrait;

  /**
   * Constructs ApexBreadcrumbHooks.
   *
   * @param \Drupal\apex\Service\ThemeDetectionServiceInterface $themeDetection
   *   The theme detection service.
   * @param \Drupal\Core\Extension\ThemeSettingsProvider $themeSettingsProvider
   *   The theme settings provider.
   * @param \Drupal\Core\Entity\EntityRepositoryInterface|null $entityRepository
   *   The entity repository, for the term label in the page language.
   *   Optional so a compiled container from before this argument keeps
   *   working until its next cache rebuild (same as ApexBreadcrumbBuilder).
   */
  public function __construct(
    private readonly ThemeDetectionServiceInterface $themeDetection,
    private readonly ThemeSettingsProvider $themeSettingsProvider,
    private readonly ?EntityRepositoryInterface $entityRepository = NULL,
  ) {}

  /**
   * Implements hook_system_breadcrumb_alter().
   *
   * Appends the current term's name to term pages. Core's
   * TermBreadcrumbBuilder (priority 1002) wins every term canonical route and
   * builds Home plus the term's parents only, so ApexBreadcrumbBuilder never
   * runs there. The alter adds the same last, unlinked crumb that builder
   * adds on other pages, under the same `breadcrumb__current_page_on`
   * setting. It touches only a trail core's term builder made, so a builder
   * a site adds above core keeps its trail.
   *
   * The term's cache tags and the `route` context come from core's builder;
   * the theme setting's tag and the `theme` context are added here, before
   * the setting is read, so turning it on or off refreshes the page.
   *
   * @param \Drupal\Core\Breadcrumb\Breadcrumb $breadcrumb
   *   The breadcrumb built by the winning builder.
   * @param \Drupal\Core\Routing\RouteMatchInterface $route_match
   *   The current route match.
   * @param array<string, mixed> $context
   *   The alter context; `builder` is the builder that built the trail.
   */
  #[Hook('system_breadcrumb_alter')]
  public function systemBreadcrumbAlter(Breadcrumb &$breadcrumb, RouteMatchInterface $route_match, array $context): void {
    if ($route_match->getRouteName() !== 'entity.taxonomy_term.canonical'
      || !(($context['builder'] ?? NULL) instanceof TermBreadcrumbBuilder)) {
      return;
    }

    $themeName = $this->themeDetection->getActiveThemeName();
    $breadcrumb->addCacheTags(['config:' . $themeName . '.settings']);
    $breadcrumb->addCacheContexts(['theme']);

    if (!$this->themeSettingsProvider->getSetting('breadcrumb__current_page_on', $themeName)) {
      return;
    }

    $term = $route_match->getParameter('taxonomy_term');
    if (!$term instanceof TermInterface) {
      return;
    }
    $term = $this->entityRepository?->getTranslationFromContext($term) ?? $term;
    $breadcrumb->addCacheableDependency($term);
    $label = (string) $term->label();
    if ($label !== '') {
      $breadcrumb->addLink(Link::createFromRoute($label, '<none>'));
    }
  }

  /**
   * Implements hook_preprocess_breadcrumb().
   *
   * Publishes `breadcrumb_scroll_enabled` so the template can attach
   * `apex_breadcrumb/breadcrumb-scroll` lazily, and declares what that
   * decision varies by.
   *
   * The library attachment is the only gate: a modifier class on
   * `$variables['attributes']` could never render, because core's
   * `breadcrumb` theme hook declares only `links`
   * (`ThemeCommonElements.php:109-114`) and `apex_theme`'s
   * `breadcrumb.html.twig:21` hard-codes the `<nav>` classes without
   * printing `{{ attributes }}`. The style sheet styles
   * `ul.apex-breadcrumb__menu` directly.
   *
   * @param array<string, mixed> &$variables
   *   The template variables array.
   *
   * @param-out array<mixed> $variables
   */
  #[Hook('preprocess_breadcrumb')]
  public function preprocessBreadcrumb(array &$variables): void {
    // A module hook runs for every theme; isApexTheme() walks the full
    // ancestor chain, so sub-sub-themes count.
    if (!$this->themeDetection->isApexTheme()) {
      return;
    }

    // Announce to the breadcrumb template: `breadcrumb` is a separate theme
    // hook with its own `$variables`, so the page-level `apex_modules` map
    // does not reach it. The template gates the scroll library on
    // `apex_modules.apex_breadcrumb and breadcrumb_scroll_enabled` (:18).
    $variables['apex_modules']['apex_breadcrumb'] = TRUE;

    // Read scroll setting from active theme.
    $themeName = $this->themeDetection->getActiveThemeName();
    $scrollEnabled = (bool) $this->themeSettingsProvider
      ->getSetting('breadcrumb__scroll_on', $themeName);
    $variables['breadcrumb_scroll_enabled'] = $scrollEnabled;

    $cacheMetadata = new CacheableMetadata();
    $cacheMetadata->addCacheTags(['config:' . $themeName . '.settings']);
    $cacheMetadata->addCacheContexts(['theme']);
    CacheableMetadata::createFromRenderArray($variables)
      ->merge($cacheMetadata)
      ->applyTo($variables);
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
    if ($route_name === 'help.page.apex_breadcrumb') {
      $text = $this->t('Breadcrumb display options for the APEX theme: current page title and horizontal scroll. Configure under Appearance > Settings.');
      // Escaped: the translation is text, never markup.
      return '<p>' . Html::escape((string) $text) . '</p>';
    }
    return '';
  }

}
