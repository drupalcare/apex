<?php

declare(strict_types=1);

namespace Drupal\apex_injector\Service\Injector;

/**
 * Interface for Injector File Manager service.
 *
 * Handles reading, writing, and deleting CSS and JavaScript files
 * for file-based code injection. Files are the source of truth,
 * written only on form submit.
 *
 * @package Drupal\apex_injector\Service\Injector
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface InjectorFileManagerInterface {

  /*
   * Read operations - Used by forms to load content.
   */

  /**
   * Reads content from a theme's inline CSS file.
   *
   * @param string $themeName
   *   The theme machine name.
   *
   * @return string
   *   The CSS content, or empty string if file doesn't exist.
   */
  public function readInlineCssFile(string $themeName): string;

  /**
   * Reads content from a theme's dynamic CSS file.
   *
   * @param string $themeName
   *   The theme machine name.
   *
   * @return string
   *   The CSS content, or empty string if file doesn't exist.
   */
  public function readDynamicCssFile(string $themeName): string;

  /**
   * Reads content from a theme's dynamic JS file.
   *
   * @param string $themeName
   *   The theme machine name.
   *
   * @return string
   *   The JS content, or empty string if file doesn't exist.
   */
  public function readDynamicJsFile(string $themeName): string;

  /*
   * Write operations - Used by form submit.
   */

  /**
   * Writes content to a theme's inline CSS file.
   *
   * @param string $themeName
   *   The theme machine name.
   * @param string $content
   *   The CSS content to write.
   *
   * @return bool
   *   TRUE if the file was written successfully, FALSE on failure.
   */
  public function writeInlineCssFile(string $themeName, string $content): bool;

  /**
   * Writes content to a theme's dynamic CSS file.
   *
   * @param string $themeName
   *   The theme machine name.
   * @param string $content
   *   The CSS content to write.
   *
   * @return bool
   *   TRUE if the file was written successfully, FALSE on failure.
   */
  public function writeDynamicCssFile(string $themeName, string $content): bool;

  /**
   * Writes content to a theme's dynamic JS file.
   *
   * @param string $themeName
   *   The theme machine name.
   * @param string $content
   *   The JavaScript content to write.
   *
   * @return bool
   *   TRUE if the file was written successfully, FALSE on failure.
   */
  public function writeDynamicJsFile(string $themeName, string $content): bool;

  /*
   * Delete operations - Used when content is cleared.
   */

  /**
   * Deletes a theme's inline CSS file if it exists.
   *
   * @param string $themeName
   *   The theme machine name.
   *
   * @return bool
   *   TRUE if the file was deleted or didn't exist, FALSE on failure.
   */
  public function deleteInlineCssFile(string $themeName): bool;

  /**
   * Deletes a theme's dynamic CSS file if it exists.
   *
   * @param string $themeName
   *   The theme machine name.
   *
   * @return bool
   *   TRUE if the file was deleted or didn't exist, FALSE on failure.
   */
  public function deleteDynamicCssFile(string $themeName): bool;

  /**
   * Deletes a theme's dynamic JS file if it exists.
   *
   * @param string $themeName
   *   The theme machine name.
   *
   * @return bool
   *   TRUE if the file was deleted or didn't exist, FALSE on failure.
   */
  public function deleteDynamicJsFile(string $themeName): bool;

  /*
   * File existence checks - Used by attachment logic.
   */

  /**
   * Checks if a theme's inline CSS file exists.
   *
   * @param string $themeName
   *   The theme machine name.
   *
   * @return bool
   *   TRUE if the file exists, FALSE otherwise.
   */
  public function inlineCssFileExists(string $themeName): bool;

  /**
   * Checks if a theme's dynamic CSS file exists.
   *
   * @param string $themeName
   *   The theme machine name.
   *
   * @return bool
   *   TRUE if the file exists, FALSE otherwise.
   */
  public function dynamicCssFileExists(string $themeName): bool;

  /**
   * Checks if a theme's dynamic JS file exists.
   *
   * @param string $themeName
   *   The theme machine name.
   *
   * @return bool
   *   TRUE if the file exists, FALSE otherwise.
   */
  public function dynamicJsFileExists(string $themeName): bool;

  /*
   * Asset URI resolution - Used for library attachment.
   */

  /**
   * Gets the registrable stream URI of a theme's dynamic CSS file.
   *
   * A `public://` URI, not a URL, and it takes no hash: the content hash
   * is in the filename. See
   * `\Drupal\apex\Service\Css\ApexCssFileManagerInterface`.
   *
   * @param string $themeName
   *   The theme machine name.
   *
   * @return string|null
   *   The stream URI of the current generation, or NULL if no dynamic
   *   CSS has been written.
   */
  public function getDynamicCssAssetUri(string $themeName): ?string;

  /**
   * Gets the registrable stream URI of a theme's dynamic JS file.
   *
   * @param string $themeName
   *   The theme machine name.
   *
   * @return string|null
   *   The stream URI of the current generation, or NULL if no dynamic
   *   JS has been written.
   */
  public function getDynamicJsAssetUri(string $themeName): ?string;

  /*
   * Utility methods.
   */

  /**
   * Prepares a theme's directory for injector files.
   *
   * @param string $themeName
   *   The theme machine name.
   *
   * @return bool
   *   TRUE if directory is ready, FALSE on failure.
   */
  public function prepareDirectory(string $themeName): bool;

}
