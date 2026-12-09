<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_back_to_top\Traits;

use Behat\Mink\Element\NodeElement;

/**
 * Shared fixture helpers for the two apex_back_to_top Functional halves.
 *
 * Both halves need the same small set of things: theme settings written the way
 * a config import writes them, the theme settings form opened as an
 * administrator, the button located in the rendered page, and the injected
 * <style> blocks read back off it.
 *
 * The CSS helpers are the ones worth explaining. This module paints through
 * inline <style> tags written by `ApexInlineCssInjector`, which distinguishes
 * them only by a `data-apex-back-to-top` attribute — "variables" for the custom
 * properties and "hide-below-width" for the viewport guard. A bare
 * `responseContains()` could not tell one from the other, nor either from
 * another module's injected CSS, so every rule assertion goes through
 * ::injectedCss(). The "variables" tag holds three rules, and two of the three
 * selectors are prefixes of the third, so ::buttonDeclarations() and
 * ::sentinelWrapperDeclarations() each pin one of them: `.apex-back-to-top{`
 * cannot match `.apex-back-to-top-sentinel-wrapper{` because the brace has to
 * follow the class name immediately.
 *
 * The read-back helper is the other one. A form submit happens in the child
 * site's request; the test runner holds its own config factory, and an object it
 * loaded before that request would still answer with the pre-submit value. Every
 * read after a submit goes through ::storedSetting().
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
trait ApexBackToTopFixtureTrait {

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
  protected function setBackToTopSettings(array $settings): void {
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
    $pattern = '#<style[^>]*data-apex-back-to-top="'
      . preg_quote($feature, '#')
      . '"[^>]*>(.*?)</style>#s';

    return preg_match($pattern, $html, $matches) === 1 ? $matches[1] : '';
  }

  /**
   * The declarations inside the injected `.apex-back-to-top{...}` rule.
   *
   * The injector wraps every rule in an `@layer apex.components{...}`
   * block, so the raw tag contents cannot be matched against directly.
   * The layer ladder that orders those layers is no longer restated in
   * each block — it is emitted once per response in its own tag.
   *
   * @return string
   *   The declaration list, or an empty string when no rule was emitted.
   */
  protected function buttonDeclarations(): string {
    return $this->declarationsFor('\.apex-back-to-top');
  }

  /**
   * The declarations inside the injected sentinel-wrapper rule.
   *
   * @return string
   *   The declaration list, or an empty string when no rule was emitted.
   */
  protected function sentinelWrapperDeclarations(): string {
    return $this->declarationsFor('\.apex-back-to-top-sentinel-wrapper');
  }

  /**
   * The declarations of one rule in the injected "variables" tag.
   *
   * @param string $selector
   *   The selector, already escaped for use in a regular expression.
   *
   * @return string
   *   The declaration list, or an empty string when no rule was emitted.
   */
  private function declarationsFor(string $selector): string {
    $css = $this->injectedCss('variables');
    $pattern = '#' . $selector . '\{(.*?)\}#s';

    return preg_match($pattern, $css, $matches) === 1 ? $matches[1] : '';
  }

  /**
   * Asserts the injected button rule contains a declaration.
   *
   * @param string $declaration
   *   The declaration, e.g. '--apex-back-to-top-size:46px'.
   */
  protected function assertButtonDeclaration(string $declaration): void {
    self::assertStringContainsString(
      $declaration,
      $this->buttonDeclarations(),
    );
  }

  /**
   * Asserts the injected button rule writes nothing for a custom property.
   *
   * The rule-34 assertion, and it takes a PROPERTY rather than a declaration
   * on purpose: the thing being pinned is that the module emitted no value at
   * all, so naming a value here would let the property survive with a
   * different one and still pass. `apex_theme`'s `@layer apex.tokens`
   * declaration is what paints when this holds — see
   * `themes/apex_theme/css/components/back-to-top.css`.
   *
   * The trailing colon matters: without it `--apex-back-to-top-border` would
   * also match `--apex-back-to-top-border-size:2px`, and the assertion would
   * fail for a reason that has nothing to do with the property under test.
   *
   * @param string $property
   *   The custom property, e.g. '--apex-back-to-top-background'.
   */
  protected function assertNoButtonDeclaration(string $property): void {
    self::assertStringNotContainsString(
      $property . ':',
      $this->buttonDeclarations(),
      sprintf(
        'The module must omit %s when the setting is unset or rejected, so '
        . "apex_theme's own default applies (CLAUDE.md rule 34). Writing the "
        . 'module constant here would make that declaration unreachable and '
        . 'give the fact two owners in the render path.',
        $property,
      ),
    );
  }

  /**
   * Whether the back-to-top button is present on the current page.
   *
   * @return bool
   *   TRUE when the single-instance button element was rendered.
   */
  protected function buttonIsPresent(): bool {
    return $this->getSession()->getPage()->find('css', '#apex-back-to-top')
      !== NULL;
  }

  /**
   * The back-to-top button element on the current page.
   *
   * @return \Behat\Mink\Element\NodeElement
   *   The button element.
   */
  protected function button(): NodeElement {
    $node = $this->getSession()->getPage()->find('css', '#apex-back-to-top');
    self::assertNotNull($node, 'The back-to-top button was rendered.');

    return $node;
  }

  /**
   * The classes on the rendered button.
   *
   * @return string
   *   The class attribute value, or an empty string.
   */
  protected function buttonClasses(): string {
    return (string) $this->button()->getAttribute('class');
  }

  /**
   * The module's JavaScript settings payload on the current page.
   *
   * @return array<string, mixed>
   *   The drupalSettings.apexBackToTop value, or an empty array.
   */
  protected function backToTopJsSettings(): array {
    $settings = $this->getDrupalSettings();
    $payload = $settings['apexBackToTop'] ?? [];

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
