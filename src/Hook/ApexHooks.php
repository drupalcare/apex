<?php

declare(strict_types=1);

namespace Drupal\apex\Hook;

use Drupal\apex\Service\Feature\ApexFeatureRegistryInterface;
use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\StringTranslation\TranslationInterface;

/**
 * Hook implementations for APEX module.
 *
 * @copyright Copyright (c) 2025 Flash Web Center, LLC
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ApexHooks {

  /**
   * Constructs ApexHooks.
   *
   * @param \Drupal\apex\Service\ThemeDetectionServiceInterface $themeDetection
   *   The APEX theme detection service.
   * @param \Drupal\Core\StringTranslation\TranslationInterface $stringTranslation
   *   The string translation service.
   * @param \Drupal\apex\Service\Feature\ApexFeatureRegistryInterface $featureRegistry
   *   The registry of enabled APEX features, published to templates as
   *   `apex_modules` by the two preprocess hooks below.
   */
  public function __construct(
    private readonly ThemeDetectionServiceInterface $themeDetection,
    private readonly TranslationInterface $stringTranslation,
    private readonly ApexFeatureRegistryInterface $featureRegistry,
  ) {}

  /**
   * Implements hook_help().
   *
   * @param string $route_name
   *   The route name.
   * @param \Drupal\Core\Routing\RouteMatchInterface $route_match
   *   The current route match.
   *
   * @return array<string, mixed>|string
   *   The help render array, or an empty string for any other route.
   */
  #[Hook('help')]
  public function help(
    string $route_name,
    RouteMatchInterface $route_match,
  ): array|string {
    return match ($route_name) {
      'help.page.apex' => $this->getHelpPageContent(),
      default => '',
    };
  }

  /**
   * Returns the help page content as a render array.
   *
   * A render array rather than a concatenated string, so translators get
   * whole strings and never orphaned fragments. PHPCS's
   * `Drupal.Semantics.FunctionT` does not recognize
   * `$translation->translate()`, so nothing gates this.
   *
   * @return array<string, mixed>
   *   The help render array.
   */
  private function getHelpPageContent(): array {
    $t = $this->stringTranslation;

    return [
      'about_heading' => [
        '#type' => 'html_tag',
        '#tag' => 'h3',
        '#value' => $t->translate('About'),
      ],
      'about' => [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#value' => $t->translate('APEX provides core services and functionality for the APEX theme and all its sub-themes.'),
      ],
      'features_heading' => [
        '#type' => 'html_tag',
        '#tag' => 'h3',
        '#value' => $t->translate('Features'),
      ],
      'features' => [
        '#type' => 'html_tag',
        '#tag' => 'dl',
        'theme_detection_term' => [
          '#type' => 'html_tag',
          '#tag' => 'dt',
          '#value' => $t->translate('Theme Detection'),
        ],
        'theme_detection_description' => [
          '#type' => 'html_tag',
          '#tag' => 'dd',
          '#value' => $t->translate('Automatically detects if the active theme is APEX or any descendant (sub-theme, sub-sub-theme, etc.).'),
        ],
        'architecture_term' => [
          '#type' => 'html_tag',
          '#tag' => 'dt',
          '#value' => $t->translate('Service-Based Architecture'),
        ],
        'architecture_description' => [
          '#type' => 'html_tag',
          '#tag' => 'dd',
          '#value' => $t->translate('All functionality is provided through dependency-injected services for performance and testability.'),
        ],
      ],
    ];
  }

  /**
   * Implements hook_page_attachments().
   *
   * Attaches APEX baseline libraries on pages rendered by an
   * APEX-active theme.
   *
   *  - `apex/layers` — the cascade-layer ladder declaration. Also
   *    a transitive dependency of `apex_theme/global` via
   *    `apex_theme/normalize`; attaching here covers admin routes,
   *    stripped-down sub-themes, and any page that loads APEX
   *    sub-module CSS without the theme chain.
   *  - `apex/capabilities` — body-class capability detection (a
   *    primitive for site builders and APEX module CSS to target;
   *    see docs/architecture/apex-capabilities.md).
   *
   * @param array<string, mixed> $attachments
   *   The page attachments array.
   */
  #[Hook('page_attachments')]
  public function pageAttachments(array &$attachments): void {
    if (!$this->themeDetection->isApexTheme()) {
      return;
    }

    $attachments['#attached']['library'][] = 'apex/layers';
    $attachments['#attached']['library'][] = 'apex/capabilities';
  }

  /**
   * Implements hook_css_alter().
   *
   * Moves all APEX sub-module frontend CSS, and the contrib integration
   * style sheets of apex.integrations.yml, into the theme aggregate group at
   * weight 900, ensuring it loads after the theme's base CSS and after the
   * contributed module's own CSS it overrides. Sub-modules
   * that set higher weights (998, 999) via their own css_alter hooks are
   * not downgraded, and a file whose library entry carries
   * `apex_load_early: true` is left where core put it.
   *
   * @param array<string, array<string, mixed>> &$css
   *   An array of all CSS items keyed by file path.
   */
  #[Hook('css_alter')]
  public function cssAlter(array &$css): void {
    // Libraries APEX builds in code (hook_library_info_build()) give a load
    // order as `apex_weight` rather than `weight`: core deprecates file
    // weights in library definitions (Drupal 11.5, node/3467489) but still
    // sorts by the weight an asset carries here. Added on top of the CSS
    // category weight, as core did; negative values are ignored, as in 11.5.
    foreach ($css as $key => $item) {
      if (isset($item['apex_weight']) && is_numeric($item['apex_weight'])) {
        $css[$key]['weight'] = ($item['weight'] ?? 0) + max(0, (int) $item['apex_weight']);
        unset($css[$key]['apex_weight']);
      }
    }

    if (!$this->themeDetection->isApexTheme()) {
      return;
    }

    foreach ($css as $key => $item) {
      if (!isset($item['data']) || !is_string($item['data'])) {
        continue;
      }

      $path = $item['data'];

      // Only process APEX sub-module CSS and the integration style sheets.
      // Path may be modules/apex/modules/ or modules/custom/apex/modules/.
      if (!str_contains($path, 'apex/modules/apex_') && !str_contains($path, 'apex/css/integrations/')) {
        continue;
      }

      // Strip the `core/../` prefix the SDC plugin manager prepends
      // (ComponentPluginManager::makePathRelativeToLibraryRoot); cosmetic
      // only, for clean URLs in DevTools and view-source.
      if (str_starts_with($path, 'core/../')) {
        $path = substr($path, 8);
        $css[$key]['data'] = $path;
      }

      // Skip admin-only CSS (theme settings pages).
      if (str_contains($path, '/css/admin/') || str_contains($path, '/assets/css/admin/')) {
        continue;
      }

      // Skip font-face declarations (must load early).
      if (str_contains($path, '/font-face/')) {
        continue;
      }

      // Skip CSS whose library marks `apex_load_early: true`; the flag is
      // how a sub-module opts out, so this hook names none. Core keeps a
      // library file's options on the asset item
      // (AssetResolver::getCssAssets()).
      if (!empty($item['apex_load_early'])) {
        continue;
      }

      // Don't downgrade CSS already set to higher weight by sub-module hooks.
      if (isset($item['weight']) && $item['weight'] >= 900) {
        continue;
      }

      $css[$key]['group'] = CSS_AGGREGATE_THEME;
      $css[$key]['weight'] = 900;
    }
  }

  /**
   * Implements hook_preprocess_html().
   *
   * @param array<string, mixed> $variables
   *   The template variables.
   *
   * @param-out array<mixed> $variables
   */
  #[Hook('preprocess_html')]
  public function preprocessHtml(array &$variables): void {
    $this->publishFeatureMap($variables);
  }

  /**
   * Implements hook_preprocess_page().
   *
   * @param array<string, mixed> $variables
   *   The template variables.
   *
   * @param-out array<mixed> $variables
   */
  #[Hook('preprocess_page')]
  public function preprocessPage(array &$variables): void {
    $this->publishFeatureMap($variables);
  }

  /**
   * Publishes the enabled-feature map to a template.
   *
   * The registry is this module's, so publishing it is this module's job; the
   * theme consumes the variable. A map rather than per-module flags:
   * `html.html.twig` and the overlay/off-canvas partials read seven features
   * between them, which would otherwise need seven hooks.
   *
   * Runs from both `html` and `page` because they have separate `$variables`.
   *
   * Guarded because a module hook runs for every theme and only APEX
   * templates read this.
   *
   * @param array<string, mixed> $variables
   *   The template variables.
   *
   * @param-out array<mixed> $variables
   */
  private function publishFeatureMap(array &$variables): void {
    if (!$this->themeDetection->isApexTheme()) {
      return;
    }

    $variables['apex_modules'] = $this->featureRegistry->getEnabledFeatures();
  }

}
