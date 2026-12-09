<?php

declare(strict_types=1);

namespace Drupal\apex_search\Hook;

use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex_search\ApexSearchDefaults;
use Drupal\apex_search\Service\Search\SearchEngineDetectorInterface;
use Drupal\Core\Block\BlockPluginInterface;
use Drupal\Core\Extension\Requirement\RequirementSeverity;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\views\ViewExecutable;

/**
 * Hook implementations for the apex_search module.
 *
 * Drupal 11.1+ OOP hooks with autowired DI; classes in src/Hook/ are
 * auto-discovered and need no service registration.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ApexSearchHooks {

  use StringTranslationTrait;

  /**
   * The block plugin id prefix Facets derives one block per facet under.
   *
   * Declared once: preprocessBlock() and blockViewAlter() both test it.
   */
  private const FACET_BLOCK_PREFIX = 'facet_block:';

  /**
   * The list tag of Search API index config entities.
   *
   * Core derives it as `config:<entity type id>_list`
   * (ConfigEntityType::getListCacheTags()); SearchEngineDetector reads the raw
   * index config, so this is the invalidation signal for "is an engine on".
   */
  private const INDEX_LIST_TAG = 'config:search_api_index_list';

  /**
   * Constructs ApexSearchHooks.
   *
   * @param \Drupal\apex_search\Service\Search\SearchEngineDetectorInterface $engine
   *   Answers whether a usable Search API setup is present.
   * @param \Drupal\apex\Service\ThemeDetectionServiceInterface $themeDetection
   *   Answers whether an APEX theme is active.
   * @param \Drupal\Core\Extension\ThemeSettingsProvider $themeSettingsProvider
   *   Reads the six settings that preprocessHtml() turns into classes.
   */
  public function __construct(
    private readonly SearchEngineDetectorInterface $engine,
    private readonly ThemeDetectionServiceInterface $themeDetection,
    private readonly ThemeSettingsProvider $themeSettingsProvider,
  ) {}

  /**
   * Implements hook_runtime_requirements().
   *
   * Search API is a soft dependency, so Drupal reports nothing when it is
   * absent. Each of the three states names the next action: install Search
   * API, configure an index, or nothing to do.
   *
   * @return array<string, array<string, mixed>>
   *   Requirement report keyed by requirement id.
   */
  #[Hook('runtime_requirements')]
  public function runtimeRequirements(): array {
    $title = $this->t('APEX Search');

    if (!$this->engine->isEngineInstalled()) {
      return [
        'apex_search_engine' => [
          'title' => $title,
          'value' => $this->t('Search API is not installed'),
          'description' => $this->t('APEX Search styles a Search API search page. It is installed but has nothing to style yet. Install the Search API module (drupal.org/project/search_api) and configure an index; this module will then present it. Until then it renders nothing, which is deliberate rather than broken.'),
          'severity' => RequirementSeverity::Warning,
        ],
      ];
    }

    if (!$this->engine->hasUsableIndex()) {
      return [
        'apex_search_engine' => [
          'title' => $title,
          'value' => $this->t('No enabled Search API index'),
          'description' => $this->t('Search API is installed but no index is enabled, so there is nothing to search. Add one at Configuration → Search and metadata → Search API. If you installed APEX Search with Search API already present, the index and search page it ships were applied for you and may simply need indexing.'),
          'severity' => RequirementSeverity::Warning,
        ],
      ];
    }

    $facets = $this->engine->isFacetsInstalled()
      ? $this->t('Search API and Facets are both present.')
      : $this->t('Search API is present. Facets is optional; install it to get filtered search, which this module also styles.');

    return [
      'apex_search_engine' => [
        'title' => $title,
        'value' => $this->t('Presenting a Search API index'),
        'description' => $facets,
        'severity' => RequirementSeverity::OK,
      ],
    ];
  }

  /**
   * Implements hook_page_attachments().
   *
   * Does not attach the style sheet: it is for two page states (results and
   * facet blocks), attached by `viewsPreRender()` and `blockViewAlter()`.
   * A route gate would unstyle a facets block placed in a sidebar elsewhere.
   *
   * This hook only declares the cacheability of preprocessHtml()'s classes,
   * which vary by theme setting. A preprocess hook cannot declare it;
   * `$attachments` is a render array whose `#cache` bubbles. The guards match
   * preprocessHtml(), which writes no class under a foreign theme or without
   * an engine.
   *
   * The keys are written directly because CacheableMetadata::applyTo() takes
   * `array &$build` and widens the by-reference type (PHPStan
   * `parameterByRef.type`).
   *
   * @param array<string, mixed> $attachments
   *   The page attachments render array.
   */
  #[Hook('page_attachments')]
  public function pageAttachments(array &$attachments): void {
    if (!$this->themeDetection->isApexTheme()) {
      return;
    }

    // Declared before the engine guard: isActive() reads raw search_api.index.*
    // config, so the page differs when an index is enabled or disabled, and the
    // inactive state must be invalidated too. The list tag is core's own
    // (ConfigEntityType::getListCacheTags()) and fires on any index save.
    $attachments['#cache']['tags'][] = self::INDEX_LIST_TAG;
    $attachments['#cache']['tags'][] =
      'config:' . $this->themeDetection->getActiveThemeName() . '.settings';
    $attachments['#cache']['contexts'][] = 'theme';

    if (!$this->engine->isActive()) {
      return;
    }
  }

  /**
   * Implements hook_views_pre_render().
   *
   * Loads the results CSS where the results are: this view is the search
   * page, and Search API's row plugin alone sets `#search_api_excerpt`.
   *
   * Attaching to `$view->element` is the supported channel:
   * `DisplayPluginBase.php:2216-2218` assigns `#attached` by reference, as
   * core's own `ViewsHooks.php:84` relies on. The CSS follows the markup if
   * the view is moved or embedded.
   *
   * The engine guard is required: with every index disabled the view still
   * renders (SearchPageOutputTest::testTheStylesheetFollowsTheEngineGuard),
   * and preprocessHtml() writes no setting classes then. No usable engine,
   * nothing shipped.
   *
   * @param \Drupal\views\ViewExecutable $view
   *   The view about to render.
   */
  #[Hook('views_pre_render')]
  public function viewsPreRender(ViewExecutable $view): void {
    if ($view->id() !== ApexSearchDefaults::SEARCH_VIEW_ID) {
      return;
    }

    if (!$this->themeDetection->isApexTheme()) {
      return;
    }

    if (!$this->engine->isActive()) {
      return;
    }

    $view->element['#attached']['library'][] =
      'apex_search/search-presentation';
  }

  /**
   * Implements hook_block_view_alter().
   *
   * Keeps facets styled off the search route: attaches the style sheet for the
   * `.apex-search-facets` class that preprocessBlock() puts on any
   * `facet_block:*` block, wherever it is placed.
   *
   * It cannot be done in `preprocessBlock()`: `ThemeManager::render()` takes
   * variables by value, so `#attached` written there is lost.
   * `hook_block_view_alter()` receives the build array by reference
   * (`BlockViewBuilder.php:171`). An empty facet abandons the build and the
   * attachment with it.
   *
   * @param array<string, mixed> $build
   *   The block's build array, before rendering.
   * @param \Drupal\Core\Block\BlockPluginInterface $block
   *   The block plugin being built.
   */
  #[Hook('block_view_alter')]
  public function blockViewAlter(array &$build, BlockPluginInterface $block): void {
    if (!$this->themeDetection->isApexTheme()) {
      return;
    }

    if (!self::isFacetBlock($block->getPluginId())) {
      return;
    }

    // Before the engine guard, so a facet block built while no index is enabled
    // is invalidated when one is (isActive() reads raw index config).
    $build['#cache']['tags'][] = self::INDEX_LIST_TAG;

    if (!$this->engine->isActive()) {
      return;
    }

    $build['#attached']['library'][] = 'apex_search/search-presentation';
  }

  /**
   * Implements hook_preprocess_block().
   *
   * Marks Facets' blocks as this module's to style.
   *
   * The style sheet roots every facet rule at `.apex-search-facets`, which
   * Facets does not emit (it renders `facet-item*`, see
   * facets-result-item.html.twig). The class goes on the block, not the
   * items, since Facets owns its markup. Blocks are matched by plugin id
   * prefix `facet_block:<facet id>`.
   *
   * @param array<string, mixed> $variables
   *   The block template variables.
   */
  #[Hook('preprocess_block')]
  public function preprocessBlock(array &$variables): void {
    if (!$this->themeDetection->isApexTheme()) {
      return;
    }

    if (!$this->engine->isActive()) {
      return;
    }

    $plugin = $variables['plugin_id'] ?? '';
    if (!is_string($plugin) || !self::isFacetBlock($plugin)) {
      return;
    }

    $variables['attributes']['class'][] = 'apex-search-facets';
  }

  /**
   * Whether a block plugin id is one of Facets' derived facet blocks.
   *
   * @param string $plugin
   *   The block plugin id.
   *
   * @return bool
   *   TRUE when the block is a facet block.
   */
  private static function isFacetBlock(string $plugin): bool {
    return str_starts_with($plugin, self::FACET_BLOCK_PREFIX);
  }

  /**
   * Implements hook_preprocess_node().
   *
   * Makes `search__highlight_on` effective: a teaser contains no excerpt, so
   * the highlight markup never appeared. Search API's row plugin puts it on
   * the render array as `#search_api_excerpt`
   * (search_api/src/Plugin/views/row/SearchApiRow.php:251-253); this appends
   * it to `content`, which every node template prints.
   *
   * The value is passed as a plain string on purpose: `html_tag` runs it
   * through `Xss::filterAdmin()` (HtmlTag.php:109), the trust boundary.
   * `Markup::create()` would bypass it, and this module must not depend on
   * Search API's own escaping (Highlight.php:866).
   *
   * @param array<string, mixed> $variables
   *   The node template variables.
   */
  #[Hook('preprocess_node')]
  public function preprocessNode(array &$variables): void {
    if (!$this->themeDetection->isApexTheme()) {
      return;
    }

    $excerpt = $variables['elements']['#search_api_excerpt'] ?? NULL;
    if (!is_string($excerpt) || $excerpt === '') {
      return;
    }

    $variables['content']['apex_search_excerpt'] = [
      '#type' => 'html_tag',
      '#tag' => 'div',
      '#attributes' => ['class' => ['apex-search-result__excerpt']],
      '#value' => $excerpt,
      // After the teaser's own fields rather than among them.
      '#weight' => 100,
    ];
  }

  /**
   * Implements hook_preprocess_html().
   *
   * Turns the six settings into body classes. A class, not an inline style,
   * so the presentation stays in `search-presentation.css` where a site owner
   * can override it. Only non-default states emit a class, except the facet
   * style, which always does.
   *
   * @param array<string, mixed> $variables
   *   The html.html.twig variables.
   */
  #[Hook('preprocess_html')]
  public function preprocessHtml(array &$variables): void {
    if (!$this->themeDetection->isApexTheme()) {
      return;
    }

    if (!$this->engine->isActive()) {
      return;
    }

    $theme = $this->themeDetection->getActiveThemeName();
    $classes = [];

    if (!$this->bool('search__summary_on', $theme, ApexSearchDefaults::SUMMARY_ON)) {
      $classes[] = 'apex-search--summary-off';
    }
    if (!$this->bool('search__highlight_on', $theme, ApexSearchDefaults::HIGHLIGHT_ON)) {
      $classes[] = 'apex-search--highlight-off';
    }
    if (!$this->bool('search__empty_suggestions', $theme, ApexSearchDefaults::EMPTY_SUGGESTIONS)) {
      $classes[] = 'apex-search--empty-plain';
    }
    if (!$this->bool('search__facets_on', $theme, ApexSearchDefaults::FACETS_ON)) {
      $classes[] = 'apex-search--facets-off';
    }
    if (!$this->bool('search__facet_counts', $theme, ApexSearchDefaults::FACET_COUNTS)) {
      $classes[] = 'apex-search--facet-counts-off';
    }

    // An enum with no default state to omit; allowlisted because it reaches a
    // CSS class name.
    $style = $this->string(
      'search__facet_style',
      $theme,
      ApexSearchDefaults::FACET_STYLE,
    );
    if (!in_array($style, ApexSearchDefaults::FACET_STYLES, TRUE)) {
      $style = ApexSearchDefaults::FACET_STYLE;
    }
    $classes[] = 'apex-search--facet-style-' . $style;

    foreach ($classes as $class) {
      $variables['attributes']['class'][] = $class;
    }

    // No cache metadata here on purpose: `$variables` is the template bag and
    // the renderer never reads `$variables['#cache']` (see apex_display's
    // RegionVisibilityRenderTest::testTheHooksDeclaredCacheContextNeverReachesTheResponse()).
    // pageAttachments() declares it, where it bubbles.
  }

  /**
   * Reads a stored boolean, falling back to this module's own default.
   *
   * @param string $key
   *   The setting key.
   * @param string $theme
   *   The theme machine name.
   * @param bool $default
   *   The ApexSearchDefaults constant.
   *
   * @return bool
   *   The effective value.
   */
  private function bool(string $key, string $theme, bool $default): bool {
    $value = $this->themeSettingsProvider->getSetting($key, $theme);

    return $value === NULL ? $default : (bool) $value;
  }

  /**
   * Reads a stored string, falling back to this module's own default.
   *
   * @param string $key
   *   The setting key.
   * @param string $theme
   *   The theme machine name.
   * @param string $default
   *   The ApexSearchDefaults constant.
   *
   * @return string
   *   The effective value.
   */
  private function string(string $key, string $theme, string $default): string {
    $value = $this->themeSettingsProvider->getSetting($key, $theme);

    return ($value === NULL || $value === '') ? $default : (string) $value;
  }

  /**
   * Implements hook_apex_block_import_equivalents_alter().
   *
   * @param array<string, list<string>> $equivalents
   *   Core block plugin ID => plugins that do the same job.
   */
  #[Hook('apex_block_import_equivalents_alter')]
  public function apexBlockImportEquivalentsAlter(array &$equivalents): void {
    $equivalents['search_form_block'][] = 'apex_search_form';
  }

}
