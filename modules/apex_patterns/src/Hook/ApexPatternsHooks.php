<?php

declare(strict_types=1);

namespace Drupal\apex_patterns\Hook;

use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;

/**
 * Hook implementations for apex_patterns.
 *
 * Thin by design: this class declares the theme hook and the help text and
 * holds no logic. The model behind the page is PatternBookBuilderInterface's.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ApexPatternsHooks {

  use StringTranslationTrait;

  /**
   * The route of the bare preview page.
   */
  private const PREVIEW_ROUTE = 'apex_patterns.library.preview';

  /**
   * Constructs the hooks.
   *
   * @param \Drupal\Core\Routing\RouteMatchInterface $routeMatch
   *   The current route match.
   * @param \Drupal\apex\Service\ThemeDetectionServiceInterface $themeDetection
   *   Tells whether the active theme is an APEX theme.
   */
  public function __construct(
    private readonly RouteMatchInterface $routeMatch,
    private readonly ThemeDetectionServiceInterface $themeDetection,
  ) {}

  /**
   * Implements hook_theme().
   *
   * @return array<string, array<string, mixed>>
   *   The theme hook definitions.
   */
  #[Hook('theme')]
  public function theme(): array {
    return [
      // The module's own page template for the preview suggestion; the base
      // hook keeps every page preprocess (apex_style's classes) running.
      'page__apex_patterns_preview' => [
        'render element' => 'page',
        'base hook' => 'page',
        'template' => 'page--apex-patterns-preview',
      ],
      'apex_patterns_book' => [
        'variables' => [
          'site_name' => '',
          'langcode' => 'en',
          'direction' => 'ltr',
          'apex_url' => '',
          'description' => '',
          'head' => [],
          'stylesheets' => [],
          'counts' => [],
          'families' => [],
          'shapes' => [],
        ],
        'template' => 'apex-patterns-book',
      ],
      'apex_patterns_library' => [
        'variables' => [
          'mode' => 'index',
          'groups' => [],
          'group' => NULL,
          'band' => NULL,
          'region_label' => '',
          'switcher' => [],
          'item_links' => [],
        ],
        'template' => 'apex-patterns-library',
      ],
      'apex_patterns_region_band' => [
        'variables' => [
          'region' => [],
          'inner' => NULL,
          'content' => NULL,
        ],
        'template' => 'apex-patterns-region-band',
      ],
      'apex_patterns_library_item' => [
        'variables' => [
          'id' => '',
          'name' => '',
          'kind' => 'section',
          'classes' => [],
          'stage' => NULL,
          'serves' => [],
          'available' => TRUE,
          'missing_modules' => [],
          'missing_bundles' => [],
          'sample' => NULL,
          'sample_failed' => FALSE,
          'listing_note' => FALSE,
          'heading_level' => 2,
          'own_page' => NULL,
        ],
        'template' => 'apex-patterns-library-item',
      ],
      // The "Add pattern" radio: the bare input, outside the input and
      // form_element templates, so no admin theme or module restyles it.
      'apex_patterns_radio' => [
        'render element' => 'element',
        'template' => 'apex-patterns-radio',
      ],
      'apex_patterns_foundation' => [
        'variables' => [
          'kind' => 'space',
          'tokens' => [],
          'pairs' => [],
          'table' => NULL,
          'contrast' => NULL,
        ],
        'template' => 'apex-patterns-foundation',
      ],
    ];
  }

  /**
   * Implements hook_theme_suggestions_page_alter().
   *
   * @param array<int, string> $suggestions
   *   The page template suggestions.
   */
  #[Hook('theme_suggestions_page_alter')]
  public function pageSuggestions(array &$suggestions): void {
    if ($this->routeMatch->getRouteName() === self::PREVIEW_ROUTE) {
      $suggestions[] = 'page__apex_patterns_preview';
    }
  }

  /**
   * Implements hook_preprocess_html().
   *
   * Removes the toolbar and navigation from page_top on the preview route
   * only, so the frame holds the patterns and no site chrome. This runs after
   * every hook_page_top() has built them: navigation orders its own
   * implementation last (Order::Last), and an OrderAfter on page_top did not
   * move this one behind it (measured on Drupal 11.4.8). The library is a 404
   * under any other theme, so this does nothing outside an APEX theme.
   *
   * @param array<string, mixed> $variables
   *   The html template variables.
   */
  #[Hook('preprocess_html')]
  public function preprocessHtml(array &$variables): void {
    if (!$this->themeDetection->isApexTheme()) {
      return;
    }
    if ($this->routeMatch->getRouteName() !== self::PREVIEW_ROUTE) {
      return;
    }
    unset(
      $variables['page_top']['toolbar'],
      $variables['page_top']['navigation'],
      $variables['page_top']['top_bar'],
    );
  }

  /**
   * Implements hook_help().
   *
   * @param string $route_name
   *   The route name.
   * @param \Drupal\Core\Routing\RouteMatchInterface $route_match
   *   The current route match.
   *
   * @return array<string, mixed>
   *   A render array, or an empty array.
   */
  #[Hook('help')]
  public function help(string $route_name, RouteMatchInterface $route_match): array {
    if ($route_name !== 'help.page.apex_patterns') {
      return [];
    }
    return [
      '#type' => 'html_tag',
      '#tag' => 'p',
      '#value' => $this->t('Shows every Apex pattern at /apex/patterns, with its picture, a one-line summary and the modules it needs, and a library with a live sample of each at /apex/patterns/library. Each has its own permission: "View the Apex patterns page" and "View the Apex pattern library" (the library also needs "View media"). The patterns page lists the modules this site runs, so keep it for the roles that build the site.'),
    ];
  }

}
