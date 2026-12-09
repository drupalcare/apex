<?php

declare(strict_types=1);

namespace Drupal\apex_block\Service\BlockTitleVisibility;

/**
 * Interface for Block Title Visibility Migrator service.
 *
 * This service handles the migration of legacy block title visibility settings
 * to the new block__title_visibility format, and detects the APEX theme
 * hierarchy. Both per-block values are third-party settings
 * (`third_party_settings.apex_block`); core strips them on uninstall
 * (ConfigEntityBase::onDependencyRemoval()).
 *
 * The migration supports converting from various legacy formats (visible, TRUE,
 * '1', etc.) to standardized visibility values (visible, visually_hidden,
 * none).
 *
 * @package Drupal\apex_block\Service\BlockTitleVisibility
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface BlockTitleVisibilityMigratorInterface {

  /**
   * Visibility mode: Block title is always visible.
   */
  public const VISIBILITY_VISIBLE = 'visible';

  /**
   * Visibility mode: Block title is visually hidden (screen readers only).
   */
  public const VISIBILITY_HIDDEN = 'visually_hidden';

  /**
   * Visibility mode: Block title is not rendered at all.
   */
  public const VISIBILITY_NONE = 'none';

  /**
   * Whether the block-title visibility feature is on for a fresh site.
   *
   * The owner of this gate; the settings form reads this constant. The schema
   * copy cannot read a PHP constant and is pinned to it by
   * `BlockTitleTagDefaultsDriftTest`. `apex_theme`'s copy is a preset that
   * may differ on purpose, so it is not asserted equal.
   */
  public const TITLE_VISIBILITY_ON = FALSE;

  /**
   * Allowed HTML tags for block titles.
   *
   * Canonical source of truth for the block-title tag allowlist; consumers
   * (the migrator, the block-form alter, and the preprocess hook) derive
   * from this constant rather than re-declaring the list.
   *
   * @var array<string>
   */
  public const ALLOWED_TAGS = ['div', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6'];

  /**
   * Default HTML tag for block titles.
   *
   * Canonical source of truth for the fallback title tag.
   */
  public const DEFAULT_TAG = 'h2';

  /**
   * Default visibility mode for block titles.
   *
   * Canonical source of truth for the fallback visibility mode. The
   * `block__default_visibility` theme setting overrides it per site; this is
   * what applies when that setting has never been stored.
   */
  public const DEFAULT_VISIBILITY = self::VISIBILITY_VISIBLE;

  /**
   * Core `label_display` value each visibility mode implies.
   *
   * Core's schema constrains `label_display` to `'0'` or `'visible'`
   * (`core/config/schema/core.data_types.schema.yml:458-466`). This module
   * removes core's checkbox, so
   * `BlockPluginTrait::submitConfigurationForm()` (`BlockPluginTrait.php:232`)
   * would write NULL unless the entity builder restores it from this map.
   *
   * Both hidden modes map to `'0'`; the module's template puts a
   * visually-hidden title back for screen readers.
   *
   * @var array<string, string>
   */
  public const LABEL_DISPLAY_BY_VISIBILITY = [
    self::VISIBILITY_VISIBLE => 'visible',
    self::VISIBILITY_HIDDEN => '0',
    self::VISIBILITY_NONE => '0',
  ];

  /**
   * Theme settings each feature toggle gates, with the default to restore.
   *
   * A toggle must reset what it gates: `#states` is client-side only, so the
   * hidden fieldset still posts.
   *
   * Only theme settings appear here. The per-block `block__title_visibility`
   * and `block__title_tag` values (third-party settings on each block) are
   * per-entity configuration and are left alone; `label_display` stays truthful (LABEL_DISPLAY_BY_VISIBILITY), so
   * switching the feature off is lossless.
   *
   * @var array<string, array<string, string>>
   */
  public const GATED_SETTINGS = [
    'block__title_visibility_on' => [
      'block__default_visibility' => self::DEFAULT_VISIBILITY,
      'block__default_tag' => self::DEFAULT_TAG,
    ],
  ];

  /**
   * Checks if the block title visibility feature is enabled.
   *
   * Verifies that the current default theme is part of the APEX theme hierarchy
   * and that the block__title_visibility_on setting is enabled in theme
   * settings.
   *
   * @return bool
   *   TRUE if the feature is enabled and theme is APEX-based, FALSE otherwise.
   */
  public function isFeatureEnabled(): bool;

  /**
   * Migrates legacy block title visibility settings to new format.
   *
   * Scans all block entities and converts legacy label_display settings
   * to the new block__title_visibility format. Only processes blocks
   * for APEX-based themes when the feature is enabled.
   *
   * The legacy value mapping is visibilityFromLabelDisplay()'s, which is its
   * one owner — this method must not restate it.
   *
   * Blocks that already have the new setting are skipped to preserve
   * manual configurations.
   *
   * @return int
   *   The number of blocks that were migrated.
   */
  public function migrateLegacySettings(): int;

  /**
   * Checks whether this feature applies to blocks belonging to a theme.
   *
   * IsFeatureEnabled() answers the site-wide question; this answers the
   * per-block one, so the dropdowns do not appear on admin-theme blocks where
   * APEX's templates never run.
   *
   * @param string $theme
   *   The theme machine name a block belongs to.
   *
   * @return bool
   *   TRUE when the theme is APEX-based.
   */
  public function appliesToTheme(string $theme): bool;

  /**
   * Resolves a core `label_display` value into an APEX visibility mode.
   *
   * The one owner of this mapping. NULL resolves to 'visually_hidden', the
   * non-destructive reading and what the render path produces.
   *
   * Accepts the raw stored string, the boolean a block form's
   * `label_display['#default_value']` carries
   * (`core/lib/Drupal/Core/Block/BlockPluginTrait.php:183`), and NULL.
   *
   * @param mixed $labelDisplay
   *   The core `label_display` value, in any of the shapes core produces.
   *
   * @return string
   *   One of the VISIBILITY_* constants.
   */
  public function visibilityFromLabelDisplay(mixed $labelDisplay): string;

  /**
   * Gets the site-wide default visibility mode for newly created blocks.
   *
   * Reads the `block__default_visibility` theme setting of the default theme,
   * falling back to DEFAULT_VISIBILITY when it is unset or not a recognized
   * mode.
   *
   * @return string
   *   One of the VISIBILITY_* constants.
   */
  public function getSiteDefaultVisibility(): string;

  /**
   * Gets the site-wide default title tag for newly created blocks.
   *
   * Reads the `block__default_tag` theme setting of the default theme, falling
   * back to DEFAULT_TAG when it is unset or not in ALLOWED_TAGS.
   *
   * @return string
   *   One of ALLOWED_TAGS.
   */
  public function getSiteDefaultTag(): string;

  /**
   * Gets the visibility mode for a specific block.
   *
   * Returns the configured visibility mode for the given block,
   * falling back to 'visible' if not set.
   *
   * @param string $blockId
   *   The block entity ID.
   *
   * @return string
   *   The visibility mode: 'visible', 'visually_hidden', or 'none'.
   */
  public function getBlockVisibility(string $blockId): string;

  /**
   * Gets the title tag for a specific block.
   *
   * Returns the configured HTML tag for the block title,
   * falling back to 'h2' if not set.
   *
   * @param string $blockId
   *   The block entity ID.
   *
   * @return string
   *   The HTML tag: 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', or 'div'.
   */
  public function getBlockTitleTag(string $blockId): string;

}
