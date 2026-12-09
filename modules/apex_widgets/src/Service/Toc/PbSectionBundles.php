<?php

declare(strict_types=1);

namespace Drupal\apex_widgets\Service\Toc;

use Drupal\Core\Extension\ModuleHandlerInterface;

/**
 * The paragraph types paragraphs_bundles writes a section id on.
 *
 * The paragraphs_bundles module writes the id only for its MANAGED
 * bundles: the types shipped in `config/optional` by `paragraphs_bundles`
 * or by an installed
 * `paragraph_bundle_*` module (PbPreprocessHook::managedBundles(), which is
 * private, so it cannot be called). Linking any other type would give a
 * dead fragment (review m5).
 *
 * THIS IS A DERIVED COPY OF PB's RULE, and it is pinned: the Kernel test
 * PbSectionBundlesDriftTest compares this list to PB's own managedBundles()
 * on a real install and fails on any difference. The lasting fix is a
 * public API on paragraphs_bundles (hand-off D-j), after which this class
 * calls it instead.
 *
 * @package Drupal\apex_widgets\Service\Toc
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class PbSectionBundles implements SectionBundlesInterface {

  /**
   * The managed bundles, computed once per request.
   *
   * @var list<string>|null
   */
  private ?array $bundles = NULL;

  /**
   * Constructs the list.
   *
   * @param \Drupal\Core\Extension\ModuleHandlerInterface $moduleHandler
   *   Lists the installed modules and their paths.
   */
  public function __construct(
    private readonly ModuleHandlerInterface $moduleHandler,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function writesSectionId(string $bundle): bool {
    return in_array($bundle, $this->bundles(), TRUE);
  }

  /**
   * Every managed bundle, by PB's rule.
   *
   * @return list<string>
   *   Paragraph type machine names, sorted.
   */
  public function bundles(): array {
    if ($this->bundles !== NULL) {
      return $this->bundles;
    }
    $bundles = [];
    foreach (array_keys($this->moduleHandler->getModuleList()) as $name) {
      if ($name !== 'paragraphs_bundles' && !str_starts_with($name, 'paragraph_bundle_')) {
        continue;
      }
      $files = glob($this->moduleHandler->getModule($name)->getPath()
        . '/config/optional/paragraphs.paragraphs_type.*.yml');
      foreach (is_array($files) ? $files : [] as $file) {
        if (preg_match('#^paragraphs\.paragraphs_type\.(.+)\.yml$#', basename($file), $m) === 1) {
          $bundles[] = $m[1];
        }
      }
    }
    $bundles = array_values(array_unique($bundles));
    sort($bundles);
    return $this->bundles = $bundles;
  }

}
