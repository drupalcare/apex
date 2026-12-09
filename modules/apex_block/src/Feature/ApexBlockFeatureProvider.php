<?php

declare(strict_types=1);

namespace Drupal\apex_block\Feature;

use Drupal\apex\Service\Feature\ApexFeatureProviderInterface;

/**
 * Declares apex_block to the APEX Feature Registry.
 *
 * GetSettingsKeys() returns theme settings only: SettingsOwnershipValidator
 * reads this roster to find orphan keys in `<theme>.settings`, and
 * cleanOrphanedKeys() deletes what nothing claims. The per-block
 * `block__title_visibility` and `block__title_tag` live in each block's
 * third-party settings (`$block->getThirdPartySetting('apex_block', ...)`),
 * not theme settings, so they are not listed.
 *
 * @package Drupal\apex_block\Feature
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class ApexBlockFeatureProvider implements ApexFeatureProviderInterface {

  /**
   * {@inheritdoc}
   */
  public function getModuleName(): string {
    return 'apex_block';
  }

  /**
   * {@inheritdoc}
   */
  public function getLabel(): string {
    return 'Block Settings';
  }

  /**
   * {@inheritdoc}
   */
  public function getDescription(): string {
    return 'Control block title visibility, and add CSS classes to any block.';
  }

  /**
   * {@inheritdoc}
   */
  public function getSettingsKeys(): array {
    return [
      'block__default_tag',
      'block__default_visibility',
      'block__title_visibility_on',
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function getLibraries(): array {
    // No front-end libraries; block title/visibility is theme-only.
    return [];
  }

  /**
   * {@inheritdoc}
   */
  public function getDependencies(): array {
    return [];
  }

  /**
   * {@inheritdoc}
   */
  public function getFormWeight(): int {
    return 55;
  }

}
