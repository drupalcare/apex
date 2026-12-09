<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_ai_bridge\Traits;

use Drupal\Core\Extension\ExtensionDiscovery;

/**
 * Skips a test when the optional AI contrib it needs is not installed.
 *
 * `ai_agents` and `ai_assistant_api` are not dependencies of this module (each
 * adds only a surface), so a test needing one tests an optional surface and
 * should not run, rather than error, when it is absent.
 *
 * The check runs before the container exists, so it cannot use the
 * `extension.list.module` service: KernelTestBase resolves $modules during
 * parent::setUp(). `ExtensionDiscovery` is the pre-container answer.
 *
 * Counting directory levels (`dirname(__DIR__, 7)`) was right for only one
 * layout and missed a package tree and a real `web/modules/contrib/` install,
 * where every module looked absent and every test skipped green. Discovery
 * finds a module wherever Drupal would.
 *
 * @package Drupal\Tests\apex_ai_bridge\Traits
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
trait OptionalAiContribTrait {

  /**
   * Skips the test unless every named module is discoverable on disk.
   *
   * @param list<string> $modules
   *   Module machine names.
   */
  protected function skipWithoutOptionalContrib(array $modules): void {
    $missing = [];

    $available = self::discoverModules();

    foreach ($modules as $module) {
      if (!array_key_exists($module, $available)) {
        $missing[] = $module;
      }
    }

    if ($missing !== []) {
      $this->markTestSkipped(sprintf(
        'Optional AI contrib not installed: %s. These modules are not '
        . 'dependencies of apex_ai_bridge by design, so the surfaces they '
        . 'provide cannot be exercised here. Install them to run this class.',
        implode(', ', $missing),
      ));
    }
  }

  /**
   * Every module Drupal can discover, keyed by machine name.
   *
   * Discovery rather than path arithmetic: it finds contrib, custom and
   * nested submodules such as `ai/modules/ai_chatbot`, through symlinks,
   * regardless of how deep this file sits.
   *
   * @return array<string, \Drupal\Core\Extension\Extension>
   *   Discovered modules.
   */
  private static function discoverModules(): array {
    // DRUPAL_ROOT comes from the PHPUnit bootstrap; if absent, report nothing
    // found so the test skips rather than errors.
    if (!defined('DRUPAL_ROOT') || !is_dir(DRUPAL_ROOT . '/core')) {
      return [];
    }

    // No file cache, so a scan from another checkout cannot go stale.
    $discovery = new ExtensionDiscovery(DRUPAL_ROOT, FALSE);

    return $discovery->scan('module');
  }

}
