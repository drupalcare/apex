<?php

declare(strict_types=1);

namespace Drupal\apex_widgets\Service\Config;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\ConfigManagerInterface;
use Drupal\Core\Config\Entity\ConfigEntityStorageInterface;
use Drupal\Core\Config\FileStorage;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ModuleExtensionList;
use Psr\Log\LoggerInterface;

/**
 * Creates missing config entities from this module's config/optional.
 *
 * Modelled on paragraphs_bundles_import_optional_config_if_missing()
 * (FileStorage plus createFromStorageRecord(), guarded for a storage that
 * is not a config entity storage). apex_widgets does not depend on
 * paragraphs_bundles, so it carries its own copy. Only creates, never
 * overwrites: an item an editor has already changed is left alone.
 *
 * @package Drupal\apex_widgets\Service\Config
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class OptionalConfigImporter implements OptionalConfigImporterInterface {

  /**
   * The module whose config/optional is read.
   */
  private const MODULE = 'apex_widgets';

  /**
   * Constructs the importer.
   *
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   Tells whether the item already exists.
   * @param \Drupal\Core\Config\ConfigManagerInterface $configManager
   *   Maps a config name to its entity type.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   Provides the config entity storage.
   * @param \Drupal\Core\Extension\ModuleExtensionList $moduleList
   *   Locates the module's directory.
   * @param \Psr\Log\LoggerInterface $logger
   *   The module's log channel.
   */
  public function __construct(
    private readonly ConfigFactoryInterface $configFactory,
    private readonly ConfigManagerInterface $configManager,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly ModuleExtensionList $moduleList,
    private readonly LoggerInterface $logger,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function importIfMissing(string $configName): bool {
    if (!$this->configFactory->get($configName)->isNew()) {
      return FALSE;
    }
    $source = new FileStorage($this->moduleList->getPath(self::MODULE) . '/config/optional');
    $record = $source->read($configName);
    if (!is_array($record)) {
      $this->logger->error('Optional config @config was not found in config/optional.', ['@config' => $configName]);
      return FALSE;
    }
    $entityType = $this->configManager->getEntityTypeIdByName($configName);
    if ($entityType === NULL) {
      return FALSE;
    }
    $storage = $this->entityTypeManager->getStorage($entityType);
    // createFromStorageRecord() is declared on ConfigEntityStorageInterface
    // only; an unguarded call would fatal in the middle of `updatedb`.
    if (!$storage instanceof ConfigEntityStorageInterface) {
      $this->logger->error('Skipped optional config @config: the storage of entity type @type is not a config entity storage.', [
        '@config' => $configName,
        '@type' => $entityType,
      ]);
      return FALSE;
    }
    $storage->createFromStorageRecord($record)->save();
    return TRUE;
  }

}
