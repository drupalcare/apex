<?php

declare(strict_types=1);

namespace Drupal\apex_font\Service\Font;

/**
 * Interface for Font Data Provider service.
 *
 * Provides centralized font definitions and metadata for all font categories
 * used in the APEX theme: global, heading, site-name/title, and special.
 *
 * @package Drupal\apex_font\Service\Font
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface FontDataProviderInterface {

  /**
   * Font category: Global (body text).
   */
  public const CATEGORY_GLOBAL = 'global';

  /**
   * Font category: Heading (h1-h3).
   */
  public const CATEGORY_HEADING = 'heading';

  /**
   * Font category: Site name.
   */
  public const CATEGORY_SITE_NAME = 'site-name';

  /**
   * Font category: Page title.
   *
   * Reads the same font definitions as CATEGORY_SITE_NAME (one shared
   * display-font list) but is a separate category so a Title Font selection
   * does not load the site-name application CSS, which writes
   * --apex-font-site-name.
   */
  public const CATEGORY_PAGE_TITLE = 'page-title';

  /**
   * Font category: Special/decorative.
   */
  public const CATEGORY_SPECIAL = 'special';

  /**
   * Maps each font category to the prefix used in its library name.
   *
   * Canonical owner of the mapping. FontLibraryBuilder and FontAttacher both
   * name libraries from it, so they cannot disagree. A missing entry is a
   * TypeError at the call site; Drupal would otherwise drop an unknown
   * library silently.
   *
   * @var array<string, string>
   */
  public const CATEGORY_LIBRARY_PREFIXES = [
    self::CATEGORY_GLOBAL => 'global',
    self::CATEGORY_HEADING => 'head',
    self::CATEGORY_SITE_NAME => 'sitename',
    self::CATEGORY_PAGE_TITLE => 'title',
    self::CATEGORY_SPECIAL => 'special',
  ];

  /**
   * Gets all global fonts.
   *
   * Global fonts are applied to the entire page body and support
   * both CDN and local loading.
   *
   * @return array<string, array<string, mixed>>
   *   Array of font definitions keyed by font ID with keys:
   *   - label: (string) Human-readable font name
   *   - generic: (string) CSS generic family (sans-serif, serif, etc.)
   *   - optical_class: (string) text, display, ui, script, mono, decorative
   *   - readability: (string) A (body), B (good body), C (heading), D
   *   (decorative)
   *   - variable: (bool) Whether a variable font version exists
   *   - weights: (int[]) Available font weights
   *   - google_url: (string) Google Fonts CDN URL
   *   - local_available: (bool) Whether local woff2 files exist
   *   - x_height_ratio: (float|null) x-height to cap-height ratio
   *   - metric_overrides: (array) Capsize size-adjust/ascent/descent values
   *   - letter_spacing: (array) Recommended letter-spacing for body/heading
   *   - best_for: (string) Usage recommendation
   *   - designer: (string) Font designer credit
   */
  public function getGlobalFonts(): array;

  /**
   * Gets all heading fonts.
   *
   * Heading fonts are applied to h1, h2, h3 elements and support
   * both CDN and local loading.
   *
   * @return array<string, array<string, mixed>>
   *   Array of font definitions keyed by font ID.
   */
  public function getHeadingFonts(): array;

  /**
   * Gets all site name fonts.
   *
   * Site name fonts are used for site branding and page titles.
   * Support both CDN and local loading, per family (`local_available`).
   *
   * @return array<string, array<string, mixed>>
   *   Array of font definitions keyed by font ID.
   */
  public function getSiteNameFonts(): array;

  /**
   * Gets all special fonts.
   *
   * Special/decorative fonts for unique styling.
   * Support both CDN and local loading, per family (`local_available`).
   *
   * @return array<string, array<string, mixed>>
   *   Array of font definitions keyed by font ID.
   */
  public function getSpecialFonts(): array;

  /**
   * Gets Font Awesome version definitions.
   *
   * @return array<string, array<string, bool|string>>
   *   Array of Font Awesome versions keyed by version with:
   *   - label: Version label
   *   - version: Actual version string
   *   - cdn_url: CDN URL (for external loading)
   *   - local_available: Whether local files exist
   */
  public function getFontAwesomeVersions(): array;

  /**
   * Gets the Material Symbols style definitions.
   *
   * @return array<string, array<string, string>>
   *   Array keyed by style ('outlined', 'rounded', 'sharp'), each with keys:
   *   - label: Human-readable style label
   *   - cdn_css: Google Fonts css2 URL for the style
   *   - local_css: Module-relative filename of the bundled style sheet
   *   - class: The CSS class the style declares
   */
  public function getMaterialSymbolsStyles(): array;

  /**
   * Gets a specific font definition by ID and category.
   *
   * @param string $fontId
   *   The font ID (e.g., 'roboto', 'abel').
   * @param string $category
   *   The font category (global, heading, site-name, special).
   *
   * @return array<string, mixed>|null
   *   The font definition array or NULL if not found.
   */
  public function getFontDefinition(string $fontId, string $category): ?array;

  /**
   * Gets all fonts across all categories.
   *
   * @return array<string, array<string, array<string, mixed>>>
   *   Array keyed by category, containing font definitions.
   */
  public function getAllFonts(): array;

  /**
   * Checks if a font supports local loading.
   *
   * @param string $fontId
   *   The font ID.
   * @param string $category
   *   The font category.
   *
   * @return bool
   *   TRUE if local loading is available, FALSE otherwise.
   */
  public function hasLocalSupport(string $fontId, string $category): bool;

  /**
   * Gets the CSS weight for a font category.
   *
   * @param string $category
   *   The font category.
   *
   * @return int
   *   The CSS weight value.
   */
  public function getCssWeight(string $category): int;

  /**
   * Gets Capsize metric overrides for a specific font.
   *
   * Returns the CSS @font-face metric override values (size-adjust,
   * ascent-override, descent-override) calculated by Capsize for
   * CLS-free font loading.
   *
   * The keys are optional and the values numeric because the method returns
   * the YAML `metric_overrides` mapping verbatim, with no validation or
   * casting.
   *
   * @param string $fontId
   *   The font ID (e.g., 'roboto', 'abel').
   * @param string $category
   *   The font category (global, heading, site-name, special).
   *
   * @return array{size_adjust?: float|int, ascent_override?: float|int, descent_override?: float|int}|null
   *   The Capsize metric overrides as CSS percentage numbers, or NULL when
   *   the font has no `metric_overrides` mapping. Callers must treat each
   *   key as absent-able.
   *
   * @see \Drupal\apex_font\Service\Font\FontDataProvider::getMetricOverrides()
   */
  public function getMetricOverrides(string $fontId, string $category): ?array;

}
