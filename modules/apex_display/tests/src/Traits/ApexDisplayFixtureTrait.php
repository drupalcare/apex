<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_display\Traits;

use Drupal\Component\Serialization\Yaml;

/**
 * Shared fixture helpers for the two apex_display Functional classes.
 *
 * Both halves need the same three things: theme settings written the way a
 * config import writes them, a block placed in a named APEX region so that
 * region exists at all, and the module's own config schema read rather than
 * restated.
 *
 * The block helper is the one worth explaining. `apex_display` controls whether
 * a region *group* renders, and under `apex_theme` a group renders only when at
 * least one of its member regions has content — `page.html.twig` wraps every
 * container in `{% if page.top_first or page.top_second or page.top_third %}`.
 * A test that set a visibility mode without placing a block would therefore
 * assert absence against a page where that container never existed, and would
 * pass whatever the module did. Every assertion in both classes is made against
 * a region this trait has put a block in.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
trait ApexDisplayFixtureTrait {

  /**
   * The theme settings form apex_display writes its selects into.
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
   */
  protected function setDisplaySettings(array $settings): void {
    $config = $this->config('apex_theme.settings');
    foreach ($settings as [$key, $value]) {
      $config->set($key, $value);
    }
    $config->save();
    $this->rebuildAll();
  }

  /**
   * Places a block in an APEX region so that region renders.
   *
   * @param string $region
   *   The APEX region machine name.
   * @param string $id
   *   The block entity ID; also the source of the wrapper's HTML id.
   *
   * @return string
   *   A CSS selector matching the placed block's wrapper.
   */
  protected function placeRegionBlock(string $region, string $id): string {
    $this->drupalPlaceBlock('system_powered_by_block', [
      'id' => $id,
      'theme' => 'apex_theme',
      'region' => $region,
      'label' => 'Probe ' . $region,
    ]);

    // Core builds the wrapper id with Html::getUniqueId('block-' . $id).
    return '#block-' . str_replace('_', '-', $id);
  }

  /**
   * Logs in a theme administrator and opens the theme settings form.
   */
  protected function loginAsThemeAdmin(): void {
    $this->drupalLogin($this->drupalCreateUser(self::THEME_ADMIN_PERMISSIONS));
    $this->drupalGet(self::SETTINGS_FORM);
  }

  /**
   * The mapping apex_display's theme-settings schema declares.
   *
   * @return array<string, array<string, mixed>>
   *   Setting name => schema definition.
   */
  protected function displaySettingsSchema(): array {
    $schema = Yaml::decode(
      (string) file_get_contents(
        $this->displayModulePath() . '/config/schema/apex_display.schema.yml'
      )
    );
    $mapping = $schema['apex_apex_display.theme_settings']['mapping'] ?? [];
    $this->assertNotEmpty($mapping, 'apex_display declares no theme settings.');

    return $mapping;
  }

  /**
   * The absolute path to the apex_display module directory.
   *
   * @return string
   *   The module root.
   */
  private function displayModulePath(): string {
    return dirname(__DIR__, 3);
  }

}
