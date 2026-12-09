<?php

declare(strict_types=1);

namespace Drupal\apex\Service\Document;

use Drupal\Core\Asset\AssetQueryStringInterface;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Extension\ExtensionPathResolver;
use Drupal\Core\File\FileUrlGeneratorInterface;

/**
 * The style sheets every APEX standalone page links, in order.
 *
 * Moved into the APEX parent from apex_blueprint (BlueprintStylesheets), so
 * the parent's own standalone page can use it without depending on a
 * sub-module. Each page is a document of its own: no Drupal theme, region, block, menu,
 * toolbar or script is in it. It still wears the site's design by linking
 * three style sheets that hold only design facts:
 *
 * - apex_theme's token files (`css/base/apex-tokens.css`,
 *   `css/base/apex-variables.css`): custom properties on :root only, no
 *   selectors that could style the page's own markup;
 * - the files of every StandaloneStylesheetContributorInterface service
 *   (tag `apex.standalone_stylesheet_contributor`), for example the active
 *   color scheme's palette when apex_schemes is installed;
 * - this module's `css/standalone/standalone-page.css`, the look every
 *   standalone page shares, then the calling page's own style sheets
 *   (apex_patterns adds its wireframes, the features page its tables).
 *
 * With no contributor the page uses the tokens' neutrals.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class StandaloneStylesheets implements StandaloneStylesheetsInterface {

  /**
   * The look every standalone page shares, relative to this module.
   */
  public const SHARED_STYLESHEET = 'css/standalone/standalone-page.css';

  /**
   * Apex_theme's token files, relative to the theme.
   */
  private const TOKEN_FILES = [
    'css/base/apex-tokens.css',
    'css/base/apex-variables.css',
  ];

  /**
   * Constructs a StandaloneStylesheets service.
   *
   * @param \Drupal\Core\File\FileUrlGeneratorInterface $fileUrlGenerator
   *   Turns file paths and stream URIs into URLs.
   * @param \Drupal\Core\Extension\ExtensionPathResolver $pathResolver
   *   Locates apex_theme and this module (a public API; the extension lists
   *   it replaces are @internal).
   * @param \Drupal\Core\Asset\AssetQueryStringInterface $assetQueryString
   *   Core's cache-busting query string.
   * @param iterable<\Drupal\apex\Service\Document\StandaloneStylesheetContributorInterface> $contributors
   *   Services tagged apex.standalone_stylesheet_contributor, by priority.
   */
  public function __construct(
    private readonly FileUrlGeneratorInterface $fileUrlGenerator,
    private readonly ExtensionPathResolver $pathResolver,
    private readonly AssetQueryStringInterface $assetQueryString,
    private readonly iterable $contributors,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function urls(CacheableMetadata $cacheability, array $extraPaths = []): array {
    $paths = [];
    $themePath = $this->pathResolver->getPath('theme', 'apex_theme');
    foreach (self::TOKEN_FILES as $file) {
      $paths[] = $themePath . '/' . $file;
    }
    foreach ($this->contributors as $contributor) {
      $paths = [...$paths, ...$contributor->paths($cacheability)];
    }
    $paths[] = $this->pathResolver->getPath('module', 'apex') . '/' . self::SHARED_STYLESHEET;
    $paths = [...$paths, ...$extraPaths];

    $query = $this->assetQueryString->get();
    return array_map(
      fn (string $path): string => $this->fileUrlGenerator->generateString($path) . '?' . $query,
      $paths,
    );
  }

}
