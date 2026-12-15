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
   * gets its own library (prefix 'title') and its own local or CDN setting,
   * and writes --apex-font-title, never --apex-font-site-name.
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
   * Font slot: body text (font__global).
   */
  public const SLOT_GLOBAL = 'global';

  /**
   * Font slot: h1 to h3 (font__heading).
   */
  public const SLOT_HEADING = 'heading';

  /**
   * Font slot: site name (font__site_name).
   */
  public const SLOT_SITE_NAME = 'site-name';

  /**
   * Font slot: page title (font__title).
   */
  public const SLOT_TITLE = 'title';

  /**
   * Font slot: special/decorative (font__special).
   */
  public const SLOT_SPECIAL = 'special';

  /**
   * The font lists each slot reads, in lookup order.
   *
   * The one home for "which list feeds which slot"; no other class may hold
   * a slot-to-category map (FontSlotListDriftTest). The first list of each
   * slot is the slot's own category: its "Load locally" toggle and library
   * prefix (FontDataProvider::slotCategory()). The heading slot falls back to
   * the body list, so a body font chosen for h1 to h3 resolves to its global
   * definition. Font ids do not overlap between lists.
   *
   * @var array<string, list<string>>
   */
  public const SLOT_LISTS = [
    self::SLOT_GLOBAL => [self::CATEGORY_GLOBAL],
    self::SLOT_HEADING => [self::CATEGORY_HEADING, self::CATEGORY_GLOBAL],
    self::SLOT_SITE_NAME => [self::CATEGORY_SITE_NAME],
    self::SLOT_TITLE => [self::CATEGORY_PAGE_TITLE],
    self::SLOT_SPECIAL => [self::CATEGORY_SPECIAL],
  ];

  /**
   * Resolves a font id chosen for a slot to its definition.
   *
   * Searches the slot's lists (self::SLOT_LISTS) in order and returns the
   * first match.
   *
   * @param string $fontId
   *   The font id, without the 'apex-' setting prefix.
   * @param string $slot
   *   One of the self::SLOT_* constants.
   *
   * @return array{category: string, definition: array<string, mixed>}|null
   *   The category of the list the font was found in and its definition, or
   *   NULL when no list of the slot holds the font.
   *
   * @throws \InvalidArgumentException
   *   When $slot is not a key of self::SLOT_LISTS.
   */
  public function resolveSlotFont(string $fontId, string $slot): ?array;

  /**
   * Gets every font a slot may use, grouped by list.
   *
   * @param string $slot
   *   One of the self::SLOT_* constants.
   *
   * @return array<string, array<string, array<string, mixed>>>
   *   Font definitions keyed by category, then font id, in lookup order.
   *
   * @throws \InvalidArgumentException
   *   When $slot is not a key of self::SLOT_LISTS.
   */
  public function getSlotFonts(string $slot): array;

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
   *   - family: (string) CSS font-family name the font file declares
   *   - fallback: (string) generic family written as the slot's fallback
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
