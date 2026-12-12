<?php

declare(strict_types=1);

namespace Drupal\apex\Service\Css;

use Drupal\Core\Asset\AssetQueryStringInterface;
use Drupal\Core\File\Exception\FileException;
use Drupal\Core\File\FileExists;
use Drupal\Core\File\FileSystemInterface;
use Drupal\Core\StreamWrapper\StreamWrapperManager;
use Psr\Log\LoggerInterface;

/**
 * Owns where APEX's generated assets live and how they are busted.
 *
 * The contract is documented on the interface.
 *
 * @package Drupal\apex\Service\Css
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ApexCssFileManager implements ApexCssFileManagerInterface {

  /**
   * Constructs the generated-asset manager.
   *
   * @param \Drupal\Core\File\FileSystemInterface $fileSystem
   *   The file system service.
   * @param \Drupal\Core\Asset\AssetQueryStringInterface $assetQueryString
   *   Core's global asset cache-buster, reset on every write (busts the
   *   un-aggregated URL; see ::write()).
   * @param \Psr\Log\LoggerInterface $logger
   *   The logger channel.
   * @param string $appRoot
   *   The application root. A generated *script* has to be registered
   *   relative to it — see ::toDocrootRelativePath().
   */
  public function __construct(
    private readonly FileSystemInterface $fileSystem,
    private readonly AssetQueryStringInterface $assetQueryString,
    private readonly LoggerInterface $logger,
    private readonly string $appRoot,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function write(string $baseUri, string $contents): ?string {
    $directory = $this->parseDirectory($baseUri);

    if (!$this->fileSystem->prepareDirectory(
      $directory,
      FileSystemInterface::CREATE_DIRECTORY
      | FileSystemInterface::MODIFY_PERMISSIONS,
    )) {
      $this->logger->error(
        'Failed to prepare directory @dir for generated asset @asset.',
        ['@dir' => $directory, '@asset' => $baseUri],
      );
      return NULL;
    }

    // Identical bytes are a no-op, so a no-change save does not bust caches.
    if ($this->readIfExists($baseUri) === $contents) {
      return $baseUri;
    }

    try {
      $this->fileSystem->saveData($contents, $baseUri, FileExists::Replace);
    }
    catch (FileException $e) {
      $this->logger->error(
        'Failed to write generated asset @uri: @message',
        ['@uri' => $baseUri, '@message' => $e->getMessage()],
      );
      return NULL;
    }

    // The filename is stable, so reset core's global query string to bust
    // un-aggregated pages. With aggregation ON, AssetGroupSetHashTrait
    // already hashes the bytes of assets whose library has no version.
    $this->assetQueryString->reset();

    return $baseUri;
  }

  /**
   * {@inheritdoc}
   */
  public function getUri(string $baseUri): ?string {
    return $this->exists($baseUri) ? $baseUri : NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function delete(string $baseUri): void {
    if (!$this->exists($baseUri)) {
      return;
    }

    try {
      $this->fileSystem->delete($baseUri);
      $this->assetQueryString->reset();
    }
    catch (FileException) {
      // Nothing references a file we failed to remove, and the next
      // write replaces it regardless.
    }
  }

  /**
   * {@inheritdoc}
   */
  public function registerCss(
    array &$libraries,
    string $library,
    string $placeholder,
    ?string $uri,
    int $weight,
  ): void {
    if ($uri === NULL) {
      return;
    }
    if (
      !isset($libraries[$library]['css']['theme'])
      || !is_array($libraries[$library]['css']['theme'])
    ) {
      return;
    }

    unset($libraries[$library]['css']['theme'][$placeholder]);
    $libraries[$library]['css']['theme'][$uri] = ['apex_weight' => $weight];
  }

  /**
   * {@inheritdoc}
   */
  public function registerJs(
    array &$libraries,
    string $library,
    string $placeholder,
    ?string $uri,
  ): void {
    if ($uri === NULL) {
      return;
    }
    if (
      !isset($libraries[$library]['js'])
      || !is_array($libraries[$library]['js'])
    ) {
      return;
    }

    $path = $this->toDocrootRelativePath($uri);
    if ($path === NULL) {
      return;
    }

    unset($libraries[$library]['js'][$placeholder]);
    $libraries[$library]['js'][$path] = [];
  }

  /**
   * Converts a generated script's stream URI to a docroot-relative path.
   *
   * A script may not be registered by its `public://` URI: core's `locale`
   * module hands every `type: file` JS asset to `_locale_parse_js_file()`,
   * which throws on any path containing a colon (`locale.module:786-789`,
   * from `LocaleHooks::jsAlter()` at `:190-204`), giving HTTP 500 on every
   * page. Style sheets are unaffected, so ::registerCss() keeps the stream
   * URI. Core's own scripts are docroot-relative.
   *
   * The leading slash is required: the alter runs before resolution, so
   * `LibraryDiscoveryParser.php:205` prefixes a bare relative path with the
   * extension's directory (404). A source beginning with a single `/` is
   * stripped of it and kept relative to the Drupal root (`:172-185`).
   *
   * @param string $uri
   *   The generated script's stream URI.
   *
   * @return string|null
   *   A root-relative path with a leading slash, or NULL when the file
   *   resolves outside the docroot — in which case nothing is
   *   registered, because a missing script is recoverable and a fatal
   *   on every page is not.
   */
  private function toDocrootRelativePath(string $uri): ?string {
    $realpath = $this->fileSystem->realpath($uri);
    $root = $this->fileSystem->realpath($this->appRoot);

    if ($realpath === FALSE || $root === FALSE) {
      return NULL;
    }

    $prefix = rtrim($root, '/') . '/';
    if (!str_starts_with($realpath, $prefix)) {
      $this->logger->error(
        'Generated script @uri resolves to @path, outside the docroot @root, so it cannot be registered: core requires a docroot-relative path for a script asset.',
        ['@uri' => $uri, '@path' => $realpath, '@root' => $root],
      );
      return NULL;
    }

    return '/' . substr($realpath, strlen($prefix));
  }

  /**
   * {@inheritdoc}
   */
  public function pin(
    array &$css,
    ?string $uri,
    int $weight,
    ?string $marker = NULL,
  ): void {
    if ($uri === NULL) {
      return;
    }

    foreach ($css as $key => $item) {
      if (isset($item['data']) && $item['data'] === $uri) {
        $css[$key]['group'] = CSS_AGGREGATE_THEME;
        $css[$key]['weight'] = $weight;

        if ($marker !== NULL) {
          // Both are required: the flag gives an element to label, the
          // label gives a handle other than the changeable filename.
          $css[$key]['preprocess'] = FALSE;
          $css[$key]['attributes']['data-apex-generated'] = $marker;
        }

        return;
      }
    }
  }

  /**
   * Returns a generated asset's directory, validating the URI shape.
   *
   * @param string $baseUri
   *   The stream URI naming the asset.
   *
   * @return string
   *   The directory URI.
   *
   * @throws \InvalidArgumentException
   *   If the URI is not a stream URI (a non-stream path works only at the
   *   site root, see the interface).
   */
  private function parseDirectory(string $baseUri): string {
    if (StreamWrapperManager::getScheme($baseUri) === FALSE) {
      throw new \InvalidArgumentException(
        'APEX generated assets must be named by a stream URI (e.g. '
        . 'public://apex/region-backgrounds.css); got: ' . $baseUri,
      );
    }

    $slash = strrpos($baseUri, '/');
    if ($slash === FALSE) {
      throw new \InvalidArgumentException(
        'APEX generated asset URI must name a file in a directory; got: '
        . $baseUri,
      );
    }

    return substr($baseUri, 0, $slash);
  }

  /**
   * Checks whether a URI names an existing, non-empty file.
   *
   * @param string $uri
   *   The stream URI to check.
   *
   * @return bool
   *   TRUE if the file exists and has content.
   */
  private function exists(string $uri): bool {
    $realpath = $this->fileSystem->realpath($uri);

    return $realpath !== FALSE
      && is_file($realpath)
      && filesize($realpath) > 0;
  }

  /**
   * Reads a generated asset, or NULL when it is not there.
   *
   * @param string $uri
   *   The stream URI to read.
   *
   * @return string|null
   *   The file contents, or NULL.
   */
  private function readIfExists(string $uri): ?string {
    if (!$this->exists($uri)) {
      return NULL;
    }

    $realpath = $this->fileSystem->realpath($uri);
    $contents = @file_get_contents((string) $realpath);

    return $contents === FALSE ? NULL : $contents;
  }

}
