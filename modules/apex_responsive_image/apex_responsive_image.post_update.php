<?php

/**
 * @file
 * Post update functions for APEX Responsive Image.
 *
 * @copyright Copyright (c) 2026 Flash Web Center, LLC
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */

declare(strict_types=1);

use Drupal\Core\Config\FileStorage;

/**
 * Adds the Screenshot responsive image mode and its image styles.
 */
function apex_responsive_image_post_update_screenshot_mode(): string {
  // New sites get these from config/optional at install. A site that already
  // runs the module gets only these seven names; nothing else this module
  // ships is touched, so a style a site deleted on purpose stays deleted.
  $mode = 'apex_responsive_image.responsive_image_mode.apex_shot';
  $names = [
    'image.style.apex_ri_shot_xs',
    'image.style.apex_ri_shot_sm',
    'image.style.apex_ri_shot_md',
    'image.style.apex_ri_shot_lg',
    'image.style.apex_ri_shot_xl',
    'image.style.apex_ri_shot_fallback',
    $mode,
  ];
  $source = new FileStorage(\Drupal::service('extension.list.module')
    ->getPath('apex_responsive_image') . '/config/optional');
  /** @var \Drupal\Core\Config\ConfigManagerInterface $config_manager */
  $config_manager = \Drupal::service('config.manager');
  $entity_type_manager = \Drupal::entityTypeManager();

  $created = [];
  foreach ($names as $name) {
    if (!\Drupal::config($name)->isNew()) {
      continue;
    }
    $data = $source->read($name);
    $entity_type_id = $config_manager->getEntityTypeIdByName($name);
    if ($data === FALSE || $entity_type_id === NULL) {
      continue;
    }
    /** @var \Drupal\Core\Config\Entity\ConfigEntityStorageInterface $storage */
    $storage = $entity_type_manager->getStorage($entity_type_id);
    $storage->createFromStorageRecord($data)->save();
    $created[] = $name;
  }

  return $created === []
    ? (string) t('The Screenshot image mode was already present; nothing changed.')
    : (string) t('Added @names.', ['@names' => implode(', ', $created)]);
}
