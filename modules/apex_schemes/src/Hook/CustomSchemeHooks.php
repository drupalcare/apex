<?php

declare(strict_types=1);

namespace Drupal\apex_schemes\Hook;

use Drupal\apex\Service\Css\ApexCssFileManagerInterface;
use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex_schemes\ColorSchemeInterface;
use Drupal\apex_schemes\Service\ColorScheme\ColorSchemeRegistryInterface;
use Drupal\apex_schemes\Service\ColorScheme\CustomSchemeCssGeneratorInterface;
use Drupal\apex_schemes\Service\ColorScheme\SchemeLibraryInvalidatorInterface;
use Drupal\Core\Cache\CacheTagsInvalidatorInterface;
use Drupal\Core\Config\ConfigInstallerInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Logger\LoggerChannelInterface;

/**
 * The CSS lifetime of a custom (entity-backed) color scheme.
 *
 * Separate from ApexSchemesHooks because the two alter different
 * extensions' libraries: that one swaps `apex_schemes`'s own per-scheme
 * libraries between light/dark/mixed, this one displaces the parent's
 * `apex/color-scheme` style sheet with the active custom scheme's file. The
 * CSS is generated from stored hex values; no provider is called.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class CustomSchemeHooks {

  /**
   * Constructs CustomSchemeHooks.
   *
   * @param \Drupal\apex_schemes\Service\ColorScheme\CustomSchemeCssGeneratorInterface $cssGenerator
   *   The custom scheme CSS generator service.
   * @param \Drupal\apex\Service\ThemeDetectionServiceInterface $themeDetection
   *   The theme detection service.
   * @param \Drupal\Core\Logger\LoggerChannelInterface $logger
   *   The logger channel.
   * @param \Drupal\Core\Cache\CacheTagsInvalidatorInterface $cacheTagsInvalidator
   *   The cache tags invalidator.
   * @param \Drupal\apex_schemes\Service\ColorScheme\ColorSchemeRegistryInterface $colorSchemeRegistry
   *   The color scheme registry service.
   * @param \Drupal\apex_schemes\Service\ColorScheme\SchemeLibraryInvalidatorInterface $libraryInvalidator
   *   Clears library discovery and this request's negotiation together.
   * @param \Drupal\Core\Config\ConfigInstallerInterface $configInstaller
   *   The config installer, used to check config sync state.
   * @param \Drupal\apex\Service\Css\ApexCssFileManagerInterface $assets
   *   Owns how a generated asset is registered and pinned.
   */
  public function __construct(
    private readonly CustomSchemeCssGeneratorInterface $cssGenerator,
    private readonly ThemeDetectionServiceInterface $themeDetection,
    private readonly LoggerChannelInterface $logger,
    private readonly CacheTagsInvalidatorInterface $cacheTagsInvalidator,
    private readonly ColorSchemeRegistryInterface $colorSchemeRegistry,
    private readonly SchemeLibraryInvalidatorInterface $libraryInvalidator,
    private readonly ConfigInstallerInterface $configInstaller,
    private readonly ApexCssFileManagerInterface $assets,
  ) {}

  /**
   * Implements hook_library_info_alter().
   *
   * Points the parent's apex/color-scheme library at the custom scheme's
   * generated style sheet when a custom scheme is the active one.
   *
   * @param array<string, mixed> $libraries
   *   An array of library definitions keyed by library name.
   * @param string $extension
   *   The name of the extension that registered the libraries.
   */
  #[Hook('library_info_alter')]
  public function libraryInfoAlter(array &$libraries, string $extension): void {
    // Only alter the parent module's libraries. This module's own per-scheme
    // libraries are named per selection in ApexSchemesHooks::libraryInfoBuild()
    // and need no alter.
    if ($extension !== 'apex') {
      return;
    }

    // Skip during config sync operations.
    if ($this->configInstaller->isSyncing()) {
      return;
    }

    try {
      // Check if APEX theme is active.
      if (!$this->themeDetection->isApexTheme()) {
        return;
      }

      // Get the active custom scheme (checks theme_category === 'custom').
      $scheme = $this->cssGenerator->getActiveScheme();

      if ($scheme === NULL) {
        return;
      }

      // Rewritten, not reused because it exists: the file may come from an
      // older generator (SchemeStylesheets::customUri() says why). generate()
      // writes nothing when the bytes match.
      if ($scheme->hasColors()) {
        $this->cssGenerator->generate($scheme);
      }

      $cssAssetUri = $this->cssGenerator->getCssAssetUri($scheme);
      if ($cssAssetUri === NULL) {
        return;
      }

      // `apex/color-scheme` is the parent's, and a predefined scheme may
      // already have registered a style sheet on it; two would both load, so
      // the custom scheme displaces it. Only done once the custom style sheet
      // is known to exist, or the library would be left empty. The
      // placeholder swap that follows belongs to the shared manager.
      if (isset($libraries['color-scheme']['css']['theme'])
        && is_array($libraries['color-scheme']['css']['theme'])
      ) {
        foreach (array_keys($libraries['color-scheme']['css']['theme']) as $key) {
          if (str_contains((string) $key, 'apex')
            || str_contains((string) $key, 'public://')
          ) {
            unset($libraries['color-scheme']['css']['theme'][$key]);
          }
        }
      }

      // Weight 998: after the injector's dynamic CSS (950), before
      // region colors (999), which are meant to override the scheme.
      $this->assets->registerCss(
        $libraries,
        'color-scheme',
        'css/color-scheme-placeholder.css',
        $cssAssetUri,
        998,
      );
    }
    catch (\Exception $e) {
      // Log error but don't break page rendering.
      $this->logger->warning('Error in library_info_alter: @message', [
        '@message' => $e->getMessage(),
      ]);
    }
  }

  /**
   * Implements hook_ENTITY_TYPE_insert() for color_scheme.
   *
   * Refreshes the scheme's style sheet if one exists (it is in use).
   *
   * @param \Drupal\Core\Entity\EntityInterface $entity
   *   The entity being inserted.
   */
  #[Hook('color_scheme_insert')]
  public function colorSchemeInsert(EntityInterface $entity): void {
    if (!$entity instanceof ColorSchemeInterface) {
      return;
    }

    // Refresh the style sheet only if it exists, which it does only while the
    // scheme is (or recently was) in use; an unused scheme gets none. A new
    // name (mode or ground set changed) is written when a page in use asks
    // for it (SchemeStylesheetsInterface), after the library rebuild below.
    if ($entity->hasColors() && $this->cssGenerator->cssFileExists($entity)) {
      $this->cssGenerator->generate($entity);
    }

    // Clear the color scheme registry cache so the new scheme appears in lists.
    $this->clearRegistryCache();
  }

  /**
   * Implements hook_ENTITY_TYPE_update() for color_scheme.
   *
   * Refreshes the scheme's style sheet if one exists (it is in use).
   *
   * @param \Drupal\Core\Entity\EntityInterface $entity
   *   The entity being updated.
   */
  #[Hook('color_scheme_update')]
  public function colorSchemeUpdate(EntityInterface $entity): void {
    $this->colorSchemeInsert($entity);
  }

  /**
   * Implements hook_ENTITY_TYPE_delete() for color_scheme.
   *
   * The scheme's style sheet is not deleted here: a cached page may still
   * link it. It is no longer in use, so SchemeFileGarbageCollector deletes it
   * after core's `aggregate_gc_threshold` (owner ruling Q1).
   *
   * @param \Drupal\Core\Entity\EntityInterface $entity
   *   The entity being deleted.
   */
  #[Hook('color_scheme_delete')]
  public function colorSchemeDelete(EntityInterface $entity): void {
    if (!$entity instanceof ColorSchemeInterface) {
      return;
    }

    // Clear the color scheme registry cache so the scheme is removed from
    // lists.
    $this->clearRegistryCache();
  }

  /**
   * Clears the color scheme registry and library discovery caches.
   *
   * Called when custom color schemes are created, updated, or deleted
   * to ensure the registry and libraries reflect the current state.
   */
  private function clearRegistryCache(): void {
    // Clear the color scheme registry cache.
    try {
      $this->colorSchemeRegistry->clearCache();
    }
    catch (\Exception $e) {
      $this->logger->warning(
        'Registry clear failed: @error',
        ['@error' => $e->getMessage()],
      );
    }

    // Clear the library discovery cache so dynamically built libraries are
    // refreshed, and this request's negotiation, which may name the scheme.
    try {
      $this->libraryInvalidator->invalidate();
    }
    catch (\Exception $e) {
      $this->logger->warning(
        'Library discovery clear failed: @error',
        ['@error' => $e->getMessage()],
      );
    }

    // Invalidate render cache so pages pick up the new library.
    try {
      $this->cacheTagsInvalidator->invalidateTags(['rendered']);
    }
    catch (\Exception $e) {
      $this->logger->warning(
        'Render cache invalidation failed: @error',
        ['@error' => $e->getMessage()],
      );
    }
  }

}
