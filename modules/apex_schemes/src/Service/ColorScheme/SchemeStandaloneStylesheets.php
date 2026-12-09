<?php

declare(strict_types=1);

namespace Drupal\apex_schemes\Service\ColorScheme;

use Drupal\apex\Service\Document\StandaloneStylesheetContributorInterface;
use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\Core\Asset\LibraryDiscoveryInterface;
use Drupal\Core\Cache\CacheableMetadata;

/**
 * Gives APEX standalone pages the site's active color scheme palette.
 *
 * Chooses the scheme with the same negotiator and registry the site uses
 * (ApexSchemesHooks::pageAttachmentsAlter()), for its `--apex-scheme-*`
 * palette on :root. The scheme's region rules target the theme's region
 * classes, which a standalone page does not use, so only the palette applies.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class SchemeStandaloneStylesheets implements StandaloneStylesheetContributorInterface {

  /**
   * Constructs a SchemeStandaloneStylesheets service.
   *
   * @param \Drupal\apex_schemes\Service\ColorScheme\ColorSchemeNegotiatorInterface $schemeNegotiator
   *   Decides the active scheme.
   * @param \Drupal\apex_schemes\Service\ColorScheme\ColorSchemeRegistryInterface $schemeRegistry
   *   Names the scheme's library.
   * @param \Drupal\Core\Asset\LibraryDiscoveryInterface $libraryDiscovery
   *   Reads the scheme library's CSS files.
   * @param \Drupal\apex\Service\ThemeDetectionServiceInterface $themeDetection
   *   The active theme.
   */
  public function __construct(
    private readonly ColorSchemeNegotiatorInterface $schemeNegotiator,
    private readonly ColorSchemeRegistryInterface $schemeRegistry,
    private readonly LibraryDiscoveryInterface $libraryDiscovery,
    private readonly ThemeDetectionServiceInterface $themeDetection,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function paths(CacheableMetadata $cacheability): array {
    $result = $this->schemeNegotiator->negotiate(
      $this->themeDetection->getActiveThemeName(),
    );
    $cacheability->addCacheableDependency($result->cacheability);
    $schemeId = $result->schemeId;
    if ($schemeId === NULL || in_array($schemeId, ['none', '_none'], TRUE)) {
      return [];
    }
    // The negotiated page mode and backgrounds: a predefined scheme is one
    // style sheet per pair, named in its library.
    $library = $this->schemeRegistry->getLibraryName(
      $schemeId,
      $result->mode,
      $result->groundSet,
    );
    if ($library === NULL || !str_contains($library, '/')) {
      return [];
    }
    [$extension, $name] = explode('/', $library, 2);
    $definition = $this->libraryDiscovery->getLibraryByName($extension, $name);
    $files = [];
    foreach ($definition['css'] ?? [] as $asset) {
      if (is_array($asset) && is_string($asset['data'] ?? NULL) && ($asset['type'] ?? 'file') === 'file') {
        $files[] = $asset['data'];
      }
    }
    return $files;
  }

}
