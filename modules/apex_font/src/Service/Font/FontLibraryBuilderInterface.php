<?php

declare(strict_types=1);

namespace Drupal\apex_font\Service\Font;

/**
 * Interface for Font Library Builder service.
 *
 * Dynamically generates Drupal library definitions for all font categories
 * including Google Fonts (CDN and local), Font Awesome, and custom imports.
 *
 * @package Drupal\apex_font\Service\Font
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface FontLibraryBuilderInterface {

  /**
   * Builds all font library definitions.
   *
   * Called by hook_library_info_build() to generate library definitions.
   *
   * @return array<string, array<string, mixed>>
   *   Array of library definitions keyed by library name.
   */
  public function buildAllLibraries(): array;

  /**
   * Builds a Google Font library definition.
   *
   * @param string $fontId
   *   The font ID (e.g., 'roboto', 'open-sans').
   * @param string $category
   *   The font category (global, heading, site-name, special).
   * @param bool $external
   *   TRUE for CDN loading, FALSE for local loading.
   *
   * @return array<string, mixed>
   *   The library definition array.
   */
  public function buildGoogleFontLibrary(string $fontId, string $category, bool $external): array;

  /**
   * Builds Font Awesome library definitions.
   *
   * @param string $version
   *   The Font Awesome version key. Only 'fa7' ships today.
   * @param bool $local
   *   TRUE for the copy this module ships, FALSE for the CDN.
   *
   * @return array<string, mixed>
   *   The library definition array.
   */
  public function buildFontAwesomeLibrary(string $version, bool $local): array;

  /**
   * Builds a Material Symbols library definition.
   *
   * @param string $style
   *   The style key ('outlined', 'rounded', 'sharp').
   * @param bool $local
   *   TRUE for the style sheet this module ships, FALSE for Google Fonts.
   *
   * @return array<string, mixed>
   *   A Drupal library definition, or an empty array for an unknown style.
   */
  public function buildMaterialSymbolsLibrary(string $style, bool $local): array;

  /**
   * Builds a custom import font library.
   *
   * Creates a library from a user-provided Google Fonts URL.
   *
   * @param string $googleFontUrl
   *   The Google Fonts URL.
   *
   * @return array<string, mixed>
   *   The library definition array.
   */
  public function buildImportFontLibrary(string $googleFontUrl): array;

  /**
   * Gets the module's assets path.
   *
   * @return string
   *   The path to the module's assets directory.
   */
  public function getAssetsPath(): string;

}
