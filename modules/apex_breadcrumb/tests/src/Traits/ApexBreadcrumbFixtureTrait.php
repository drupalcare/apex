<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_breadcrumb\Traits;

use Drupal\Component\Serialization\Yaml;
use Drupal\node\NodeInterface;
use Drupal\taxonomy\TermInterface;

/**
 * Shared fixture helpers for the two apex_breadcrumb Functional classes.
 *
 * The module owns no template; the markup belongs to `apex_theme`'s
 * `breadcrumb.html.twig`. The fixture reads a rendered trail back out of it
 * and drives the two theme settings the module owns.
 *
 * ::breadcrumbTrail() reads `.apex-breadcrumb__menu li` (a linked item is
 * `a.apex-breadcrumb__url`, an unlinked one `span.apex-breadcrumb__title`) and
 * returns an href of NULL for the unlinked case.
 *
 * ::setBreadcrumbSettings() takes pairs rather than a keyed map so the loop
 * destructures instead of iterating `$key => $value`, which the
 * recursive-domain-guard sniff would flag.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
trait ApexBreadcrumbFixtureTrait {

  /**
   * The theme settings form this module writes its two checkboxes into.
   */
  private const SETTINGS_FORM = 'admin/appearance/settings/apex_theme';

  /**
   * A Views page — `applies()` accepts it through the `view_id` route default.
   */
  private const VIEWS_PATH = 'admin/people';

  /**
   * A route that is neither an entity canonical nor a view.
   *
   * This is the control case: core's fallback builder has to win here, which
   * is what makes the two outcomes meet inside one session.
   */
  private const UNSUPPORTED_PATH = 'admin/config';

  /**
   * The content type the node fixtures use.
   */
  private const FIXTURE_TYPE = 'apex_breadcrumb_fixture';

  /**
   * Permissions the admin pages and the settings form need.
   *
   * Every entry has to be defined by a module BOTH test classes install, or
   * ::drupalCreateUser() fails with "Invalid permission" in whichever class
   * installs less — which is why viewing a term rides on plain `access
   * content` rather than a taxonomy-owned permission.
   *
   * @var list<string>
   */
  private const BREADCRUMB_ADMIN_PERMISSIONS = [
    'administer themes',
    'access administration pages',
    'administer users',
    'access user profiles',
    'access content',
  ];

  /**
   * Writes theme settings the way a config import does.
   *
   * @param list<array{string, mixed}> $settings
   *   Setting name / value pairs.
   * @param bool $rebuild
   *   Whether to rebuild caches afterwards. Pass FALSE when the point of the
   *   test is that the config save alone invalidates the rendered page.
   */
  protected function setBreadcrumbSettings(array $settings, bool $rebuild = TRUE): void {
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
  protected function loginAsBreadcrumbAdmin(): void {
    $this->drupalLogin(
      $this->drupalCreateUser(self::BREADCRUMB_ADMIN_PERMISSIONS),
    );
  }

  /**
   * The breadcrumb trail the theme rendered, in document order.
   *
   * @return list<array{text: string, href: string|null}>
   *   One entry per `<li>`; `href` is NULL for an unlinked item.
   */
  protected function breadcrumbTrail(): array {
    $items = [];

    foreach ($this->getSession()->getPage()->findAll('css', '.apex-breadcrumb__menu li') as $item) {
      $link = $item->find('css', 'a.apex-breadcrumb__url');
      if ($link !== NULL) {
        $items[] = [
          'text' => trim($link->getText()),
          'href' => (string) $link->getAttribute('href'),
        ];
        continue;
      }

      $span = $item->find('css', 'span.apex-breadcrumb__title');
      if ($span !== NULL) {
        $items[] = ['text' => trim($span->getText()), 'href' => NULL];
      }
    }

    return $items;
  }

  /**
   * Just the texts of the rendered trail.
   *
   * @return list<string>
   *   The item labels, in document order.
   */
  protected function breadcrumbTexts(): array {
    return array_map(
      static fn (array $item): string => $item['text'],
      $this->breadcrumbTrail(),
    );
  }

  /**
   * This module's stylesheets on the current page, by file name.
   *
   * Aggregation is off in tests, so each library file is its own `<link>`.
   *
   * @return list<string>
   *   File names such as 'breadcrumb-scroll.css', in document order.
   */
  protected function breadcrumbStylesheets(): array {
    $found = [];

    foreach ($this->getSession()->getPage()->findAll('css', 'link[rel="stylesheet"]') as $link) {
      $href = (string) $link->getAttribute('href');
      if (!str_contains($href, '/apex_breadcrumb/css/')) {
        continue;
      }
      $found[] = basename((string) parse_url($href, PHP_URL_PATH));
    }

    return $found;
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
   * Creates a node of the fixture content type.
   *
   * @param string $title
   *   The node title.
   *
   * @return \Drupal\node\NodeInterface
   *   The saved node.
   */
  protected function breadcrumbNode(string $title): NodeInterface {
    $storage = $this->container->get('entity_type.manager')
      ->getStorage('node_type');
    if ($storage->load(self::FIXTURE_TYPE) === NULL) {
      $this->drupalCreateContentType([
        'type' => self::FIXTURE_TYPE,
        'name' => 'APEX breadcrumb fixture',
      ]);
    }

    return $this->drupalCreateNode([
      'type' => self::FIXTURE_TYPE,
      'title' => $title,
      'status' => NodeInterface::PUBLISHED,
    ]);
  }

  /**
   * Creates a taxonomy term in its own vocabulary.
   *
   * @param string $name
   *   The term name.
   *
   * @return \Drupal\taxonomy\TermInterface
   *   The saved term.
   */
  protected function breadcrumbTerm(string $name): TermInterface {
    $entityTypeManager = $this->container->get('entity_type.manager');
    $vocabularies = $entityTypeManager->getStorage('taxonomy_vocabulary');

    if ($vocabularies->load(self::FIXTURE_TYPE) === NULL) {
      $vocabularies->create([
        'vid' => self::FIXTURE_TYPE,
        'name' => 'APEX breadcrumb fixture',
      ])->save();
    }

    $term = $entityTypeManager->getStorage('taxonomy_term')->create([
      'vid' => self::FIXTURE_TYPE,
      'name' => $name,
    ]);
    $term->save();

    return $term;
  }

  /**
   * Reads a theme setting back without the test runner's cached copy.
   *
   * The submit happens in the child site's request; the test runner holds its
   * own config factory, and an object it loaded before that request would
   * still answer with the pre-submit value.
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
   * The mapping apex_breadcrumb's theme-settings schema declares.
   *
   * @return array<string, array<string, mixed>>
   *   Setting name => schema definition.
   */
  protected function breadcrumbSettingsSchema(): array {
    $schema = Yaml::decode(
      (string) file_get_contents(
        dirname(__DIR__, 3) . '/config/schema/apex_breadcrumb.schema.yml'
      )
    );
    $mapping = $schema['apex_apex_breadcrumb.theme_settings']['mapping'] ?? [];
    $this->assertNotEmpty(
      $mapping,
      'apex_breadcrumb declares no theme settings.',
    );

    return $mapping;
  }

}
