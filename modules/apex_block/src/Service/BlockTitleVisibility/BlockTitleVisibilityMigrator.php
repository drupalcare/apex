<?php

declare(strict_types=1);

namespace Drupal\apex_block\Service\BlockTitleVisibility;

use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\block\BlockInterface;
use Drupal\Core\Block\BlockPluginInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\ImmutableConfig;
use Drupal\Core\Entity\EntityTypeManagerInterface;

/**
 * Migrates and manages block title visibility settings for APEX theme.
 *
 * This service handles the migration of legacy block title visibility settings
 * to the new block__title_visibility format, and detects the APEX theme
 * hierarchy. Both values are stored as the block's third-party settings
 * (`third_party_settings.apex_block`). Core removes them on uninstall:
 * ConfigEntityBase::onDependencyRemoval() strips a removed provider's
 * third-party settings, so this service has no cleanup method.
 *
 * The migration supports converting from various legacy formats (visible, TRUE,
 * '1', etc.) to standardized visibility values (visible, visually_hidden,
 * none).
 *
 * @package Drupal\apex_block\Service\BlockTitleVisibility
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class BlockTitleVisibilityMigrator implements BlockTitleVisibilityMigratorInterface {

  /**
   * Constructs a BlockTitleVisibilityMigrator object.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager service for loading block entities.
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   The configuration factory service for accessing theme settings.
   * @param \Drupal\apex\Service\ThemeDetectionServiceInterface $themeDetection
   *   The theme detection service for APEX theme hierarchy detection.
   */
  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly ConfigFactoryInterface $configFactory,
    private readonly ThemeDetectionServiceInterface $themeDetection,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function isFeatureEnabled(): bool {
    // Get the default theme name. It is unset before any theme is installed
    // (during site install, and in Kernel tests).
    $themeName = (string) $this->configFactory->get('system.theme')->get('default');

    // Check if APEX is in the theme hierarchy.
    if ($themeName === '' || !$this->themeDetection->isApexBasedTheme($themeName)) {
      return FALSE;
    }

    // Check if the feature is enabled in theme settings.
    $themeSettings = $this->configFactory->get($themeName . '.settings');
    return (bool) $themeSettings->get('block__title_visibility_on');
  }

  /**
   * {@inheritdoc}
   */
  public function appliesToTheme(string $theme): bool {
    return $this->themeDetection->isApexBasedTheme($theme);
  }

  /**
   * {@inheritdoc}
   */
  public function visibilityFromLabelDisplay(mixed $labelDisplay): string {
    return match (TRUE) {
      $labelDisplay === BlockPluginInterface::BLOCK_LABEL_VISIBLE,
      $labelDisplay === TRUE,
      $labelDisplay === '1' => self::VISIBILITY_VISIBLE,

      $labelDisplay === self::VISIBILITY_HIDDEN,
      $labelDisplay === '0',
      $labelDisplay === FALSE,
      $labelDisplay === NULL => self::VISIBILITY_HIDDEN,

      default => self::VISIBILITY_VISIBLE,
    };
  }

  /**
   * {@inheritdoc}
   */
  public function getSiteDefaultVisibility(): string {
    $value = $this->defaultThemeSettings()->get('block__default_visibility');

    return in_array($value, array_keys(self::LABEL_DISPLAY_BY_VISIBILITY), TRUE)
      ? $value
      : self::DEFAULT_VISIBILITY;
  }

  /**
   * {@inheritdoc}
   */
  public function getSiteDefaultTag(): string {
    $value = $this->defaultThemeSettings()->get('block__default_tag');

    return in_array($value, self::ALLOWED_TAGS, TRUE)
      ? $value
      : self::DEFAULT_TAG;
  }

  /**
   * Gets the default theme's settings config object.
   *
   * @return \Drupal\Core\Config\ImmutableConfig
   *   The `<default theme>.settings` config.
   */
  private function defaultThemeSettings(): ImmutableConfig {
    $themeName = $this->configFactory->get('system.theme')->get('default');

    return $this->configFactory->get($themeName . '.settings');
  }

  /**
   * {@inheritdoc}
   */
  public function migrateLegacySettings(): int {
    if (!$this->isFeatureEnabled()) {
      return 0;
    }

    $migratedCount = 0;
    $storage = $this->entityTypeManager->getStorage('block');
    $ids = $storage->getQuery()->accessCheck(FALSE)->execute();

    foreach ($storage->loadMultiple($ids) as $block) {
      // @phpstan-ignore instanceof.alwaysTrue
      if (!$block instanceof BlockInterface) {
        continue;
      }

      // Only process blocks for APEX-based themes.
      $theme = $block->getTheme();
      if (!$this->appliesToTheme($theme)) {
        continue;
      }

      // Skip if already migrated.
      if ($block->getThirdPartySetting('apex_block', 'block__title_visibility') !== NULL) {
        continue;
      }

      // Convert core's label_display to a visibility mode.
      $legacyValue = $block->get('settings')['label_display'] ?? NULL;
      $block->setThirdPartySetting('apex_block', 'block__title_visibility', $this->visibilityFromLabelDisplay($legacyValue));

      // Set default tag if not present.
      if ($block->getThirdPartySetting('apex_block', 'block__title_tag') === NULL) {
        $block->setThirdPartySetting('apex_block', 'block__title_tag', self::DEFAULT_TAG);
      }

      $block->save();
      $migratedCount++;
    }

    return $migratedCount;
  }

  /**
   * {@inheritdoc}
   */
  public function getBlockVisibility(string $blockId): string {
    $block = $this->entityTypeManager->getStorage('block')->load($blockId);

    if (!$block instanceof BlockInterface) {
      return self::VISIBILITY_VISIBLE;
    }

    $visibility = $block->getThirdPartySetting('apex_block', 'block__title_visibility');

    // Validate visibility value.
    $validValues = [
      self::VISIBILITY_VISIBLE,
      self::VISIBILITY_HIDDEN,
      self::VISIBILITY_NONE,
    ];

    if ($visibility !== NULL && in_array($visibility, $validValues, TRUE)) {
      return $visibility;
    }

    return self::VISIBILITY_VISIBLE;
  }

  /**
   * {@inheritdoc}
   */
  public function getBlockTitleTag(string $blockId): string {
    $block = $this->entityTypeManager->getStorage('block')->load($blockId);

    if (!$block instanceof BlockInterface) {
      return self::DEFAULT_TAG;
    }

    $tag = $block->getThirdPartySetting('apex_block', 'block__title_tag', self::DEFAULT_TAG);

    // Validate tag.
    if (!in_array($tag, self::ALLOWED_TAGS, TRUE)) {
      return self::DEFAULT_TAG;
    }

    return $tag;
  }

}
