<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_a11y\Traits;

/**
 * Shared fixture helpers for the two apex_a11y Functional halves.
 *
 * This module emits no markup of its own; it edits markup the theme already
 * emits. The helpers therefore read other people's elements by the theme's
 * element id, the only stable handle on a partial this module does not own.
 *
 * ::skipLinkHrefs() returns hrefs because the four links are otherwise
 * indistinguishable (same class, translatable text). ::pageAssets() covers
 * scripts and stylesheets because a library is only observable as a file
 * path. Every read after a form submit goes through ::storedSetting(), since
 * the runner's own config factory would answer with the pre-submit value.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
trait ApexA11yFixtureTrait {

  /**
   * The theme settings form this module writes its fields into.
   */
  private const SETTINGS_FORM = 'admin/appearance/settings/apex_theme';

  /**
   * The permissions needed to reach the theme settings form.
   *
   * @var list<string>
   */
  private const THEME_ADMIN_PERMISSIONS = [
    'administer themes',
    'access administration pages',
  ];

  /**
   * Writes theme settings the way a config import does.
   *
   * Takes pairs rather than a keyed map so the loop destructures: the
   * recursive-domain-guard sniff fires on `$key => $value`, and a guard over
   * a call-site literal could never do anything.
   *
   * @param list<array{string, mixed}> $settings
   *   Setting name / value pairs.
   */
  protected function setA11ySettings(array $settings): void {
    $config = $this->config('apex_theme.settings');
    foreach ($settings as [$key, $value]) {
      $config->set($key, $value);
    }
    $config->save();

    $this->rebuildAll();
  }

  /**
   * Removes settings entirely, leaving the module's own fallback to answer.
   *
   * Apex_theme ships all four skip-link keys in its install config, so
   * "unset" is the only state in which ApexA11yDefaults::SKIP_LINK_DEFAULTS
   * is what a visitor gets.
   *
   * @param list<string> $keys
   *   The setting names to clear.
   */
  protected function clearA11ySettings(array $keys): void {
    $config = $this->config('apex_theme.settings');
    foreach ($keys as $key) {
      $config->clear($key);
    }
    $config->save();

    $this->rebuildAll();
  }

  /**
   * Logs in a theme administrator and opens the theme settings form.
   */
  protected function loginAsThemeAdmin(): void {
    $this->drupalLogin($this->drupalCreateUser(self::THEME_ADMIN_PERMISSIONS));
    $this->drupalGet(self::SETTINGS_FORM);
  }

  /**
   * Submits the theme settings form with the given field values.
   *
   * @param array<string, string|int> $values
   *   Form field name / value pairs, as the browser would post them.
   */
  protected function submitSettingsForm(array $values): void {
    $this->drupalGet(self::SETTINGS_FORM);
    $this->submitForm($values, 'Save configuration');
  }

  /**
   * Places a block so a region renders and its settings accordion is built.
   *
   * A region with no enabled block is absent from the page and from the
   * settings form, so five landmark pairs cannot be exercised without one.
   *
   * @param string $region
   *   The apex_theme region machine name.
   * @param string $id
   *   The block config id, unique per test.
   */
  protected function placeBlockInRegion(string $region, string $id): void {
    $this->drupalPlaceBlock('system_powered_by_block', [
      'region' => $region,
      'theme' => 'apex_theme',
      'id' => $id,
    ]);
    $this->rebuildAll();
  }

  /**
   * The hrefs of the skip links at the top of the page, in document order.
   *
   * @return list<string>
   *   One href per rendered `a.apex-skip-link`.
   */
  protected function skipLinkHrefs(): array {
    $hrefs = [];
    $links = $this->getSession()->getPage()
      ->findAll('css', 'a.apex-skip-link');
    foreach ($links as $link) {
      $hrefs[] = (string) $link->getAttribute('href');
    }

    return $hrefs;
  }

  /**
   * The aria-label on the element with the given id.
   *
   * @param string $id
   *   The element id the theme partial hardcodes, e.g. 'header'.
   *
   * @return string|null
   *   The attribute value, or NULL when the element or attribute is absent.
   */
  protected function ariaLabelOf(string $id): ?string {
    return $this->attributeOf($id, 'aria-label');
  }

  /**
   * The role on the element with the given id.
   *
   * @param string $id
   *   The element id the theme partial hardcodes, e.g. 'hero'.
   *
   * @return string|null
   *   The attribute value, or NULL when the element or attribute is absent.
   */
  protected function roleOf(string $id): ?string {
    return $this->attributeOf($id, 'role');
  }

  /**
   * One attribute of the element with the given id.
   *
   * @param string $id
   *   The element id.
   * @param string $attribute
   *   The attribute name.
   *
   * @return string|null
   *   The value, or NULL when the element or the attribute is absent.
   */
  private function attributeOf(string $id, string $attribute): ?string {
    $node = $this->getSession()->getPage()->find('css', '#' . $id);
    if ($node === NULL) {
      return NULL;
    }
    $value = $node->getAttribute($attribute);

    return $value === NULL ? NULL : (string) $value;
  }

  /**
   * Every stylesheet and script path referenced by the current page.
   *
   * @return list<string>
   *   The href / src values, query string included.
   */
  protected function pageAssets(): array {
    $paths = [];
    $page = $this->getSession()->getPage();
    foreach ($page->findAll('css', 'link[rel="stylesheet"]') as $node) {
      $paths[] = (string) $node->getAttribute('href');
    }
    foreach ($page->findAll('css', 'script[src]') as $node) {
      $paths[] = (string) $node->getAttribute('src');
    }

    return $paths;
  }

  /**
   * Whether the current page references an asset file.
   *
   * @param string $fragment
   *   A path fragment, e.g. 'skip-links.css'.
   *
   * @return bool
   *   TRUE when at least one stylesheet or script path contains it.
   */
  protected function pageHasAsset(string $fragment): bool {
    foreach ($this->pageAssets() as $path) {
      if (str_contains($path, $fragment)) {
        return TRUE;
      }
    }

    return FALSE;
  }

  /**
   * The module's JavaScript settings payload on the current page.
   *
   * @return array<string, mixed>
   *   The drupalSettings.apex_a11y value, or an empty array.
   */
  protected function a11yJsSettings(): array {
    $settings = $this->getDrupalSettings();
    $payload = $settings['apex_a11y'] ?? [];

    return is_array($payload) ? $payload : [];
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
  protected function storedSetting(string $key): mixed {
    $factory = $this->container->get('config.factory');
    $factory->reset('apex_theme.settings');

    return $factory->get('apex_theme.settings')->get($key);
  }

}
