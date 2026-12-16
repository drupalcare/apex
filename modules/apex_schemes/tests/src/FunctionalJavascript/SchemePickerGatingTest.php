<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_schemes\FunctionalJavascript;

use Drupal\apex_schemes\Entity\ColorScheme;
use Drupal\Tests\apex\FunctionalJavascript\ApexThemeWebDriverTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * One picker, two gating effects: the rule form hides, theme settings disable.
 *
 * Picker.js reads which controls to gate, for which scheme kinds and how,
 * from data attributes SchemePicker writes from `#kind_gated_controls`,
 * `#gated_kinds` and `#gated_effect`. The rule form HIDES Page mode and
 * Region backgrounds for a custom or signature scheme; theme settings keeps
 * DISABLING them for a signature scheme, as before (owner rulings,
 * SCHEME-RULES-BRIEF.md step (b)). Each case also checks the way back: a
 * predefined scheme shows or enables them again, so a control that is simply
 * always hidden or always disabled fails.
 *
 * A courtesy only; the server decides what is stored (ColorSchemeRuleFormTest).
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_schemes')]
#[RunTestsInSeparateProcesses]
final class SchemePickerGatingTest extends ApexThemeWebDriverTestBase {

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex_schemes', 'block'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    // Admin pages render in Claro, the closest admin theme this checkout
    // ships to the sites' Gin, so the hidden selects are measured inside a
    // real admin theme's form markup rather than apex_theme's.
    $this->container->get('theme_installer')->install(['claro']);
    $this->config('system.theme')->set('admin', 'claro')->save();
    ColorScheme::create(['id' => 'harbor', 'label' => 'Harbor'])->save();
    $this->container->get('apex_schemes.registry')->clearCache();
  }

  /**
   * The rule form hides the two selects for custom and signature schemes.
   */
  public function testTheRuleFormHidesTheSelects(): void {
    $this->drupalLogin($this->drupalCreateUser([
      'administer color scheme rules',
      'create color scheme rules',
      'edit color scheme rules',
    ]));
    $this->drupalGet('admin/config/apex/color-scheme-rules/add');
    $this->expandAll();

    $predefined = $this->firstOfType('predefined');
    $signature = $this->firstOfType('signature');

    $this->choose('scheme_id', $predefined);
    $this->assertGated('scheme_mode', FALSE, FALSE);
    $this->assertGated('ground_set', FALSE, FALSE);

    $this->choose('scheme_id', $signature);
    $this->assertGated('scheme_mode', TRUE, FALSE);
    $this->assertGated('ground_set', TRUE, FALSE);

    $this->choose('scheme_id', $predefined);
    $this->assertGated('scheme_mode', FALSE, FALSE);

    $this->choose('scheme_id', 'harbor');
    $this->assertGated('scheme_mode', TRUE, FALSE);
    $this->assertGated('ground_set', TRUE, FALSE);
  }

  /**
   * Theme settings still disable the two selects, for a signature only.
   */
  public function testThemeSettingsDisableTheSelects(): void {
    $this->drupalLogin($this->drupalCreateUser(['administer themes']));
    $this->drupalGet('admin/appearance/settings/apex_theme');
    $this->expandAll();
    $this->showTabsHolding('schemes__mode');

    $predefined = $this->firstOfType('predefined');

    $this->choose('schemes__active', $this->firstOfType('signature'));
    $this->assertGated('schemes__mode', FALSE, TRUE);
    $this->assertGated('schemes__ground_set', FALSE, TRUE);

    $this->choose('schemes__active', $predefined);
    $this->assertGated('schemes__mode', FALSE, FALSE);

    // A custom scheme is not gated here: theme settings keeps today's note.
    $this->choose('schemes__active', 'harbor');
    $this->assertGated('schemes__mode', FALSE, FALSE);
  }

  /**
   * Opens every details element, so rows and selects can be seen.
   */
  private function expandAll(): void {
    $this->getSession()->executeScript(
      "document.querySelectorAll('details').forEach((d) => { d.open = true; });",
    );
  }

  /**
   * Shows the settings section and every vertical tab pane holding a select.
   *
   * Two things hide it, and opening details elements undoes neither. The
   * settings rail (js/admin/apex-admin-settings-nav.js) shows one top-level
   * [data-apex-section] at a time and css/admin/apex-admin-settings.css hides
   * the rest with display: none, so the section is chosen by clicking its
   * rail link, as a visitor does. Then core's vertical-tabs.js hides an
   * inactive pane until its tab is focused. Each pane gets its tab object as
   * jQuery data `verticalTab` (core/misc/vertical-tabs.js), so the panes are
   * focused from the outermost in, as a tab click does.
   *
   * @param string $name
   *   The select's name.
   */
  private function showTabsHolding(string $name): void {
    $found = $this->getSession()->evaluateScript(sprintf(
      "(() => { const s = document.querySelector('select[name=\"%s\"]'); if (!s) { return false; } let section = null; for (let el = s.closest('[data-apex-section]'); el; el = el.parentElement && el.parentElement.closest('[data-apex-section]')) { section = el; } const link = section ? document.querySelector('a.apex-nav__link[data-apex-target=\"' + section.dataset.apexSection + '\"]') : null; if (link) { link.click(); } const panes = []; for (let d = s.closest('details'); d; d = d.parentElement && d.parentElement.closest('details')) { panes.unshift(d); } panes.forEach((d) => { const tab = window.jQuery ? jQuery(d).data('verticalTab') : null; if (tab) { tab.focus(); } }); return true; })()",
      $name,
    ));
    self::assertTrue($found, $name . ' is not on the page.');
  }

  /**
   * Clicks the row of one scheme.
   *
   * @param string $name
   *   The radio group's name.
   * @param string $schemeId
   *   The scheme id.
   */
  private function choose(string $name, string $schemeId): void {
    // Clicked from script: the theme-settings section can sit in a collapsed
    // tab, and what is under test is the change handler, not layout.
    $found = $this->getSession()->evaluateScript(sprintf(
      "(() => { const input = document.querySelector('input[type=\"radio\"][name=\"%s\"][value=\"%s\"]'); if (!input) { return false; } input.closest('label').click(); return input.checked; })()",
      $name,
      $schemeId,
    ));
    self::assertTrue($found, sprintf('No row for %s in %s.', $schemeId, $name));
  }

  /**
   * Asserts whether a gated select is hidden and whether it is disabled.
   *
   * @param string $name
   *   The select's name.
   * @param bool $hidden
   *   Whether its form item must be hidden.
   * @param bool $disabled
   *   Whether the select must be disabled.
   */
  private function assertGated(string $name, bool $hidden, bool $disabled): void {
    $state = $this->getSession()->evaluateScript(sprintf(
      "(() => { const s = document.querySelector('select[name=\"%s\"]'); if (!s) { return null; } const item = s.closest('.js-form-item, .form-item'); return {hidden: !!(item && item.hidden), disabled: s.disabled, visible: s.offsetParent !== null}; })()",
      $name,
    ));
    self::assertIsArray($state, $name . ' is not on the page.');
    self::assertSame($hidden, $state['hidden'], $name . ': hidden');
    self::assertSame($disabled, $state['disabled'], $name . ': disabled');
    // What the user sees, not only the attribute: a hidden form item must
    // take the select out of the layout, and a merely disabled one must not.
    self::assertSame(!$hidden, $state['visible'], $name . ': visible');
    $select = $this->assertSession()->elementExists('css', sprintf('select[name="%s"]', $name));
    self::assertSame(!$hidden, $select->isVisible(), $name . ': visible to Mink');
  }

  /**
   * The id of the first scheme of a kind in the registry.
   *
   * @param string $type
   *   The scheme type.
   *
   * @return string
   *   The scheme id.
   */
  private function firstOfType(string $type): string {
    foreach ($this->container->get('apex_schemes.registry')->getAllSchemesByCategory() as $schemes) {
      foreach ($schemes as $id => $scheme) {
        if (($scheme['type'] ?? NULL) === $type) {
          return (string) $id;
        }
      }
    }
    self::fail('The registry has no ' . $type . ' scheme.');
  }

}
