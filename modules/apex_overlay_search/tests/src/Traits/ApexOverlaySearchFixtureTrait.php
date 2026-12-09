<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_overlay_search\Traits;

use Drupal\Component\Serialization\Yaml;
use Drupal\Tests\apex_search\Traits\SearchApiEngineFixtureTrait;

/**
 * Shared fixture helpers for the two apex_overlay_search Functional classes.
 *
 * The module's runtime output is one `drupalSettings.apexOverlaySearch`
 * payload plus one preprocess variable; the overlay element belongs to
 * `apex_theme`'s `_overlay-search.html.twig` and the trigger to
 * `_header.html.twig`. The fixture reads the payload back and sets up the one
 * precondition both halves need.
 *
 * Everything is gated on the `overlay_search` region by two different gates:
 * - The admin UI is gated on config: `ThemeSettingsHelper::
 *   getOrganizedRegions()` lists the region only when
 *   `regionHasEnabledBlocks()` is TRUE; otherwise the parent never builds the
 *   `apex_settings.overlay_search` section.
 * - The overlay is gated on render: `page.html.twig` includes the partial
 *   only for a non-empty `page.overlay_search`.
 *
 * `apex_theme` seeds the region (`config/optional/
 * block.block.apex_theme_searchform.yml`) and depends on `search`, so tests
 * run against that fixture; ::emptyOverlaySearchRegion() covers the other
 * side.
 *
 * ::setOverlaySearchSettings() takes pairs rather than a keyed map so the loop
 * destructures instead of iterating `$key => $value`, which the APEX
 * recursive-domain-guard sniff flags.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
trait ApexOverlaySearchFixtureTrait {

  use SearchApiEngineFixtureTrait;

  /**
   * The theme settings form this module writes its five tabs into.
   */
  private const SETTINGS_FORM = 'admin/appearance/settings/apex_theme';

  /**
   * The region whose content the whole module is gated on.
   */
  private const OVERLAY_REGION = 'overlay_search';

  /**
   * The drupalSettings key the page-attachments hook writes.
   */
  private const PAYLOAD_KEY = 'apexOverlaySearch';

  /**
   * Permissions the settings form and the front page need.
   *
   * Every entry must be defined by a module both test classes install, or
   * ::drupalCreateUser() fails with "Invalid permission". `search` is safe
   * because `apex_theme` depends on it.
   *
   * @var list<string>
   */
  private const OVERLAY_ADMIN_PERMISSIONS = [
    'administer themes',
    'access administration pages',
    'access content',
  ];

  /**
   * Writes theme settings the way a config import does.
   *
   * @param list<array{string, mixed}> $settings
   *   Setting name / value pairs.
   * @param bool $rebuild
   *   Whether to rebuild caches afterwards; FALSE when the test proves the
   *   config save alone invalidates the page.
   */
  protected function setOverlaySearchSettings(array $settings, bool $rebuild = TRUE): void {
    $config = $this->config('apex_theme.settings');
    foreach ($settings as [$key, $value]) {
      $config->set($key, $value);
    }
    $config->save();

    if ($rebuild) {
      $this->rebuildAll();
    }
  }

  /**
   * Makes apex_search's engine real, so the overlay can actually render.
   *
   * Core Search is not used: it is moving to a contributed project
   * (policy #3476883) and APEX's search presentation is built on Search API,
   * which renders through Views.
   *
   * An index without an enabled server is disabled by Search API's own
   * `Index::preSave()` (`search_api/src/Entity/Index.php:1506-1519`), so
   * `SearchEngineDetector::hasUsableIndex()` is FALSE. The work is delegated
   * to SearchApiEngineFixtureTrait, which installs apex_search's shipped
   * server and index config and asserts instead of skipping.
   *
   * Consumers must carry ::searchEngineModules() in their own `$modules`.
   */
  protected function enableSearchEngine(): void {
    $this->assertSearchEngineActive();
  }

  /**
   * Logs in an administrator who can reach every page these tests use.
   */
  protected function loginAsOverlaySearchAdmin(): void {
    $this->drupalLogin(
      $this->drupalCreateUser(self::OVERLAY_ADMIN_PERMISSIONS),
    );
  }

  /**
   * The block entities apex_theme seeded into the overlay region.
   *
   * @return list<string>
   *   Block config entity ids, in storage order.
   */
  protected function overlaySearchBlockIds(): array {
    $blocks = $this->container->get('entity_type.manager')
      ->getStorage('block')
      ->loadByProperties([
        'theme' => 'apex_theme',
        'region' => self::OVERLAY_REGION,
      ]);

    return array_values(array_map(
      static fn ($block): string => (string) $block->id(),
      $blocks,
    ));
  }

  /**
   * Removes every block from the overlay region.
   *
   * The install a site builder produces by deleting the search block; the
   * admin section disappears with it.
   */
  protected function emptyOverlaySearchRegion(): void {
    $storage = $this->container->get('entity_type.manager')
      ->getStorage('block');
    $blocks = $storage->loadByProperties([
      'theme' => 'apex_theme',
      'region' => self::OVERLAY_REGION,
    ]);
    $this->assertNotEmpty($blocks, 'apex_theme seeded no overlay block.');
    $storage->delete($blocks);
    $this->rebuildAll();
  }

  /**
   * The overlay payload this module attached to the current page.
   *
   * @return array<string, mixed>
   *   The apexOverlaySearch drupalSettings, or an empty array when the hook
   *   declined to attach anything.
   */
  protected function overlaySearchPayload(): array {
    $settings = $this->getDrupalSettings();

    return is_array($settings[self::PAYLOAD_KEY] ?? NULL)
      ? $settings[self::PAYLOAD_KEY]
      : [];
  }

  /**
   * Whether the page carries an overlay payload at all.
   *
   * Distinct from an empty payload: the theme gate makes the key absent.
   *
   * @return bool
   *   TRUE when hook_preprocess_page attached the key.
   */
  protected function hasOverlaySearchPayload(): bool {
    return array_key_exists(self::PAYLOAD_KEY, $this->getDrupalSettings());
  }

  /**
   * This module's asset files on the current page, by file name.
   *
   * Aggregation is off in tests, so each library file is its own tag. The
   * library is attached from the theme's Twig partial, never the hook, so the
   * payload and the library are separate questions.
   *
   * @return list<string>
   *   File names such as 'overlay-search.js', in document order.
   */
  protected function overlaySearchAssets(): array {
    $found = [];
    $page = $this->getSession()->getPage();

    foreach ($page->findAll('css', 'link[rel="stylesheet"]') as $link) {
      $found[] = (string) $link->getAttribute('href');
    }
    foreach ($page->findAll('css', 'script[src]') as $script) {
      $found[] = (string) $script->getAttribute('src');
    }

    $assets = [];
    foreach ($found as $url) {
      if (!str_contains($url, '/apex_overlay_search/')) {
        continue;
      }
      $assets[] = basename((string) parse_url($url, PHP_URL_PATH));
    }

    return $assets;
  }

  /**
   * Reads a theme setting back without the test runner's cached copy.
   *
   * The submit happens in the child site's request; an object the runner
   * loaded earlier would answer with the pre-submit value.
   *
   * @param string $key
   *   The setting name.
   *
   * @return mixed
   *   The stored value.
   */
  protected function storedSetting(string $key): mixed {
    $factory = $this->container->get('config.factory');
    $factory->reset('apex_theme.settings');

    return $factory->get('apex_theme.settings')->get($key);
  }

  /**
   * The mapping apex_overlay_search's theme-settings schema declares.
   *
   * @return array<string, array<string, mixed>>
   *   Setting name => schema definition.
   */
  protected function overlaySearchSettingsSchema(): array {
    $schema = Yaml::decode(
      (string) file_get_contents(
        dirname(__DIR__, 3) . '/config/schema/apex_overlay_search.schema.yml'
      )
    );
    $mapping = $schema['apex_apex_overlay_search.theme_settings']['mapping']
      ?? [];
    $this->assertNotEmpty(
      $mapping,
      'apex_overlay_search declares no theme settings.',
    );

    return $mapping;
  }

  /**
   * The wrapper element of one dimension field on the settings form.
   *
   * The shared builder tags each wrapper with the hook attribute this module
   * passes, distinguishing otherwise identical `.apex-admin-dim` containers.
   *
   * @param string $name
   *   The dimension setting base name.
   *
   * @return \Behat\Mink\Element\NodeElement
   *   The wrapper element.
   */
  protected function dimensionWrapper(string $name) {
    $element = $this->getSession()->getPage()->find(
      'css',
      '[data-apex-overlay-search-field="' . $name . '"]',
    );
    $this->assertNotNull($element, 'No dimension wrapper for ' . $name . '.');

    return $element;
  }

}
