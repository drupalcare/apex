<?php

declare(strict_types=1);

namespace Drupal\apex_injector\Service\Injector;

use Drupal\apex\Service\Css\ApexCssFileManagerInterface;
use Drupal\Core\Asset\LibraryDiscoveryCollector;
use Drupal\Core\File\FileExists;
use Drupal\Core\File\FileSystemInterface;
use Psr\Log\LoggerInterface;

/**
 * Manages CSS and JavaScript files for file-based injection.
 *
 * Files are the source of truth, stored in
 * public://apex_injector/{theme}/. Only enable flags are stored in
 * theme settings. Every operation takes the theme name explicitly, because
 * the flags and the code are both properties of one theme's settings.
 *
 * Two kinds of file live here:
 *
 * - The two dynamic files are registered assets (`<link>`/`<script>`), so they
 *   go through `ApexCssFileManagerInterface`, which owns their names and busts
 *   them by resetting core's global asset query string on every write. Their
 *   filenames are stable (`dynamic.css`, `dynamic.js`).
 * - The inline CSS file is a stored blob, read back and emitted inside a
 *   `<style>` tag. No URL points at it, so it needs no busting and keeps a
 *   fixed path.
 *
 * No content hash is stored in theme settings: it would have a second home
 * that could drift from the file's bytes, and a `?v=` query makes core refuse
 * to aggregate the dynamic files.
 *
 * @package Drupal\apex_injector\Service\Injector
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class InjectorFileManager implements InjectorFileManagerInterface {

  /**
   * Constructs an InjectorFileManager service.
   *
   * @param \Drupal\Core\File\FileSystemInterface $fileSystem
   *   The file system service.
   * @param \Psr\Log\LoggerInterface $logger
   *   The logger service.
   * @param \Drupal\apex\Service\Css\ApexCssFileManagerInterface $cssFileManager
   *   Owns the two dynamic files' names, lookup and lifetime.
   * @param \Drupal\Core\Asset\LibraryDiscoveryCollector $libraryDiscovery
   *   Cleared whenever a dynamic file is written or deleted. Whether the
   *   `css-dynamic` / `js-dynamic` libraries point at a real file or their
   *   empty placeholder is decided in hook_library_info_alter() and cached,
   *   so the cached definition would otherwise survive a save or delete.
   * @param \Drupal\apex_injector\Service\Injector\InjectorOptionsProviderInterface $optionsProvider
   *   Owns the per-theme file paths.
   */
  public function __construct(
    private readonly FileSystemInterface $fileSystem,
    private readonly LoggerInterface $logger,
    private readonly ApexCssFileManagerInterface $cssFileManager,
    private readonly LibraryDiscoveryCollector $libraryDiscovery,
    private readonly InjectorOptionsProviderInterface $optionsProvider,
  ) {}

  /*
   * Read operations.
   */

  /**
   * {@inheritdoc}
   */
  public function readInlineCssFile(string $themeName): string {
    return $this->readFile($this->optionsProvider->getCssInlineFileUri($themeName));
  }

  /**
   * {@inheritdoc}
   */
  public function readDynamicCssFile(string $themeName): string {
    return $this->readGeneratedFile(
      $this->optionsProvider->getCssDynamicFileUri($themeName)
    );
  }

  /**
   * {@inheritdoc}
   */
  public function readDynamicJsFile(string $themeName): string {
    return $this->readGeneratedFile(
      $this->optionsProvider->getJsDynamicFileUri($themeName)
    );
  }

  /*
   * Write operations.
   */

  /**
   * {@inheritdoc}
   */
  public function writeInlineCssFile(string $themeName, string $content): bool {
    if (!$this->prepareDirectory($themeName)) {
      return FALSE;
    }
    return $this->writeFile(
      $this->optionsProvider->getCssInlineFileUri($themeName),
      $content
    );
  }

  /**
   * {@inheritdoc}
   */
  public function writeDynamicCssFile(string $themeName, string $content): bool {
    $written = $this->cssFileManager->write(
      $this->optionsProvider->getCssDynamicFileUri($themeName),
      $content
    ) !== NULL;
    $this->libraryDiscovery->clear();
    return $written;
  }

  /**
   * {@inheritdoc}
   */
  public function writeDynamicJsFile(string $themeName, string $content): bool {
    $written = $this->cssFileManager->write(
      $this->optionsProvider->getJsDynamicFileUri($themeName),
      $content
    ) !== NULL;
    $this->libraryDiscovery->clear();
    return $written;
  }

  /*
   * Delete operations.
   */

  /**
   * {@inheritdoc}
   */
  public function deleteInlineCssFile(string $themeName): bool {
    return $this->deleteFile($this->optionsProvider->getCssInlineFileUri($themeName));
  }

  /**
   * {@inheritdoc}
   */
  public function deleteDynamicCssFile(string $themeName): bool {
    $this->cssFileManager->delete(
      $this->optionsProvider->getCssDynamicFileUri($themeName)
    );
    $this->libraryDiscovery->clear();
    return TRUE;
  }

  /**
   * {@inheritdoc}
   */
  public function deleteDynamicJsFile(string $themeName): bool {
    $this->cssFileManager->delete(
      $this->optionsProvider->getJsDynamicFileUri($themeName)
    );
    $this->libraryDiscovery->clear();
    return TRUE;
  }

  /*
   * File existence checks.
   */

  /**
   * {@inheritdoc}
   */
  public function inlineCssFileExists(string $themeName): bool {
    return $this->fileExists($this->optionsProvider->getCssInlineFileUri($themeName));
  }

  /**
   * {@inheritdoc}
   */
  public function dynamicCssFileExists(string $themeName): bool {
    return $this->cssFileManager->getUri(
      $this->optionsProvider->getCssDynamicFileUri($themeName)
    ) !== NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function dynamicJsFileExists(string $themeName): bool {
    return $this->cssFileManager->getUri(
      $this->optionsProvider->getJsDynamicFileUri($themeName)
    ) !== NULL;
  }

  /*
   * Asset URI resolution.
   */

  /**
   * {@inheritdoc}
   */
  public function getDynamicCssAssetUri(string $themeName): ?string {
    return $this->cssFileManager->getUri(
      $this->optionsProvider->getCssDynamicFileUri($themeName)
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getDynamicJsAssetUri(string $themeName): ?string {
    return $this->cssFileManager->getUri(
      $this->optionsProvider->getJsDynamicFileUri($themeName)
    );
  }

  /*
   * Utility methods.
   */

  /**
   * {@inheritdoc}
   */
  public function prepareDirectory(string $themeName): bool {
    $directory = $this->optionsProvider->getThemeDirectoryUri($themeName);

    $ready = $this->fileSystem->prepareDirectory(
      $directory,
      FileSystemInterface::CREATE_DIRECTORY | FileSystemInterface::MODIFY_PERMISSIONS
    );

    if (!$ready) {
      $this->logger->error('Failed to prepare directory for injector files: @dir', [
        '@dir' => $directory,
      ]);
      return FALSE;
    }

    return TRUE;
  }

  /*
   * Private helper methods.
   */

  /**
   * Reads back a generated file written via the shared manager.
   *
   * The URI is looked up through the manager, which owns whether the file
   * exists.
   *
   * @param string $baseUri
   *   The unhashed URI naming the asset.
   *
   * @return string
   *   The file content, or empty string when nothing is generated.
   */
  private function readGeneratedFile(string $baseUri): string {
    $uri = $this->cssFileManager->getUri($baseUri);
    return $uri === NULL ? '' : $this->readFile($uri);
  }

  /**
   * Reads content from a file.
   *
   * @param string $fileUri
   *   The file URI to read.
   *
   * @return string
   *   The file content, or empty string if file doesn't exist.
   */
  private function readFile(string $fileUri): string {
    try {
      $realPath = $this->fileSystem->realpath($fileUri);
      if ($realPath !== FALSE && is_file($realPath)) {
        $content = file_get_contents($realPath);
        return $content !== FALSE ? $content : '';
      }
    }
    catch (\Exception $e) {
      $this->logger->error('Failed to read file @file: @message', [
        '@file' => $fileUri,
        '@message' => $e->getMessage(),
      ]);
    }

    return '';
  }

  /**
   * Writes content to a file.
   *
   * The caller prepares the file's directory (::writeInlineCssFile(), the only
   * caller, has the theme name ::prepareDirectory() needs).
   *
   * @param string $fileUri
   *   The file URI to write.
   * @param string $content
   *   The content to write.
   *
   * @return bool
   *   TRUE if successful, FALSE on failure.
   */
  private function writeFile(string $fileUri, string $content): bool {
    try {
      $result = $this->fileSystem->saveData($content, $fileUri, FileExists::Replace);
      // @phpstan-ignore notIdentical.alwaysTrue
      return $result !== FALSE;
    }
    catch (\Exception $e) {
      $this->logger->error('Failed to write file @file: @message', [
        '@file' => $fileUri,
        '@message' => $e->getMessage(),
      ]);
      return FALSE;
    }
  }

  /**
   * Deletes a file if it exists.
   *
   * @param string $fileUri
   *   The file URI to delete.
   *
   * @return bool
   *   TRUE if deleted or didn't exist, FALSE on failure.
   */
  private function deleteFile(string $fileUri): bool {
    try {
      $realPath = $this->fileSystem->realpath($fileUri);
      if ($realPath !== FALSE && is_file($realPath)) {
        $this->fileSystem->delete($fileUri);
      }
      return TRUE;
    }
    catch (\Exception $e) {
      $this->logger->error('Failed to delete file @file: @message', [
        '@file' => $fileUri,
        '@message' => $e->getMessage(),
      ]);
      return FALSE;
    }
  }

  /**
   * Checks if a file exists.
   *
   * @param string $fileUri
   *   The file URI to check.
   *
   * @return bool
   *   TRUE if the file exists, FALSE otherwise.
   */
  private function fileExists(string $fileUri): bool {
    try {
      $realPath = $this->fileSystem->realpath($fileUri);
      return $realPath !== FALSE && is_file($realPath);
    }
    catch (\Exception $e) {
      return FALSE;
    }
  }

}
