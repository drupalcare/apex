<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_search\Traits;

/**
 * Shared fixture helpers for the two apex_search Functional halves.
 *
 * Kept apart from SearchApiEngineFixtureTrait (the Search API precondition,
 * also used by `apex_overlay_search`): this one drives the theme settings form
 * and reads the rendered page.
 *
 * Every read after a submit goes through ::storedSearchSetting(): the submit
 * happens in the child site's request, and the runner's config factory still
 * answers with the pre-submit value for an object loaded earlier.
 *
 * The rendered classes are on `<body>`: `preprocess_html()` receives the body
 * element's `$variables['attributes']` (`html.html.twig` prints
 * `html_attributes` on `<html>`), so ::bodyClasses() is where `apex-search--*`
 * is looked for; the whole response could match a stylesheet URL or comment.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
trait ApexSearchFixtureTrait {

  /**
   * The theme settings form this module builds its accordion on.
   */
  private const SEARCH_SETTINGS_FORM = 'admin/appearance/settings/apex_theme';

  /**
   * The permissions needed to reach that form at all.
   *
   * @var list<string>
   */
  private const SEARCH_ADMIN_PERMISSIONS = [
    'administer themes',
    'access administration pages',
  ];

  /**
   * Writes theme settings the way a config import does.
   *
   * Takes pairs, not a keyed map, to avoid the recursive-domain-guard sniff.
   *
   * @param list<array{string, mixed}> $settings
   *   Setting name / value pairs.
   */
  protected function setSearchSettings(array $settings): void {
    $config = $this->config('apex_theme.settings');
    foreach ($settings as [$key, $value]) {
      $config->set($key, $value);
    }
    $config->save();

    $this->rebuildAll();
  }

  /**
   * Logs in a theme administrator and opens the theme settings form.
   */
  protected function loginAsSearchThemeAdmin(): void {
    $this->drupalLogin(
      $this->drupalCreateUser(self::SEARCH_ADMIN_PERMISSIONS),
    );
    $this->drupalGet(self::SEARCH_SETTINGS_FORM);
  }

  /**
   * Submits the theme settings form with the given field values.
   *
   * @param array<string, string|int> $values
   *   Form field name / value pairs, as the browser would post them.
   */
  protected function submitSearchSettingsForm(array $values): void {
    $this->drupalGet(self::SEARCH_SETTINGS_FORM);
    $this->submitForm($values, 'Save configuration');
  }

  /**
   * Reads a theme setting back without the test runner's cached copy.
   *
   * @param string $key
   *   The setting name.
   *
   * @return mixed
   *   The stored value.
   */
  protected function storedSearchSetting(string $key): mixed {
    $factory = $this->container->get('config.factory');
    $factory->reset('apex_theme.settings');

    return $factory->get('apex_theme.settings')->get($key);
  }

  /**
   * The class attribute of the rendered `<body>` element.
   *
   * @return string
   *   The class list, or an empty string when the element carries none.
   */
  protected function bodyClasses(): string {
    $body = $this->getSession()->getPage()->find('css', 'body');
    self::assertNotNull($body, 'The page rendered a <body> element.');

    return (string) $body->getAttribute('class');
  }

}
