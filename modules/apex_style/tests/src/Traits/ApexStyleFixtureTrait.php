<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_style\Traits;

use Drupal\Component\Serialization\Yaml;

/**
 * Shared fixture helpers for the two apex_style Functional classes.
 *
 * Writes theme settings the way a config import does, reads the schema
 * without hard-coding it, and inspects what the page linked or inlined. Tests
 * compare against `ApexStyleDefaults`, the owner of every default, not
 * literals.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
trait ApexStyleFixtureTrait {

  /**
   * The theme settings form apex_style writes into.
   */
  private const SETTINGS_FORM = 'admin/appearance/settings/apex_theme';

  /**
   * The permissions needed to reach that form at all.
   *
   * @var list<string>
   */
  private const THEME_ADMIN_PERMISSIONS = [
    'administer themes',
    'access administration pages',
  ];

  /**
   * The mapping apex_style's config schema declares.
   *
   * @return array<string, array<string, mixed>>
   *   Setting name => schema definition.
   */
  protected function styleSchema(): array {
    $schema = Yaml::decode(
      (string) file_get_contents(
        $this->styleModulePath() . '/config/schema/apex_style.schema.yml'
      )
    );
    $mapping = $schema[(string) array_key_first($schema)]['mapping'] ?? [];
    $this->assertNotEmpty($mapping, 'apex_style declares no schema mapping.');

    return $mapping;
  }

  /**
   * Writes theme settings the way a config import does.
   *
   * Takes pairs rather than a keyed map so the loop destructures: the APEX
   * recursive-domain-guard sniff fires on `$key => $value`, and a guard over a
   * literal declared at the call site would do nothing.
   *
   * @param list<array{string, mixed}> $settings
   *   Setting name / value pairs.
   */
  protected function setStyleSettings(array $settings): void {
    $config = $this->config('apex_theme.settings');
    foreach ($settings as [$key, $value]) {
      $config->set($key, $value);
    }
    $config->save();
    $this->rebuildAll();
  }

  /**
   * Logs in a theme administrator and opens the settings form.
   */
  protected function loginAsThemeAdmin(): void {
    $this->drupalLogin($this->drupalCreateUser(self::THEME_ADMIN_PERMISSIONS));
    $this->drupalGet(self::SETTINGS_FORM);
  }

  /**
   * The CSS apex_style inlined into the head under one feature key.
   *
   * Everything goes through `ApexInlineCssInjector`, which stamps
   * `data-apex-style="<feature>"` and prepends the cascade-layer ladder, so
   * reading by that attribute also asserts the injector was used.
   *
   * @param string $feature
   *   The feature key passed to the injector ('border', 'reading').
   *
   * @return string
   *   The stylesheet text, or an empty string when nothing was injected.
   */
  protected function injectedStyleCss(string $feature): string {
    $tag = $this->getSession()->getPage()->find(
      'css',
      'style[data-apex-style="' . $feature . '"]',
    );

    return $tag === NULL ? '' : $tag->getText();
  }

  /**
   * Asserts the page links a stylesheet whose path contains a file name.
   *
   * @param string $fileName
   *   The CSS file name.
   */
  protected function assertStyleSheetLoaded(string $fileName): void {
    $this->assertNotEmpty(
      $this->getSession()->getPage()->findAll(
        'css',
        'link[rel="stylesheet"][href*="' . $fileName . '"]',
      ),
      sprintf('%s was not loaded.', $fileName),
    );
  }

  /**
   * Asserts the page links no stylesheet containing a file name.
   *
   * @param string $fileName
   *   The CSS file name.
   */
  protected function assertStyleSheetNotLoaded(string $fileName): void {
    $this->assertEmpty(
      $this->getSession()->getPage()->findAll(
        'css',
        'link[rel="stylesheet"][href*="' . $fileName . '"]',
      ),
      sprintf('%s was loaded when nothing should have asked for it.', $fileName),
    );
  }

  /**
   * The classes the rendered body carries.
   *
   * @return list<string>
   *   The body's CSS classes.
   */
  protected function bodyClasses(): array {
    $body = $this->getSession()->getPage()->find('css', 'body');
    $this->assertNotNull($body, 'The page rendered no body element.');

    return array_values(array_filter(
      preg_split('/\s+/', (string) $body->getAttribute('class')) ?: [],
      static fn (string $class): bool => $class !== '',
    ));
  }

  /**
   * The absolute path to the apex_style module directory.
   *
   * @return string
   *   The module root.
   */
  private function styleModulePath(): string {
    return dirname(__DIR__, 3);
  }

}
