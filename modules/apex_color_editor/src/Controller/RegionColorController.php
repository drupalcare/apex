<?php

declare(strict_types=1);

namespace Drupal\apex_color_editor\Controller;

use Drupal\apex\Service\Cache\CacheManagerInterface;
use Drupal\apex_color\Service\Color\RegionColorCssServiceInterface;
use Drupal\apex_color\Service\Color\RegionColorStateReaderInterface;
use Drupal\apex_color\Service\Color\RegionColorStateWriterInterface;
use Drupal\Core\Asset\AssetQueryStringInterface;
use Drupal\Core\Cache\Cache;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\Extension\ThemeExtensionList;
use Drupal\Core\File\FileUrlGeneratorInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * Controller for region color API endpoints.
 *
 * Three JSON endpoints are the module's whole HTTP surface: read every
 * region's saved colors, write a diff, and wipe the lot. CSS regeneration is
 * called explicitly after each config change. There is no per-region
 * endpoint or reset by design; `wipeAll()` is the only reset.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class RegionColorController implements ContainerInjectionInterface {

  /**
   * Constructs a RegionColorController.
   *
   * @param \Drupal\apex_color\Service\Color\RegionColorStateReaderInterface $stateReader
   *   Fresh-config reader for the bulk load endpoint.
   * @param \Drupal\apex_color\Service\Color\RegionColorStateWriterInterface $stateWriter
   *   Validated writer for the save and wipe operations.
   * @param \Drupal\apex_color\Service\Color\RegionColorCssServiceInterface $cssGenerator
   *   The CSS generator service.
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   The config factory for cache reset.
   * @param \Drupal\apex\Service\Cache\CacheManagerInterface $cacheManager
   *   The cache manager service.
   * @param \Drupal\Core\Extension\ThemeExtensionList $themeList
   *   The theme extension list for validation.
   * @param \Drupal\Core\File\FileUrlGeneratorInterface $fileUrlGenerator
   *   Turns the generated stylesheet's stream URI into a URL for the JS
   *   `<link href>`.
   * @param \Drupal\Core\Asset\AssetQueryStringInterface $assetQueryString
   *   Core's global cache buster, appended as CssCollectionRenderer does; the
   *   stylesheet's filename is constant.
   * @param \Psr\Log\LoggerInterface $logger
   *   The logger service.
   */
  public function __construct(
    private readonly RegionColorStateReaderInterface $stateReader,
    private readonly RegionColorStateWriterInterface $stateWriter,
    private readonly RegionColorCssServiceInterface $cssGenerator,
    private readonly ConfigFactoryInterface $configFactory,
    private readonly CacheManagerInterface $cacheManager,
    private readonly ThemeExtensionList $themeList,
    private readonly FileUrlGeneratorInterface $fileUrlGenerator,
    private readonly AssetQueryStringInterface $assetQueryString,
    private readonly LoggerInterface $logger,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new self(
      $container->get('apex_color.region_state_reader'),
      $container->get('apex_color.region_state_writer'),
      $container->get('apex_color.css_generator'),
      $container->get('config.factory'),
      $container->get('apex.cache_manager'),
      $container->get('extension.list.theme'),
      $container->get('file_url_generator'),
      $container->get('asset.query_string'),
      $container->get('logger.channel.apex_color'),
    );
  }

  /**
   * Returns the bulk saved region color state for a theme.
   *
   * Live Editor panel-open endpoint. Always reads fresh from config, never
   * the stale `drupalSettings.apexColor.currentColors`.
   *
   * @param \Symfony\Component\HttpFoundation\Request $request
   *   The request. `?theme={name}` optional; defaults to `apex_theme`.
   *
   * @return \Symfony\Component\HttpFoundation\JsonResponse
   *   `{ ok, themeName, regions: {regionId: {attr: hex}} }`.
   */
  public function loadAll(Request $request): JsonResponse {
    $theme = $this->validateThemeName($request->query->get('theme'));
    if ($theme === NULL) {
      return new JsonResponse([
        'ok' => FALSE,
        'message' => 'Invalid theme name.',
      ], 400);
    }

    try {
      // Reset so the snapshot reflects a write from another tab.
      $this->configFactory->reset($theme . '.settings');

      return new JsonResponse([
        'ok' => TRUE,
        'themeName' => $theme,
        'regions' => $this->stateReader->readState($theme),
      ]);
    }
    catch (\Exception $e) {
      return new JsonResponse([
        'ok' => FALSE,
        'message' => $this->handleException($e, 'Load colors'),
      ], 500);
    }
  }

  /**
   * Saves region colors.
   *
   * @param \Symfony\Component\HttpFoundation\Request $request
   *   The request object.
   *
   * @return \Symfony\Component\HttpFoundation\JsonResponse
   *   JSON response.
   */
  public function save(Request $request): JsonResponse {
    $content = $request->getContent();
    $data = json_decode($content, TRUE);

    if (empty($data['regions']) || !is_array($data['regions'])) {
      return new JsonResponse([
        'status' => 'error',
        'message' => 'Invalid data format. Expected "regions" array.',
      ], 400);
    }

    $theme = $this->requestedTheme($data);
    if ($theme === NULL) {
      return new JsonResponse([
        'status' => 'error',
        'message' => 'Invalid theme name.',
      ], 400);
    }

    try {
      $success = $this->stateWriter->writeState(
        $data['regions'],
        $theme,
      );

      if ($success) {
        $this->regenerateAfterSave($theme);
        $rejected = $this->rejectedColors($data['regions'], $theme);

        return new JsonResponse([
          'ok' => TRUE,
          'status' => 'success',
          'message' => $rejected === []
            ? 'Colors saved successfully.'
            : 'Some colors were not valid and were not saved.',
          // "region.attribute" for every non-empty value the writer skipped;
          // writeState() skips invalid entries yet still returns TRUE.
          'rejected' => $rejected,
          // Cache-busted style sheet URL, or NULL when the file was deleted.
          'cssUrl' => $this->resolveCssUrl(),
        ]);
      }

      return new JsonResponse([
        'status' => 'error',
        'message' => 'Failed to save colors.',
      ], 500);
    }
    catch (\Exception $e) {
      return new JsonResponse([
        'status' => 'error',
        'message' => $this->handleException($e, 'Save colors'),
      ], 500);
    }
  }

  /**
   * Wipes all region colors.
   *
   * The only reset path: clears every region, deletes the generated
   * style sheet, and answers `cssUrl: NULL` so the client removes the `<link>`.
   *
   * @param \Symfony\Component\HttpFoundation\Request $request
   *   The request object.
   *
   * @return \Symfony\Component\HttpFoundation\JsonResponse
   *   JSON response.
   */
  public function wipeAll(Request $request): JsonResponse {
    $content = $request->getContent();
    $data = json_decode($content, TRUE);
    $theme = $this->requestedTheme($data);
    if ($theme === NULL) {
      return new JsonResponse([
        'status' => 'error',
        'message' => 'Invalid theme name.',
      ], 400);
    }

    try {
      $success = $this->stateWriter->wipeAll($theme);

      if ($success) {
        $this->configFactory->reset($theme . '.settings');
        $this->cssGenerator->delete();
        Cache::invalidateTags(['config:' . $theme . '.settings']);
        $this->cacheManager->flushCssJs();

        return new JsonResponse([
          'ok' => TRUE,
          'status' => 'success',
          'message' => 'All region colors have been wiped.',
          // File deleted by cssGenerator->delete() — no URL to swap to.
          'cssUrl' => NULL,
        ]);
      }

      return new JsonResponse([
        'status' => 'error',
        'message' => 'Failed to wipe colors.',
      ], 500);
    }
    catch (\Exception $e) {
      return new JsonResponse([
        'status' => 'error',
        'message' => $this->handleException($e, 'Wipe all colors'),
      ], 500);
    }
  }

  /**
   * Resets config cache, regenerates CSS, and invalidates caches.
   *
   * @param string $theme
   *   The theme machine name.
   */
  private function regenerateAfterSave(string $theme): void {
    $this->configFactory->reset($theme . '.settings');

    $cssResult = $this->cssGenerator->regenerate(TRUE, $theme);
    if (!$cssResult) {
      $this->cssGenerator->delete();
    }

    Cache::invalidateTags(['config:' . $theme . '.settings']);
    $this->cacheManager->flushCssJs();
  }

  /**
   * Resolves the theme named in a decoded request body.
   *
   * The body is untrusted JSON: a "theme" that is neither a string nor NULL
   * (array, number, boolean) is rejected here, before the typed validator.
   *
   * @param mixed $data
   *   The decoded request body.
   *
   * @return string|null
   *   The validated theme name, or NULL if invalid.
   */
  private function requestedTheme(mixed $data): ?string {
    $themeName = is_array($data) ? ($data['theme'] ?? NULL) : NULL;
    if ($themeName !== NULL && !is_string($themeName)) {
      return NULL;
    }

    return $this->validateThemeName($themeName);
  }

  /**
   * Validates and sanitizes a theme name.
   *
   * @param string|null $themeName
   *   The theme name to validate.
   *
   * @return string|null
   *   The validated theme name, or NULL if invalid.
   */
  private function validateThemeName(?string $themeName): ?string {
    if ($themeName === NULL || $themeName === '') {
      return 'apex_theme';
    }

    if (!preg_match('/^[a-z][a-z0-9_]*$/', $themeName)) {
      return NULL;
    }

    try {
      $this->themeList->get($themeName);
      return $themeName;
    }
    catch (\Exception) {
      return NULL;
    }
  }

  /**
   * Logs an exception and returns a safe error message.
   *
   * @param \Exception $e
   *   The exception to log.
   * @param string $context
   *   Context description for the log entry.
   *
   * @return string
   *   A safe, user-friendly error message.
   */
  private function handleException(
    \Exception $e,
    string $context,
  ): string {
    $this->logger->error('@context: @message', [
      '@context' => $context,
      '@message' => $e->getMessage(),
    ]);
    return 'An error occurred. Try again.';
  }

  /**
   * Resolves the region-colors style sheet to a browser-usable URL.
   *
   * The generator returns a `public://` stream URI, useless in a
   * `<link href>`; the Live Editor JS swaps the href directly rather than via
   * the library system.
   *
   * It must produce what core renders in `CssCollectionRenderer::render()`
   * for a non-aggregate file: `generateString()` plus core's global asset
   * query string. The filename is constant, so without the query string every
   * save returns the same URL for different bytes.
   * `ApexCssFileManager::write()` resets the query string on each content
   * change; matching core also lets the next page load reuse the fetch.
   *
   * @return string|null
   *   The style sheet URL, or NULL when the saved diff resolved to empty
   *   CSS and the file was deleted.
   */
  private function resolveCssUrl(): ?string {
    $uri = $this->cssGenerator->getCssAssetUri();
    if ($uri === NULL) {
      return NULL;
    }

    $url = $this->fileUrlGenerator->generateString($uri);
    $separator = str_contains($url, '?') ? '&' : '?';

    return $url . $separator . $this->assetQueryString->get();
  }

  /**
   * Returns the submitted colors that did not reach the stored config.
   *
   * Reads the state back after the write, the same way apex_ai_bridge's
   * SetRegionColors detects skipped entries, so the writer's validation
   * stays its single owner.
   *
   * @param array<mixed> $submitted
   *   The request's region => attribute => value diff, untrusted.
   * @param string $theme
   *   The theme that was written.
   *
   * @return list<string>
   *   "region.attribute" keys whose non-empty value was not stored.
   */
  private function rejectedColors(array $submitted, string $theme): array {
    $this->configFactory->reset($theme . '.settings');
    $stored = $this->stateReader->readState($theme);

    $rejected = [];
    foreach ($submitted as $region => $colors) {
      if (!is_string($region) || !is_array($colors)) {
        continue;
      }
      foreach ($colors as $attribute => $value) {
        if (!is_string($attribute) || !is_string($value) || $value === '') {
          continue;
        }
        if (($stored[$region][$attribute] ?? NULL) !== $value) {
          $rejected[] = $region . '.' . $attribute;
        }
      }
    }

    return $rejected;
  }

}
