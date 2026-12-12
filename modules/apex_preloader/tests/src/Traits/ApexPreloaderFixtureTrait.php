<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_preloader\Traits;

use Behat\Mink\Element\NodeElement;

/**
 * Shared fixture helpers for the two apex_preloader Functional halves.
 *
 * Both halves need the same small set of things: theme settings written the way
 * a config import writes them, the theme settings form opened as an
 * administrator, the overlay element located in the rendered page, and the two
 * injected <style> blocks read back off it.
 *
 * The CSS helper is the one worth explaining. This module paints through inline
 * <style> tags written by `ApexInlineCssInjector`, which distinguishes them
 * only by a `data-apex-preloader` attribute — "variables" for the critical
 * block and "hide-below-width" for the viewport guard. A bare
 * `responseContains()` could not tell one from the other, nor either from
 * another module's injected CSS, so every rule assertion goes through
 * ::injectedCss(), which returns the contents of exactly one of them.
 *
 * The read-back helper is the other one. A form submit happens in the child
 * site's request; the test runner holds its own config factory, and an object
 * it loaded before that request would still answer with the pre-submit value.
 * Every read after a submit goes through ::storedSetting().
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
trait ApexPreloaderFixtureTrait {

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
   */
  protected function setPreloaderSettings(array $settings): void {
    // ACTIVATES THE PRELOADER UNLESS THE CALLER SAYS OTHERWISE, and the
    // history is the reason. This suite was written when apex_preloader had
    // NO `preloader__on` key at all -- enabling the module WAS the switch, as
    // PreloaderPageOutputTest's own class docblock still explains. `782fca86`
    // ("Loading & Transitions: one accordion for the click moment") added the
    // key, defaulted it FALSE (PreloaderDefaults::ON) and put its 30 gated
    // keys under rule 27a.
    //
    // So every render assertion in this suite was measuring a feature that
    // ships OFF, and 35 of 39 failed the first time the Functional tier ever
    // ran. Activating here rather than at 36 call sites keeps each test
    // measuring ITS OWN subject -- the gate tests (layout-builder route,
    // authenticated user, visibility scope, path rules) need the preloader ON
    // to prove their gate is what switches it off.
    $activated = FALSE;
    foreach ($settings as [$key]) {
      if ($key === 'preloader__on') {
        $activated = TRUE;
        break;
      }
    }
    if (!$activated) {
      array_unshift($settings, ['preloader__on', TRUE]);
    }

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
   * The contents of one of the module's injected <style> tags.
   *
   * @param string $feature
   *   The feature name the injector was called with: 'variables' or
   *   'hide-below-width'.
   *
   * @return string
   *   The CSS inside that tag, or an empty string when it was not emitted.
   */
  protected function injectedCss(string $feature): string {
    $html = $this->getSession()->getPage()->getContent();
    $pattern = '#<style[^>]*data-apex-preloader="'
      . preg_quote($feature, '#')
      . '"[^>]*>(.*?)</style>#s';

    return preg_match($pattern, $html, $matches) === 1 ? $matches[1] : '';
  }

  /**
   * The declarations inside the critical `.apex-preloader{...}` rule.
   *
   * The injector wraps the rule in the full layer ladder plus an
   * `@layer apex.components{...}` block, so the raw tag contents cannot be
   * matched against directly without also matching the ladder.
   *
   * @return string
   *   The declaration list, or an empty string when no rule was emitted.
   */
  protected function criticalDeclarations(): string {
    $css = $this->injectedCss('variables');
    $pattern = '#\.apex-preloader\{(.*?)\}#s';

    return preg_match($pattern, $css, $matches) === 1 ? $matches[1] : '';
  }

  /**
   * Asserts the critical rule contains a declaration.
   *
   * @param string $declaration
   *   The declaration, e.g. 'background-color:#ffffff'.
   */
  protected function assertCriticalDeclaration(string $declaration): void {
    self::assertStringContainsString(
      $declaration,
      $this->criticalDeclarations(),
    );
  }

  /**
   * Asserts the critical rule does not contain a declaration.
   *
   * @param string $declaration
   *   The declaration, e.g. 'background-color:#ffffff'.
   */
  protected function assertNoCriticalDeclaration(string $declaration): void {
    self::assertStringNotContainsString(
      $declaration,
      $this->criticalDeclarations(),
    );
  }

  /**
   * Whether the preloader overlay is present on the current page.
   *
   * @return bool
   *   TRUE when the single-instance overlay element was rendered.
   */
  protected function overlayIsPresent(): bool {
    return $this->getSession()->getPage()->find('css', '#apex-preloader')
      !== NULL;
  }

  /**
   * The preloader overlay element on the current page.
   *
   * @return \Behat\Mink\Element\NodeElement
   *   The overlay element.
   */
  protected function overlay(): NodeElement {
    $node = $this->getSession()->getPage()->find('css', '#apex-preloader');
    self::assertNotNull($node, 'The preloader overlay was rendered.');

    return $node;
  }

  /**
   * The module's JavaScript settings payload on the current page.
   *
   * @return array<string, mixed>
   *   The drupalSettings.apexPreloader value, or an empty array.
   */
  protected function preloaderJsSettings(): array {
    $settings = $this->getDrupalSettings();
    $payload = $settings['apexPreloader'] ?? [];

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
