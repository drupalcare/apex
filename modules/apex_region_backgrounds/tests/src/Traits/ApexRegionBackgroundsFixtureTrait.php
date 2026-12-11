<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_region_backgrounds\Traits;

/**
 * Shared fixture helpers for the two apex_region_backgrounds Functional halves.
 *
 * Both halves need the same four things: theme settings written the way a
 * config import writes them, a block placed in a named APEX region so that
 * region's accordion exists at all, the theme settings form opened as an
 * administrator, and — for the file half — the generated stylesheet read back
 * off disk.
 *
 * The block helper exists because `ThemeSettingsSubscriber` skips any region
 * whose accordion is not already in the form, and under `apex_theme` that
 * accordion exists only once `regionHasEnabledBlocks()` is TRUE.
 *
 * This module writes a real file to `public://apex/region-backgrounds.css`
 * rather than an inline `<style>`, so every rule assertion goes through
 * ::generatedCss(), which reads the file the module wrote.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
trait ApexRegionBackgroundsFixtureTrait {

  /**
   * The theme settings form this module writes its fields into.
   */
  private const SETTINGS_FORM = 'admin/appearance/settings/apex_theme';

  /**
   * URI of the stylesheet the module generates.
   */
  private const CSS_FILE_URI = 'public://apex/region-backgrounds.css';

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
   * Takes pairs rather than a keyed map so the loop destructures: the APEX
   * recursive-domain-guard sniff fires on `$key => $value` iteration.
   *
   * @param list<array{string, mixed}> $settings
   *   Setting name / value pairs.
   * @param bool $rebuild
   *   Whether to rebuild caches afterwards. Pass FALSE when the point of the
   *   test is that the config save alone invalidates the rendered page.
   */
  protected function setBackgroundSettings(
    array $settings,
    bool $rebuild = TRUE,
  ): void {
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
   * The CSS selector the canonical regions provider gives a region.
   *
   * Derived, never restated, so a rename in `apex.regions.yml` cannot leave a
   * hard-coded selector passing.
   *
   * @param string $regionId
   *   The region machine name.
   *
   * @return string
   *   The region's CSS selector.
   */
  protected function regionSelector(string $regionId): string {
    return $this->container
      ->get('apex.regions_provider')
      ->getRegionSelector($regionId);
  }

  /**
   * The stylesheet URLs the current page links for this module.
   *
   * @return list<string>
   *   Matching `href` values, in document order.
   */
  protected function linkedBackgroundStylesheets(): array {
    $hrefs = [];
    $nodes = $this->getSession()->getPage()->findAll(
      'css',
      'link[rel="stylesheet"]',
    );
    foreach ($nodes as $node) {
      $href = (string) $node->getAttribute('href');
      if (str_contains($href, 'region-background')) {
        $hrefs[] = $href;
      }
    }

    return $hrefs;
  }

  /**
   * Places a block in an APEX region so that region's accordion is built.
   *
   * @param string $region
   *   The APEX region machine name.
   * @param string $id
   *   The block entity ID.
   */
  protected function placeRegionBlock(string $region, string $id): void {
    $this->drupalPlaceBlock('system_powered_by_block', [
      'id' => $id,
      'theme' => 'apex_theme',
      'region' => $region,
      'label' => 'Probe ' . $region,
    ]);
  }

  /**
   * Logs in a theme administrator and opens the theme settings form.
   */
  protected function loginAsThemeAdmin(): void {
    $this->drupalLogin($this->drupalCreateUser(self::THEME_ADMIN_PERMISSIONS));
    $this->drupalGet(self::SETTINGS_FORM);
  }

  /**
   * Regenerates the stylesheet the way the form's submit handler does.
   *
   * Tests that write config directly bypass `ThemeSettingsSubscriber::
   * handleSubmit()`, the only thing that rebuilds the file; config alone never
   * repaints.
   */
  protected function regenerateBackgroundCss(): void {
    $this->container
      ->get('apex_region_backgrounds.css_generator')
      ->regenerate(TRUE, 'apex_theme');
  }

  /**
   * The contents of the generated stylesheet.
   *
   * @return string
   *   The CSS, or an empty string when the module wrote no file at all.
   */
  protected function generatedCss(): string {
    $path = $this->generatedCssPath();
    if ($path === NULL) {
      return '';
    }

    return (string) file_get_contents($path);
  }

  /**
   * The generated stylesheet's stream URI, when it exists.
   *
   * Asks the shared manager so the fixture agrees with the service about
   * where a generated asset lives.
   *
   * @return string|null
   *   The stream URI, or NULL when no file has been written.
   */
  protected function generatedCssUri(): ?string {
    return $this->container
      ->get('apex.css.file_manager')
      ->getUri(self::CSS_FILE_URI);
  }

  /**
   * The real filesystem path of the generated stylesheet, when it exists.
   *
   * @return string|null
   *   The absolute path, or NULL when no file has been written.
   */
  protected function generatedCssPath(): ?string {
    $uri = $this->generatedCssUri();
    if ($uri === NULL) {
      return NULL;
    }

    $path = $this->container->get('file_system')->realpath($uri);

    return ($path !== FALSE && is_file($path)) ? $path : NULL;
  }

  /**
   * Reads a theme setting back without the test runner's cached copy.
   *
   * The submit happens in the child site's request, so a config object the
   * test runner loaded earlier would answer with the pre-submit value.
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
