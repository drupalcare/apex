<?php

declare(strict_types=1);

namespace Drupal\apex_font\Service\Font;

/**
 * Interface for Font Attacher service.
 *
 * Handles attaching font libraries based on theme settings with
 * smart deduplication to prevent the same font from being loaded twice.
 *
 * @package Drupal\apex_font\Service\Font
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface FontAttacherInterface {

  /**
   * Theme setting key for global font.
   */
  public const SETTING_GLOBAL_FONT = 'font__global';

  /**
   * Theme setting key for heading font.
   */
  public const SETTING_HEADING_FONT = 'font__heading';

  /**
   * Theme setting key for site name font.
   */
  public const SETTING_SITE_NAME_FONT = 'font__site_name';

  /**
   * Theme setting key for page title font.
   */
  public const SETTING_PAGE_TITLE_FONT = 'font__title';

  /**
   * Theme setting key for special font.
   */
  public const SETTING_SPECIAL_FONT = 'font__special';

  /**
   * Theme setting key for global font local loading toggle.
   */
  public const SETTING_GLOBAL_LOCAL_ON = 'font__global_local_on';

  /**
   * Theme setting key for heading font local loading toggle.
   */
  public const SETTING_HEADING_LOCAL_ON = 'font__heading_local_on';

  /**
   * Theme setting key for special font local loading toggle.
   */
  public const SETTING_SPECIAL_LOCAL_ON = 'font__special_local_on';

  /**
   * Theme setting key for site name font local loading toggle.
   */
  public const SETTING_SITE_NAME_LOCAL_ON = 'font__site_name_local_on';

  /**
   * Theme setting key for page title font local loading toggle.
   */
  public const SETTING_PAGE_TITLE_LOCAL_ON = 'font__title_local_on';

  /**
   * Theme setting key for Font Awesome version.
   */
  public const SETTING_FONT_AWESOME = 'font__awesome';

  /**
   * Whether Font Awesome is served from this module instead of the CDN.
   */
  public const SETTING_FONT_AWESOME_LOCAL = 'font__awesome_local_on';

  /**
   * The selected Material Symbols style.
   */
  public const SETTING_MATERIAL_SYMBOLS = 'font__material_symbols';

  /**
   * Whether Material Symbols is served from this module instead of Google.
   */
  public const SETTING_MATERIAL_SYMBOLS_LOCAL = 'font__material_symbols_local_on';

  /**
   * Each "Load locally" toggle mapped to its "Preload" toggle, per font slot.
   *
   * Each preload toggle is shown only while its local toggle is on, defaults
   * to off, and is reset to off on submit when its local toggle is off.
   *
   * @var array<string, string>
   */
  public const PRELOAD_TOGGLES = [
    'font__awesome_local_on' => 'font__awesome_preload_on',
    'font__material_symbols_local_on' => 'font__material_symbols_preload_on',
    'font__global_local_on' => 'font__global_preload_on',
    'font__heading_local_on' => 'font__heading_preload_on',
    'font__special_local_on' => 'font__special_preload_on',
    'font__site_name_local_on' => 'font__site_name_preload_on',
    'font__title_local_on' => 'font__title_preload_on',
  ];

  /**
   * Theme setting key for first import Google font URL.
   */
  public const SETTING_IMPORT_URL_1 = 'font__import_url_1';

  /**
   * Theme setting key for second import Google font URL.
   */
  public const SETTING_IMPORT_URL_2 = 'font__import_url_2';

  /**
   * Theme setting key for third import Google font URL.
   */
  public const SETTING_IMPORT_URL_3 = 'font__import_url_3';

  /**
   * Attaches all font libraries based on theme settings.
   *
   * @param array<string, mixed> $attachments
   *   The page attachments array to modify.
   */
  public function attachFonts(array &$attachments): void;

  /**
   * Gets the list of unique fonts to attach.
   *
   * Prevents duplicate attachment when the same font is selected
   * for multiple purposes (e.g., heading and page title).
   *
   * @return array<string, array{category: string, purposes: list<string>}>
   *   Array of unique fonts keyed by font setting value with keys:
   *   - category: The font category (the first slot's own category,
   *     FontDataProvider::slotCategory())
   *   - purposes: The slots this font fills
   *     (FontDataProviderInterface::SLOT_*)
   */
  public function getSelectedFonts(): array;

  /**
   * Checks if fonts for a specific category should be loaded locally.
   *
   * @param string $category
   *   The font category (global, heading, site name, page title, special).
   *
   * @return bool
   *   TRUE if local loading is enabled for this category, FALSE for CDN.
   */
  public function shouldLoadLocally(string $category): bool;

  /**
   * Whether a URL is an acceptable custom font import.
   *
   * The single acceptance rule for `font__import_url_1/2/3`: HTTPS,
   * fonts.googleapis.com or fonts.gstatic.com only, no dangerous
   * protocol/script patterns, and a well-formed URL. Used by ::attachFonts()
   * and by the theme settings form validation.
   *
   * @param string $url
   *   The URL to check, exactly as entered (untrimmed is fine).
   *
   * @return bool
   *   TRUE when the URL would be attached; FALSE when it would be dropped.
   */
  public function isAllowedFontImportUrl(string $url): bool;

  /**
   * Returns the CDN origin domains the current configuration actually uses.
   *
   * The source of truth for preconnect/dns-prefetch hints, so a site loading
   * all fonts locally advertises no third-party origin.
   *
   * @return list<string>
   *   Origin URLs (e.g. "https://fonts.gstatic.com"), possibly empty.
   */
  public function getActiveCdnDomains(): array;

  /**
   * Returns the local woff2 files the page should preload.
   *
   * One file per font slot whose "Load locally" and "Preload" toggles are
   * both on and whose font is served locally (PRELOAD_TOGGLES): the global
   * and special fonts at 400, heading, site name and page title at 700, the
   * Font Awesome solid file and the selected Material Symbols file. Empty
   * when no preload toggle is on.
   *
   * @return list<string>
   *   Paths relative to the apex_font module root.
   */
  public function getPreloadFiles(): array;

}
