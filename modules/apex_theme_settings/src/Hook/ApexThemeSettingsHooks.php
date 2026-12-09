<?php

declare(strict_types=1);

namespace Drupal\apex_theme_settings\Hook;

use Drupal\apex_theme_settings\Service\Settings\SettingsOwnershipValidatorInterface;
use Drupal\Component\Utility\Crypt;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\ConfigManagerInterface;
use Drupal\Core\Config\Entity\ConfigEntityInterface;
use Drupal\Core\Config\Entity\ConfigEntityStorageInterface;
use Drupal\Core\Config\Entity\ConfigEntityTypeInterface;
use Drupal\Core\Config\FileStorage;
use Drupal\Core\Extension\ExtensionPathResolver;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Routing\RouteMatchInterface;

/**
 * Lifecycle hook implementations for apex_theme_settings module.
 *
 * This class uses Drupal 11.1+ OOP hooks with autowired dependency injection.
 * Classes in src/Hook/ are auto-discovered — no service registration needed.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class ApexThemeSettingsHooks {

  /**
   * The APEX theme machine name.
   */
  private const APEX_THEME = 'apex_theme';

  /**
   * Constructs ApexThemeSettingsHooks.
   *
   * @param \Drupal\apex_theme_settings\Service\Settings\SettingsOwnershipValidatorInterface $validator
   *   The settings ownership validator.
   * @param \Drupal\Core\Extension\ExtensionPathResolver $extensionPathResolver
   *   Resolves extension filesystem paths.
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   The config factory.
   * @param \Drupal\Core\Config\ConfigManagerInterface $configManager
   *   Maps config names to their config entity type, if any.
   */
  public function __construct(
    private readonly SettingsOwnershipValidatorInterface $validator,
    private readonly ExtensionPathResolver $extensionPathResolver,
    private readonly ConfigFactoryInterface $configFactory,
    private readonly ConfigManagerInterface $configManager,
  ) {}

  /**
   * Implements hook_cache_rebuild().
   *
   * Logs a warning for each settings key not owned by an enabled feature
   * provider. Read-only: it does not modify configuration.
   */
  #[Hook('cache_rebuild')]
  public function cacheRebuild(): void {
    $this->validator->validateAll();
  }

  /**
   * Implements hook_modules_uninstalled().
   *
   * Removes theme settings keys owned by the uninstalled modules (apex_{foo}
   * owns keys starting with {foo}__) so re-enabling starts from defaults.
   *
   * @param string[] $modules
   *   Module machine names that were uninstalled.
   */
  #[Hook('modules_uninstalled')]
  public function modulesUninstalled(array $modules): void {
    $this->validator->removeSettingsForModules($modules);
  }

  /**
   * Implements hook_themes_installed().
   *
   * Imports theme settings and block placements from the APEX theme.
   *
   * Theme settings ship in config/install/; block placements stay in
   * config/optional/. When drush installs modules and the theme in one batch,
   * core's block_themes_installed() clones disabled placeholder blocks first,
   * which block installOptionalConfig(). This hook reads the shipped configs
   * directly and overwrites those placeholders.
   *
   * @param string[] $theme_list
   *   An array of theme machine names that were installed.
   */
  #[Hook('themes_installed')]
  public function themesInstalled(array $theme_list): void {
    if (!in_array(self::APEX_THEME, $theme_list, TRUE)) {
      return;
    }

    $themePath = $this->extensionPathResolver->getPath('theme', self::APEX_THEME);
    // `config/install` is required; `config/optional` may name an extension
    // the site lacks, so it is filtered.
    $this->importThemeConfigDirectory($themePath . '/config/install');
    $this->importThemeConfigDirectory($themePath . '/config/optional', TRUE);
  }

  /**
   * Whether every dependency a shipped config record declares is satisfied.
   *
   * `config/optional` records may name an extension the site lacks (e.g. a
   * block for a plugin of a module that is not installed), so they are
   * imported only when their dependencies are met, as core's installer does.
   *
   * Mirrors `ConfigInstaller::getMissingDependencies()`: enforced
   * dependencies are merged in, modules and themes must be enabled, and
   * config dependencies must already exist.
   *
   * @param array<string, mixed> $data
   *   A shipped storage record.
   *
   * @return bool
   *   TRUE when the record may be imported.
   */
  private function dependenciesMet(array $data): bool {
    $dependencies = $data['dependencies'] ?? [];
    if (!is_array($dependencies) || $dependencies === []) {
      return TRUE;
    }

    // Enforced dependencies count too -- core merges them before checking.
    $enforced = $dependencies['enforced'] ?? [];
    unset($dependencies['enforced']);
    if (is_array($enforced)) {
      foreach ($enforced as $type => $names) {
        $dependencies[$type] = array_unique(
          array_merge($dependencies[$type] ?? [], (array) $names)
        );
      }
    }

    $extension = $this->configFactory->get('core.extension');
    $enabled = array_keys((array) $extension->get('module'))
      + array_keys((array) $extension->get('theme'));
    $enabled[] = 'core';

    foreach (['module', 'theme'] as $type) {
      foreach ((array) ($dependencies[$type] ?? []) as $name) {
        if (!in_array($name, $enabled, TRUE)) {
          return FALSE;
        }
      }
    }

    foreach ((array) ($dependencies['config'] ?? []) as $name) {
      if ($this->configFactory->get($name)->isNew()) {
        return FALSE;
      }
    }

    return TRUE;
  }

  /**
   * Imports all config YAML from a theme config directory into active config.
   *
   * Mirrors \Drupal\Core\Config\ConfigInstaller::createConfiguration(): a
   * config entity written at the config layer gets no UUID, calculated
   * dependencies or provenance hash, and a NULL UUID breaks
   * ConfigEntityBase::preSave() on later saves. An existing record is updated
   * in place.
   *
   * @param string $directory
   *   Absolute path to a config/install or config/optional directory.
   * @param bool $checkDependencies
   *   TRUE for `config/optional`, whose records may name an extension the
   *   site has not installed. See ::dependenciesMet().
   */
  private function importThemeConfigDirectory(
    string $directory,
    bool $checkDependencies = FALSE,
  ): void {
    if (!is_dir($directory)) {
      return;
    }

    $storage = new FileStorage($directory);
    foreach ($storage->listAll() as $name) {
      $data = $storage->read($name);
      if (!is_array($data)) {
        continue;
      }
      if ($checkDependencies && !$this->dependenciesMet($data)) {
        continue;
      }

      // The provenance marker core's installer writes, hashed over the
      // shipped data alone.
      $data = [
        '_core' => [
          'default_config_hash' => Crypt::hashBase64(serialize($data)),
        ],
      ] + $data;

      $entityTypeId = $this->configManager->getEntityTypeIdByName($name);
      if ($entityTypeId === NULL) {
        $this->configFactory->getEditable($name)->setData($data)->save();
        continue;
      }

      $this->importConfigEntity($entityTypeId, $name, $data);
    }
  }

  /**
   * Writes one shipped config entity record through the entity API.
   *
   * @param string $entityTypeId
   *   The config entity type the config name belongs to.
   * @param string $name
   *   The full config object name, e.g. block.block.apex_theme_content.
   * @param array<string, mixed> $data
   *   The shipped storage record, with the provenance marker already added.
   */
  private function importConfigEntity(
    string $entityTypeId,
    string $name,
    array $data,
  ): void {
    $storage = $this->configManager
      ->getEntityTypeManager()
      ->getStorage($entityTypeId);
    $entityType = $storage->getEntityType();
    if (
      !$storage instanceof ConfigEntityStorageInterface
      || !$entityType instanceof ConfigEntityTypeInterface
    ) {
      return;
    }

    $entity = NULL;
    if (!$this->configFactory->getEditable($name)->isNew()) {
      // A stale placeholder cloned by core; updating keeps its UUID.
      $id = $storage->getIDFromConfigName(
        $name,
        $entityType->getConfigPrefix(),
      );
      $existing = $storage->load((string) $id);
      if ($existing instanceof ConfigEntityInterface) {
        $entity = $storage->updateFromStorageRecord($existing, $data);
      }
    }
    $entity ??= $storage->createFromStorageRecord($data);

    // As core's ConfigInstaller.php:428. No trustData(): it is deprecated
    // without replacement (ConfigEntityInterface.php:173), so the record is
    // cast against its schema on save.
    if ($entity->isInstallable()) {
      $entity->save();
    }
  }

  /**
   * Implements hook_help().
   *
   * @param string $route_name
   *   The route name.
   * @param \Drupal\Core\Routing\RouteMatchInterface $route_match
   *   The current route match.
   *
   * @return string
   *   The help page content, or an empty string.
   */
  #[Hook('help')]
  public function help(string $route_name, RouteMatchInterface $route_match): string {
    if ($route_name === 'help.page.apex_theme_settings') {
      return '<p>Coordinates the APEX theme settings form. Builds the base structure and dispatches to sub-modules via events. Required by all APEX sub-modules that add theme settings.</p>';
    }
    return '';
  }

}
