<?php

declare(strict_types=1);

namespace Drupal\apex_patterns\Service\Availability;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;

/**
 * Compares a pattern's tree with the paragraph types the site really has.
 *
 * THE TRUTH IS THE SITE, NOT A LIST. A pattern needs whatever its tree uses, so
 * availability is read from the tree and from the `paragraphs_type` entities
 * that exist now. Nothing here restates which bundle needs which module: that
 * is BundleModuleResolverInterface's, and it reads it from the files.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class PatternAvailability implements PatternAvailabilityInterface {

  /**
   * The paragraph type ids the site has, or NULL until first read.
   *
   * @var list<string>|null
   */
  private ?array $installed = NULL;

  /**
   * Constructs the service.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   Reads the site's paragraph types.
   * @param \Drupal\apex_patterns\Service\Availability\BundleModuleResolverInterface $bundleModules
   *   Names the module that ships a paragraph type.
   * @param \Drupal\Core\Extension\ModuleHandlerInterface $moduleHandler
   *   Tells whether a required module is enabled.
   */
  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly BundleModuleResolverInterface $bundleModules,
    private readonly ModuleHandlerInterface $moduleHandler,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function bundlesOf(array $pattern): array {
    $bundles = [];
    $this->collect($pattern['tree'] ?? [], $bundles);
    return array_keys($bundles);
  }

  /**
   * {@inheritdoc}
   */
  public function check(array $pattern): array {
    $installed = $this->installedBundles();
    $modules = [];
    $missingBundles = [];
    $missingModules = [];
    foreach ($this->bundlesOf($pattern) as $bundle) {
      $owner = $this->bundleModules->moduleFor($bundle);
      if ($owner !== NULL) {
        $modules[$owner] = $owner;
      }
      if (!in_array($bundle, $installed, TRUE)) {
        $missingBundles[] = $bundle;
        if ($owner !== NULL) {
          $missingModules[$owner] = $owner;
        }
      }
    }
    foreach ($pattern['requires']['modules'] ?? [] as $module) {
      $modules[$module] = $module;
      if (!$this->moduleHandler->moduleExists($module)) {
        $missingModules[$module] = $module;
      }
    }
    return [
      'available' => $missingBundles === [] && $missingModules === [],
      'modules' => array_values($modules),
      'missing_bundles' => $missingBundles,
      'missing_modules' => array_values($missingModules),
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function hidden(array $pattern): bool {
    foreach ($pattern['requires']['modules'] ?? [] as $module) {
      if (!$this->moduleHandler->moduleExists((string) $module)) {
        return TRUE;
      }
    }
    return FALSE;
  }

  /**
   * {@inheritdoc}
   */
  public function cacheTags(): array {
    $tags = ['config:core.extension'];
    if ($this->entityTypeManager->hasDefinition('paragraphs_type')) {
      $tags = array_merge(
        $tags,
        $this->entityTypeManager->getDefinition('paragraphs_type')->getListCacheTags(),
      );
    }
    return $tags;
  }

  /**
   * Collects every bundle in a tree node and below it.
   *
   * @param array<string, mixed> $node
   *   A tree node: a bundle, its slots, and each slot's item or sequence.
   * @param array<string, true> $bundles
   *   The bundles found so far, keyed by id, in the order met.
   */
  private function collect(array $node, array &$bundles): void {
    if (isset($node['bundle']) && is_string($node['bundle'])) {
      $bundles[$node['bundle']] = TRUE;
    }
    foreach ($node['slots'] ?? [] as $slot) {
      if (!is_array($slot)) {
        continue;
      }
      if (isset($slot['item']) && is_array($slot['item'])) {
        $this->collect($slot['item'], $bundles);
      }
      foreach ($slot['sequence'] ?? [] as $item) {
        if (is_array($item)) {
          $this->collect($item, $bundles);
        }
      }
    }
  }

  /**
   * The paragraph type ids the site has.
   *
   * @return list<string>
   *   The ids; empty when the paragraphs_type entity type is not defined.
   */
  private function installedBundles(): array {
    if ($this->installed === NULL) {
      $this->installed = [];
      if ($this->entityTypeManager->hasDefinition('paragraphs_type')) {
        $ids = $this->entityTypeManager->getStorage('paragraphs_type')
          ->getQuery()
          ->accessCheck(FALSE)
          ->execute();
        $this->installed = array_values(array_map('strval', $ids));
      }
    }
    return $this->installed;
  }

}
