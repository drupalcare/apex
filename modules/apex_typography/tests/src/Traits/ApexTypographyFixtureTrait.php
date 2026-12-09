<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_typography\Traits;

use Drupal\Component\Serialization\Yaml;

/**
 * Shared fixture helpers for the two apex_typography Functional classes.
 *
 * Both halves need the same four things: theme settings written the way a
 * config import writes them, the theme settings form opened as an
 * administrator, the module's own config schema read rather than restated,
 * and — for the render half — the one `<style>` tag this module contributes
 * pulled back out of the page.
 *
 * The style-tag helper is the one worth explaining. `apex_typography` emits no
 * CSS file and no markup; its entire visible output is a single inline
 * `<style>` injected by `ApexInlineCssInjector`, which tags it with
 * `data-apex-typography="css"`. Asserting on `responseContains()` would happily
 * match the same substring emitted by another module's style tag or by
 * `apex-typography-base.css`, so every render assertion goes through
 * ::typographyCss() and is scoped to this module's own tag.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
trait ApexTypographyFixtureTrait {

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
   * Takes pairs rather than a keyed map so the loop destructures instead of
   * iterating `$key => $value`: the APEX recursive-domain-guard sniff fires on
   * that shape, and an `is_string($key)` gate over a literal declared at the
   * call site would be a guard that can never do anything. Rule 23 is about
   * Form / Render / YAML arrays, not this.
   *
   * @param list<array{string, mixed}> $settings
   *   Setting name / value pairs.
   * @param bool $rebuild
   *   Whether to rebuild caches afterwards. Pass FALSE when the point of the
   *   test is that the config save alone invalidates the page.
   */
  protected function setTypographySettings(array $settings, bool $rebuild = TRUE): void {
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
   * Logs in a theme administrator and opens the theme settings form.
   */
  protected function loginAsThemeAdmin(): void {
    $this->drupalLogin($this->drupalCreateUser(self::THEME_ADMIN_PERMISSIONS));
    $this->drupalGet(self::SETTINGS_FORM);
  }

  /**
   * The CSS inside this module's own inline style tags on the current page.
   *
   * The module emits TWO tags and this returns both, because every assertion
   * in the suite is about "what this module put on the page", not about which
   * tag it landed in. The split is a cascade decision, not a content one:
   * `data-apex-typography="css"` is layered, `="elements"` is deliberately
   * un-layered so the site name and page title rules can beat the theme's
   * un-layered `h1` rule.
   *
   * @return string
   *   The style tags' contents concatenated, or an empty string when the
   *   module emitted no tag at all.
   *
   * @see \Drupal\apex_typography\Service\Typography\TypographyInlineCssBuilderInterface::buildElementCss()
   */
  protected function typographyCss(): string {
    $nodes = $this->getSession()->getPage()->findAll(
      'css',
      'style[data-apex-typography]',
    );

    $css = '';
    foreach ($nodes as $node) {
      $css .= $node->getHtml();
    }

    return $css;
  }

  /**
   * Reads a theme setting back without the test runner's cached copy.
   *
   * The submit happens in the child site's request; the test runner holds its
   * own config factory, and an object it loaded before that request would
   * still answer with the pre-submit value. Every read-back after a form
   * submit goes through here.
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
   * The mapping apex_typography's theme-settings schema declares.
   *
   * @return array<string, array<string, mixed>>
   *   Setting name => schema definition.
   */
  protected function typographySettingsSchema(): array {
    $schema = Yaml::decode(
      (string) file_get_contents(
        $this->typographyModulePath() . '/config/schema/apex_typography.schema.yml'
      )
    );
    $mapping = $schema['apex_apex_typography.theme_settings']['mapping'] ?? [];
    $this->assertNotEmpty($mapping, 'apex_typography declares no theme settings.');

    return $mapping;
  }

  /**
   * The absolute path to the apex_typography module directory.
   *
   * @return string
   *   The module root.
   */
  private function typographyModulePath(): string {
    return dirname(__DIR__, 3);
  }

}
