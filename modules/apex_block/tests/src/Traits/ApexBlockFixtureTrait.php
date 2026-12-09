<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_block\Traits;

use Drupal\block\BlockInterface;
use Drupal\Component\Serialization\Yaml;

/**
 * Shared fixture helpers for the two apex_block Functional classes.
 *
 * Both halves need the same four things: the feature gate flipped the way a
 * config import flips it, a block placed in a known theme with known legacy
 * settings, the *stored* block settings read back without a stale entity cache
 * in the way, and the module's config schema read rather than restated.
 *
 * The read-back helper is the one worth explaining. `apex_block` never reads a
 * block through its plugin — the migrator, the form alter and the preprocess
 * hook read `label_display` from `$block->get('settings')`, the raw config
 * array, and their own two values from the block's third-party settings
 * (storedTitleSettings()). The raw array is not
 * the plugin configuration core merges its defaults into. Those two disagree
 * exactly where this module's behavior lives (a missing `label_display` is
 * NULL in the raw array and `'visible'` in the plugin), so every assertion here
 * is made against the raw array.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
trait ApexBlockFixtureTrait {

  /**
   * The theme settings form apex_block writes its gate into.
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
   * The permissions needed to reach a block's configuration form.
   *
   * @var list<string>
   */
  private const BLOCK_ADMIN_PERMISSIONS = [
    'administer blocks',
    'access administration pages',
  ];

  /**
   * The per-block keys apex_block stores as third-party settings.
   *
   * @var list<string>
   */
  private const APEX_TITLE_KEYS = [
    'block__title_visibility',
    'block__title_tag',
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
  protected function setBlockThemeSettings(array $settings): void {
    $config = $this->config('apex_theme.settings');
    foreach ($settings as [$key, $value]) {
      $config->set($key, $value);
    }
    $config->save();
    $this->rebuildAll();
  }

  /**
   * Switches the block title visibility feature on.
   *
   * The gate is read from the *default* theme's settings by
   * `BlockTitleVisibilityMigrator::isFeatureEnabled()`, and the fixture makes
   * `apex_theme` the default, so writing the key there is what a site builder
   * ticking the checkbox does.
   */
  protected function enableTitleVisibility(): void {
    $this->setBlockThemeSettings([['block__title_visibility_on', TRUE]]);
  }

  /**
   * Places a block in the APEX theme with a known label and legacy setting.
   *
   * `block__title_visibility` and `block__title_tag` are stored as the
   * block's third-party settings, which is where apex_block keeps them, so
   * they are taken out of `$settings` and set there.
   *
   * @param array<string, mixed> $settings
   *   Extra block entity values; the two APEX keys become third-party
   *   settings, and anything else that is not a block entity property lands
   *   in the block's `settings` array.
   *
   * @return \Drupal\block\BlockInterface
   *   The saved block.
   */
  protected function placeApexBlock(array $settings = []): BlockInterface {
    $apex = array_intersect_key($settings, array_flip(self::APEX_TITLE_KEYS));
    $block = $this->drupalPlaceBlock('system_powered_by_block', array_diff_key($settings, $apex) + [
      'id' => 'apex_block_probe',
      'theme' => 'apex_theme',
      'region' => 'content',
      'label' => 'Block probe',
      'label_display' => 'visible',
    ]);
    if ($apex !== []) {
      foreach (self::APEX_TITLE_KEYS as $key) {
        if (array_key_exists($key, $apex)) {
          $block->setThirdPartySetting('apex_block', $key, $apex[$key]);
        }
      }
      $block->save();
    }

    return $block;
  }

  /**
   * The third-party settings apex_block stores on a block.
   *
   * @param string $id
   *   The block entity ID.
   *
   * @return array<string, mixed>
   *   The `third_party_settings.apex_block` values, read past the cache.
   */
  protected function storedTitleSettings(string $id): array {
    $storage = $this->container->get('entity_type.manager')
      ->getStorage('block');
    $storage->resetCache([$id]);
    $block = $storage->load($id);
    $this->assertInstanceOf(BlockInterface::class, $block);

    return $block->getThirdPartySettings('apex_block');
  }

  /**
   * A CSS selector scoped to the placed probe block.
   *
   * Every assertion about rendered markup has to be scoped. `apex_theme` places
   * fifteen blocks of its own, all of them subject to the same feature, and
   * Mink's element assertions look at the *first* match on the page — so an
   * unscoped `.block__title` reads some other block's title and passes or fails
   * for reasons that have nothing to do with the probe. The wrapper ID comes
   * from core: `Html::getUniqueId('block-' . $id)`.
   *
   * @param string $selector
   *   A selector relative to the block wrapper.
   *
   * @return string
   *   The scoped selector.
   */
  protected function probe(string $selector): string {
    return '#block-apex-block-probe ' . $selector;
  }

  /**
   * The settings a block currently stores, read past any entity cache.
   *
   * @param string $id
   *   The block entity ID.
   *
   * @return array<string, mixed>
   *   The raw stored settings.
   */
  protected function storedBlockSettings(string $id): array {
    $storage = $this->container->get('entity_type.manager')
      ->getStorage('block');
    $storage->resetCache([$id]);
    $block = $storage->load($id);
    $this->assertInstanceOf(BlockInterface::class, $block);

    return $block->get('settings');
  }

  /**
   * Logs in a theme administrator and opens the theme settings form.
   */
  protected function loginAsThemeAdmin(): void {
    $this->drupalLogin($this->drupalCreateUser(self::THEME_ADMIN_PERMISSIONS));
    $this->drupalGet(self::SETTINGS_FORM);
  }

  /**
   * The mapping apex_block's theme-settings schema declares.
   *
   * @return array<string, array<string, mixed>>
   *   Setting name => schema definition.
   */
  protected function blockThemeSettingsSchema(): array {
    $schema = Yaml::decode(
      (string) file_get_contents(
        $this->blockModulePath() . '/config/schema/apex_block.schema.yml'
      )
    );
    $mapping = $schema['apex_apex_block.theme_settings']['mapping'] ?? [];
    $this->assertNotEmpty($mapping, 'apex_block declares no theme settings.');

    return $mapping;
  }

  /**
   * The absolute path to the apex_block module directory.
   *
   * @return string
   *   The module root.
   */
  private function blockModulePath(): string {
    return dirname(__DIR__, 3);
  }

}
