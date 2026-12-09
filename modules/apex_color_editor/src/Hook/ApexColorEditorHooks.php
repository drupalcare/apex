<?php

declare(strict_types=1);

namespace Drupal\apex_color_editor\Hook;

use Drupal\apex_color_editor\ApexColorEditorDefaults;
use Drupal\apex\Service\RegionsProviderInterface;
use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex_color\Service\Color\ColorAttributeProviderInterface;
use Drupal\apex_color\Service\Color\RegionColorStateReaderInterface;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\Session\AccountProxyInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Url;

/**
 * Hook implementations for apex_color_editor module.
 *
 * Provides the live color editor UI: floating button, editor
 * panel attachment, drupalSettings, and theme preprocess.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ApexColorEditorHooks {

  use StringTranslationTrait;

  /**
   * Constructs ApexColorEditorHooks.
   *
   * @param \Drupal\apex\Service\ThemeDetectionServiceInterface $themeDetection
   *   The theme detection service.
   * @param \Drupal\apex_color\Service\Color\ColorAttributeProviderInterface $attributeProvider
   *   The color attribute provider service.
   * @param \Drupal\apex_color\Service\Color\RegionColorStateReaderInterface $stateReader
   *   Fresh-config reader for the initial drupalSettings injection.
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   The config factory service.
   * @param \Drupal\Core\Session\AccountProxyInterface $currentUser
   *   The current user service.
   * @param \Drupal\apex\Service\RegionsProviderInterface $regionsProvider
   *   Canonical source for region selectors and the color attribute
   *   → CSS variable mapping. Injected into drupalSettings so the JS
   *   can paint an instant client-side preview while the debounced
   *   server preview catches up in the background.
   */
  public function __construct(
    private readonly ThemeDetectionServiceInterface $themeDetection,
    private readonly ColorAttributeProviderInterface $attributeProvider,
    private readonly RegionColorStateReaderInterface $stateReader,
    private readonly ConfigFactoryInterface $configFactory,
    private readonly AccountProxyInterface $currentUser,
    private readonly RegionsProviderInterface $regionsProvider,
  ) {}

  /**
   * Implements hook_help().
   *
   * @param string $routeName
   *   The route name.
   * @param \Drupal\Core\Routing\RouteMatchInterface $routeMatch
   *   The current route match.
   *
   * @return string
   *   The help text, or empty string.
   */
  #[Hook('help')]
  public function help(
    string $routeName,
    RouteMatchInterface $routeMatch,
  ): string {
    if ($routeName === 'help.page.apex_color_editor') {
      return '<p>' . $this->t('Provides a live region color editor for the APEX theme. Enable the feature in theme settings to show a floating color editor button on frontend pages.') . '</p>';
    }
    return '';
  }

  /**
   * Implements hook_page_attachments_alter().
   *
   * Attaches the live editor library and drupalSettings for
   * authorized administrators when the editor is enabled.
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
    $this->declareWhatTheGateVariesOn($attachments, $themeName);

    if (!$this->editorIsAvailable($themeName)) {
      return;
    }

    // Attach live-editor library.
    $attachments['#attached']['library'][] = 'apex_color_editor/live-editor';

    // Build drupalSettings for the live editor.
    $allRegions = $this->attributeProvider->getRegions();
    $regionGroups = $this->attributeProvider->getRegionGroups();
    // First-paint snapshot only; JS re-fetches via the loadAll endpoint.
    $currentColors = $this->stateReader->readState($themeName);

    $attachments['#attached']['drupalSettings']['apexColor'] = [
      'enabled' => TRUE,
      'theme' => $themeName,
      'regions' => $allRegions,
      'regionGroups' => $regionGroups,
      // Region → CSS selectors, matching the server renderer's shape so the
      // client preview reaches the same elements.
      'regionSelectors' => $this->buildRegionSelectorSets(),
      // Color attribute key → CSS custom property name.
      'colorVars' => $this->buildColorVarsMap(),
      'colorGroups' => $this->attributeProvider->getColorGroups(),
      'currentColors' => $currentColors,
      'colorFields' => $this->attributeProvider->getColorAttributeLabels(),
      'endpoints' => [
        'loadAll' => Url::fromRoute('apex_color_editor.load_all')->toString(),
        'save' => Url::fromRoute('apex_color_editor.save')->toString(),
        'wipeAll' => Url::fromRoute('apex_color_editor.wipe_all')->toString(),
      ],
    ];
  }

  /**
   * Implements hook_preprocess_page().
   *
   * Sets the live color editor enabled variable for the page
   * template.
   *
   * @param array<string, mixed> &$variables
   *   The template variables array.
   *
   * @param-out array<mixed> $variables
   */
  #[Hook('preprocess_page')]
  public function preprocessPage(array &$variables): void {
    $variables['apex_color_editor_enabled'] = FALSE;

    if (!$this->themeDetection->isApexTheme()) {
      return;
    }

    $activeTheme = $this->themeDetection->getActiveThemeName();
    // ThemeManager::render() collects `$variables['#cache']` from preprocess
    // functions and bubbles it, so this is the supported way to declare what
    // the gate below varies on.
    $this->declareWhatTheGateVariesOn($variables, $activeTheme);

    $variables['apex_color_editor_enabled'] =
      $this->editorIsAvailable($activeTheme);
  }

  /**
   * Implements hook_page_bottom().
   *
   * Renders the editor's toggle button into the page.
   *
   * Rendered server-side behind the same gate as `preprocessPage()`, so no
   * client round trip is needed.
   *
   * `page_bottom` rather than the theme's page template: core prints it from
   * `html.html.twig` (`apex_theme/templates/layout/html.html.twig:110`), so
   * it reaches every vertical without a theme edit.
   *
   * @param array<mixed> &$pageBottom
   *   The page bottom render array.
   */
  #[Hook('page_bottom')]
  public function pageBottom(array &$pageBottom): void {
    if (!$this->themeDetection->isApexTheme()) {
      return;
    }

    $themeName = $this->themeDetection->getActiveThemeName();
    $this->declareWhatTheGateVariesOn($pageBottom, $themeName);

    if (!$this->editorIsAvailable($themeName)) {
      return;
    }

    $pageBottom['apex_color_editor_button'] = [
      '#type' => 'component',
      '#component' => 'apex_color_editor:button',
    ];
  }

  /**
   * Whether the live editor is available to this user on this theme.
   *
   * The one gate for the library attachment, the panel shell variable and the
   * toggle button; they must agree. The permission is core's
   * `administer themes` on purpose: recoloring the site is not delegable.
   *
   * @param string $themeName
   *   The active theme machine name, which owns the settings object read.
   *
   * @return bool
   *   TRUE when the current user may use the editor and it is switched on.
   */
  private function editorIsAvailable(string $themeName): bool {
    if (!$this->currentUser->hasPermission('administer themes')) {
      return FALSE;
    }

    $config = $this->configFactory->get($themeName . '.settings');

    return (bool) ($config->get(ApexColorEditorDefaults::TOGGLE)
      ?? ApexColorEditorDefaults::TOGGLE_DEFAULT);
  }

  /**
   * Declares the cacheability of the editor's two-branch gate.
   *
   * The gate branches on `administer themes` and
   * `{theme}.settings:color_editor__on`. The metadata is applied before the
   * early returns because the negative case is a cached render too.
   *
   * It merges (`createFromRenderArray()` first) because `apex_color` declares
   * its own metadata on the same array and hook order is not fixed.
   *
   * @param array<mixed> $build
   *   The page attachments array or the preprocess variables array.
   * @param string $themeName
   *   The active theme machine name, which owns the settings object read.
   */
  private function declareWhatTheGateVariesOn(
    array &$build,
    string $themeName,
  ): void {
    $metadata = CacheableMetadata::createFromRenderArray($build);
    $metadata->addCacheContexts(['user.permissions', 'theme']);
    $metadata->addCacheTags(['config:' . $themeName . '.settings']);
    $metadata->applyTo($build);
  }

  /**
   * Builds the color attribute → CSS variable lookup for JS.
   *
   * Same source (RegionsProvider) as the server-side renderer.
   *
   * @return array<string, string>
   *   Attribute key → CSS custom property name.
   */
  private function buildColorVarsMap(): array {
    $map = [];
    foreach ($this->attributeProvider->getAttributeKeys() as $attrKey) {
      // Recursive domain guard: the config object cannot prove its key
      // types, so the declared shape is a promise, not a fact.
      // @phpstan-ignore function.alreadyNarrowedType
      if (!is_string($attrKey)) {
        continue;
      }
      $map[$attrKey] = $this->regionsProvider->getColorAttributeCssVar($attrKey);
    }
    return $map;
  }

  /**
   * Builds region → architecture-aware selector array for JS.
   *
   * Each entry matches `RegionsProvider::buildRegionSelectors()`:
   * - `apex_page` (cascade root): `['.apex-page']`.
   * - Wrappers / single regions: base + `> .apex-container__inner`.
   * - Slots: base + `> .apex-region-slot__inner`.
   *
   * The `__inner` selector lets descendants inherit the `--r-*` values.
   *
   * @return array<string, array<int, string>>
   *   Region machine name → list of CSS selectors.
   */
  private function buildRegionSelectorSets(): array {
    $sets = [];
    foreach (array_keys($this->regionsProvider->getRegions()) as $region) {
      if (!is_string($region)) {
        continue;
      }
      $sets[$region] = $this->regionsProvider->buildRegionSelectors($region);
    }
    return $sets;
  }

}
