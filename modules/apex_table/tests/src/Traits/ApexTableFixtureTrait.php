<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_table\Traits;

use Drupal\Component\Serialization\Yaml;
use Drupal\node\NodeInterface;

/**
 * Shared fixture helpers for the two apex_table Functional classes.
 *
 * Produces one table of each of the three contexts and reads back only what
 * this module contributed.
 *
 * ::tableCss() is scoped to this module's `<style>` tag
 * (`data-apex-table="{feature}"`, stamped by `ApexInlineCssInjector`), since
 * other APEX modules emit custom properties into their own tags on the same
 * page.
 *
 * ::contentTableNode() creates its own unfiltered text format: the context is
 * decided by `fieldContainsTable()` on the raw value, while whether a
 * `<table>` reaches the page is decided by the text format.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
trait ApexTableFixtureTrait {

  /**
   * The theme settings form this module writes its fields into.
   */
  private const SETTINGS_FORM = 'admin/appearance/settings/apex_theme';

  /**
   * A core admin page whose listing is a `#type => table` render array.
   *
   * The role collection is an entity list builder, so the table is core's own
   * and this module's classes have to arrive through `hook_preprocess_table`.
   */
  private const SYSTEM_TABLE_PATH = 'admin/people/roles';

  /**
   * A core admin page rendered by Views with the table style plugin.
   */
  private const VIEWS_TABLE_PATH = 'admin/people';

  /**
   * The text format the content-table fixture stores its body in.
   */
  private const RAW_FORMAT = 'apex_table_raw';

  /**
   * The permissions the two admin table pages and the settings form need.
   *
   * @var list<string>
   */
  private const TABLE_ADMIN_PERMISSIONS = [
    'administer themes',
    'access administration pages',
    'administer permissions',
    'administer users',
    'access user profiles',
  ];

  /**
   * Writes theme settings the way a config import does.
   *
   * Takes pairs rather than a keyed map to avoid the recursive-domain-guard
   * sniff, which fires on `$key => $value` loops.
   *
   * @param list<array{string, mixed}> $settings
   *   Setting name / value pairs.
   * @param bool $rebuild
   *   Whether to rebuild caches afterwards. Pass FALSE when the point of the
   *   test is that the config save alone invalidates the page.
   */
  protected function setTableSettings(array $settings, bool $rebuild = TRUE): void {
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
   * Logs in an administrator who can reach every page these tests use.
   */
  protected function loginAsTableAdmin(): void {
    $this->drupalLogin($this->drupalCreateUser(self::TABLE_ADMIN_PERMISSIONS));
  }

  /**
   * Logs in a theme administrator and opens the theme settings form.
   */
  protected function loginAsThemeAdmin(): void {
    $this->loginAsTableAdmin();
    $this->drupalGet(self::SETTINGS_FORM);
  }

  /**
   * The CSS inside one of this module's inline style tags on the page.
   *
   * @param string $feature
   *   The injector feature key, which is the table context: 'views',
   *   'system' or 'content'. One block is emitted per rendered context.
   *
   * @return string
   *   The style tag's contents, or an empty string when the module emitted no
   *   tag for that feature.
   */
  protected function tableCss(string $feature): string {
    $nodes = $this->getSession()->getPage()->findAll(
      'css',
      'style[data-apex-table="' . $feature . '"]',
    );

    $css = '';
    foreach ($nodes as $node) {
      $css .= $node->getHtml();
    }

    return $css;
  }

  /**
   * The class list of the first element matching a CSS selector.
   *
   * @param string $selector
   *   The CSS selector.
   *
   * @return list<string>
   *   The element's classes, or an empty list when nothing matches.
   */
  protected function classesOf(string $selector): array {
    $element = $this->getSession()->getPage()->find('css', $selector);
    if ($element === NULL) {
      return [];
    }

    return array_values(array_filter(
      explode(' ', (string) $element->getAttribute('class')),
      static fn (string $class): bool => $class !== '',
    ));
  }

  /**
   * This module's stylesheets on the current page, by file name.
   *
   * Aggregation is off in tests, so each library file is its own `<link>`.
   *
   * @return list<string>
   *   File names such as 'apex-table-global.css', in document order.
   */
  protected function tableStylesheets(): array {
    $found = [];

    foreach ($this->getSession()->getPage()->findAll('css', 'link[rel="stylesheet"]') as $link) {
      $href = (string) $link->getAttribute('href');
      if (!str_contains($href, '/apex_table/css/')) {
        continue;
      }
      $found[] = basename((string) parse_url($href, PHP_URL_PATH));
    }

    return $found;
  }

  /**
   * Creates a node whose body contains a real HTML table.
   *
   * @param bool $withTable
   *   FALSE stores prose with no table markup, for the negative case.
   *
   * @return \Drupal\node\NodeInterface
   *   The saved node.
   */
  protected function contentTableNode(bool $withTable = TRUE): NodeInterface {
    if (!$this->container->get('entity_type.manager')->getStorage('node_type')->load('apex_table_fixture')) {
      $this->drupalCreateContentType([
        'type' => 'apex_table_fixture',
        'name' => 'APEX table fixture',
      ]);
    }

    $body = $withTable
      ? '<table><thead><tr><th>Head</th></tr></thead>'
      . '<tbody><tr><td>Cell</td></tr></tbody></table>'
      : '<p>No table here.</p>';

    return $this->drupalCreateNode([
      'type' => 'apex_table_fixture',
      'body' => [
        'value' => $body,
        'format' => $this->rawTextFormat(),
      ],
    ]);
  }

  /**
   * Ensures a text format exists that renders stored HTML unchanged.
   *
   * @return string
   *   The format machine name.
   */
  protected function rawTextFormat(): string {
    $storage = $this->container->get('entity_type.manager')
      ->getStorage('filter_format');

    if ($storage->load(self::RAW_FORMAT) === NULL) {
      $storage->create([
        'format' => self::RAW_FORMAT,
        'name' => 'APEX table raw',
        'filters' => [],
      ])->save();
      foreach (['anonymous', 'authenticated'] as $role_id) {
        $this->container->get('entity_type.manager')
          ->getStorage('user_role')
          ->loadOverrideFree($role_id)
          ->grantPermission('use text format ' . self::RAW_FORMAT)
          ->trustData()
          ->save();
      }
    }

    return self::RAW_FORMAT;
  }

  /**
   * Reads a theme setting back without the test runner's cached copy.
   *
   * The submit runs in the child site's request; the runner's own config
   * factory would still answer with the pre-submit value.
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
   * The mapping apex_table's theme-settings schema declares.
   *
   * @return array<string, array<string, mixed>>
   *   Setting name => schema definition.
   */
  protected function tableSettingsSchema(): array {
    $schema = Yaml::decode(
      (string) file_get_contents(
        dirname(__DIR__, 3) . '/config/schema/apex_table.schema.yml'
      )
    );
    $mapping = $schema['apex_apex_table.theme_settings']['mapping'] ?? [];
    $this->assertNotEmpty($mapping, 'apex_table declares no theme settings.');

    return $mapping;
  }

}
