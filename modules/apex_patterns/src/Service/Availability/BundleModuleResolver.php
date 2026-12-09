<?php

declare(strict_types=1);

namespace Drupal\apex_patterns\Service\Availability;

use Drupal\apex_patterns\Service\Registry\PatternRegistryInterface;
use Drupal\Core\Cache\CacheBackendInterface;
use Drupal\Core\Extension\ModuleExtensionList;

/**
 * Finds the module that ships each paragraph type, from the code on disk.
 *
 * ONE SOURCE OF TRUTH. A paragraph type's owner is a fact the Paragraphs
 * Bundles files already state: the module that carries
 * `paragraphs.paragraphs_type.<bundle>.yml` in its `config/install` or
 * `config/optional`. Copying that into a map here would be a second copy of it
 * (measured: 33 bundles in 23 modules), so it is read from the files instead.
 * The paragraph type config entity cannot answer, because the suite declares
 * no dependencies on it (`dependencies: {  }`).
 *
 * Every module on the codebase is looked at (a paragraph type can ship from
 * any module, such as a widgets module), by two directory globs each, and the
 * result is cached in the discovery bin, which a cache rebuild clears. A
 * paragraph type two modules both ship goes to the first module in name order,
 * so the answer never depends on discovery order.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class BundleModuleResolver implements BundleModuleResolverInterface {

  /**
   * Cache id of the bundle-to-module map.
   */
  private const CACHE_ID = 'apex_patterns:bundle_modules';

  /**
   * The config file prefix that names a paragraph type.
   */
  private const CONFIG_PREFIX = 'paragraphs.paragraphs_type.';

  /**
   * The bundle-to-module map, or NULL until first read.
   *
   * @var array<string, string>|null
   */
  private ?array $map = NULL;

  /**
   * Constructs the resolver.
   *
   * @param \Drupal\Core\Extension\ModuleExtensionList $moduleList
   *   Every module on the codebase, installed or not.
   * @param string $root
   *   The Drupal root, so a relative module path becomes absolute.
   * @param \Drupal\Core\Cache\CacheBackendInterface $cache
   *   The discovery cache bin.
   */
  public function __construct(
    private readonly ModuleExtensionList $moduleList,
    private readonly string $root,
    private readonly CacheBackendInterface $cache,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function moduleFor(string $bundle): ?string {
    return $this->map()[$bundle] ?? NULL;
  }

  /**
   * The bundle-to-module map.
   *
   * @return array<string, string>
   *   Paragraph type id => module machine name.
   */
  private function map(): array {
    if ($this->map !== NULL) {
      return $this->map;
    }
    $cached = $this->cache->get(self::CACHE_ID);
    if ($cached !== FALSE && is_array($cached->data)) {
      $this->map = $cached->data;
      return $this->map;
    }
    $map = [];
    $names = array_map('strval', array_keys($this->moduleList->getList()));
    sort($names);
    foreach ($names as $name) {
      $base = $this->root . '/' . $this->moduleList->getPath($name);
      $files = array_merge(
        glob($base . '/config/install/' . self::CONFIG_PREFIX . '*.yml') ?: [],
        glob($base . '/config/optional/' . self::CONFIG_PREFIX . '*.yml') ?: [],
      );
      foreach ($files as $file) {
        $bundle = basename($file, '.yml');
        $bundle = substr($bundle, strlen(self::CONFIG_PREFIX));
        $map[$bundle] ??= $name;
      }
    }
    ksort($map);
    $this->cache->set(self::CACHE_ID, $map, CacheBackendInterface::CACHE_PERMANENT, [PatternRegistryInterface::CACHE_TAG]);
    $this->map = $map;
    return $this->map;
  }

}
