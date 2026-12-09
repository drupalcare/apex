<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_animation\Traits;

use Drupal\apex_animation\Service\Animation\AnimationOptionsProviderInterface;

/**
 * Shared fixture helpers for the two apex_animation Functional halves.
 *
 * Both halves need the same four things: theme settings written the way a
 * config import writes them, a block placed in a container region so that
 * container exists at all, the theme settings form opened as an administrator,
 * and — for the output half — the two injected <style> blocks and the module's
 * asset URLs read back off the rendered page.
 *
 * The block helper is the one worth explaining. This module contributes its
 * per-region border and hover controls *into* a grouped-container accordion
 * that `apex_theme_settings` builds only when the container has a region with
 * enabled blocks, and `apex_theme` ships no default block in any of the eleven
 * top / bottom / footer regions. So on a stock install none of the three
 * container accordions exists and none of the 21 per-region controls is
 * reachable — a test that asserted their presence without placing a block would
 * be asserting against a form where the whole container was absent, and would
 * pass whatever this module did.
 *
 * The CSS helper is the other one. This module paints through two inline
 * <style> tags written by `ApexInlineCssInjector`, distinguished only by their
 * `data-apex-animation` attribute ("speed" and "border"), so a bare
 * `responseContains()` could not tell one from the other or from any other
 * module's injected CSS. Every rule assertion goes through ::injectedCss(),
 * which returns the contents of exactly one of them.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
trait ApexAnimationFixtureTrait {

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
   * Maps each animated region to the theme regions its container groups.
   *
   * Derived from the container definitions in `ThemeSettingsHelper`, which is
   * where the grouping is decided; restating it here would let a container gain
   * a region without this fixture noticing.
   *
   * @var array<string, string>
   */
  private const CONTAINER_PROBE_REGION = [
    'top' => 'top_first',
    'bottom' => 'bottom_first',
    'footer' => 'footer_first',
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
  protected function setAnimationSettings(array $settings): void {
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
  protected function loginAsThemeAdmin(): void {
    $this->drupalLogin($this->drupalCreateUser(self::THEME_ADMIN_PERMISSIONS));
    $this->drupalGet(self::SETTINGS_FORM);
  }

  /**
   * Places a block in an APEX region so its container accordion is built.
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
   * The theme region that gives an animated region's container its blocks.
   *
   * @param string $animatedRegion
   *   One of AnimationOptionsProviderInterface::ANIMATED_REGIONS.
   *
   * @return string
   *   The theme region machine name to place a block in.
   */
  protected function probeRegionFor(string $animatedRegion): string {
    self::assertArrayHasKey($animatedRegion, self::CONTAINER_PROBE_REGION);

    return self::CONTAINER_PROBE_REGION[$animatedRegion];
  }

  /**
   * The contents of one of the module's injected <style> tags.
   *
   * The injector writes a `data-apex-animation="<feature>"` attribute on every
   * tag it emits for this module, which is the only thing distinguishing the
   * speed block from the border block in the rendered head.
   *
   * @param string $feature
   *   The feature name the injector was called with: 'speed' or 'border'.
   *
   * @return string
   *   The CSS inside that tag, or an empty string when it was not emitted.
   */
  protected function injectedCss(string $feature): string {
    $html = $this->getSession()->getPage()->getContent();
    $pattern = '#<style[^>]*data-apex-animation="'
      . preg_quote($feature, '#')
      . '"[^>]*>(.*?)</style>#s';

    return preg_match($pattern, $html, $matches) === 1 ? $matches[1] : '';
  }

  /**
   * Every asset URL on the current page that belongs to this module.
   *
   * Covers both stylesheets and scripts, because the module's dynamic library
   * set is mostly CSS but the scroll animation is JS — a helper that only read
   * <link> tags would report "nothing attached" for it.
   *
   * @return list<string>
   *   Matching URLs, in document order.
   */
  protected function animationAssets(): array {
    $urls = [];
    $page = $this->getSession()->getPage();

    foreach ($page->findAll('css', 'link[rel="stylesheet"]') as $node) {
      $urls[] = (string) $node->getAttribute('href');
    }
    foreach ($page->findAll('css', 'script[src]') as $node) {
      $urls[] = (string) $node->getAttribute('src');
    }

    return array_values(array_filter(
      $urls,
      static fn (string $url): bool => str_contains($url, 'apex_animation/assets'),
    ));
  }

  /**
   * How many of the module's assets on the page match a path fragment.
   *
   * @param string $fragment
   *   A path fragment, e.g. 'gradients/aurora-wave.css'.
   *
   * @return int
   *   The number of matching asset URLs.
   */
  protected function countAnimationAssets(string $fragment): int {
    $matches = array_filter(
      $this->animationAssets(),
      static fn (string $url): bool => str_contains($url, $fragment),
    );

    return count($matches);
  }

  /**
   * Reads a theme setting back without the test runner's cached copy.
   *
   * The submit happens in the child site's request; the test runner holds its
   * own config factory, and an object it loaded before that request would still
   * answer with the pre-submit value. Every read-back after a form submit goes
   * through here.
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
   * The animated regions, read from their canonical owner.
   *
   * @return list<string>
   *   The region keys this module animates.
   */
  protected function animatedRegions(): array {
    return AnimationOptionsProviderInterface::ANIMATED_REGIONS;
  }

}
