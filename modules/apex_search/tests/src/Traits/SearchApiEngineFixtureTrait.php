<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_search\Traits;

/**
 * Gives a browser test a Search API engine this module will actually present.
 *
 * Every apex_search surface is gated on `SearchEngineDetector::isActive()`,
 * so without this fixture a Functional test measures only the stand-down path.
 *
 * The engine is this module's own shipped config
 * (`config/optional/search_api.server.apex_search_db.yml` and
 * `search_api.index.apex_search_content.yml`), not a hand-built index: a
 * serverless index is disabled by `Index::preSave()`
 * (`search_api/src/Entity/Index.php:1506-1519`, `isServerEnabled()` at
 * `Index.php:645-647`). Core imports the optional config only once its
 * dependencies are met, so `search_api_db` is required in
 * ::searchEngineModules().
 *
 * It asserts and never skips; on failure the message prints both halves of
 * `hasUsableIndex()`.
 *
 * Consumers must add ::searchEngineModules() to their own `$modules`: a trait
 * cannot merge into a static property the class already declares.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
trait SearchApiEngineFixtureTrait {

  /**
   * The config prefix every Search API index shares.
   */
  private const INDEX_PREFIX = 'search_api.index.';

  /**
   * The modules that make apex_search's shipped engine config installable.
   *
   * `search_api_db` is the backend the shipped server declares; without it
   * core skips the server config and the index that depends on it.
   *
   * @return list<string>
   *   Module machine names to merge into the test class's own $modules.
   */
  protected static function searchEngineModules(): array {
    return ['search_api', 'search_api_db', 'node'];
  }

  /**
   * Asserts the detector reports a usable engine, and says why when not.
   *
   * Call before anything that depends on apex_search being active. A failed
   * engine is a broken fixture and must be loud.
   */
  protected function assertSearchEngineActive(): void {
    $detector = $this->container->get('apex_search.engine_detector');

    self::assertTrue(
      $detector->isEngineInstalled(),
      'search_api must be installed; add self::searchEngineModules() to $modules.',
    );

    self::assertTrue(
      $detector->isActive(),
      sprintf(
        "SearchEngineDetector reports no usable index.\n"
        . "Half 1 — config the factory can see under '%s': %s\n"
        . "Half 2 — each one's stored `status`: %s\n"
        . 'A FALSE status usually means the index was saved without an enabled '
        . 'server: Index::preSave() disables it (Index.php:1506-1519).',
        self::INDEX_PREFIX,
        implode(', ', $this->searchIndexNames()) ?: '(none)',
        $this->describeSearchIndexStatuses() ?: '(none)',
      ),
    );
  }

  /**
   * Makes the engine unusable the way a site builder would: disable the index.
   *
   * Disabling the index rather than uninstalling `search_api` keeps
   * `isEngineInstalled()` TRUE, the state the settings form has its own
   * message for.
   */
  protected function disableSearchEngine(): void {
    foreach ($this->searchIndexNames() as $name) {
      $this->config($name)->set('status', FALSE)->save();
    }

    $this->rebuildAll();

    self::assertFalse(
      $this->container->get('apex_search.engine_detector')->isActive(),
      'Disabling every index must make the detector report no usable engine.',
    );
  }

  /**
   * Every Search API index config name currently stored.
   *
   * @return list<string>
   *   Config object names.
   */
  protected function searchIndexNames(): array {
    $factory = $this->container->get('config.factory');
    $factory->reset();

    return array_values($factory->listAll(self::INDEX_PREFIX));
  }

  /**
   * The stored `status` of every index, rendered for a failure message.
   *
   * Prints the raw value with its type (boolean TRUE versus the string `'1'`).
   *
   * @return string
   *   A human-readable list.
   */
  protected function describeSearchIndexStatuses(): string {
    $factory = $this->container->get('config.factory');
    $parts = [];
    foreach ($this->searchIndexNames() as $name) {
      $parts[] = $name . ' => ' . var_export($factory->get($name)->get('status'), TRUE);
    }

    return implode('; ', $parts);
  }

}
