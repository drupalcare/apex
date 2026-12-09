<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_share\Functional;

use Drupal\apex_share\ApexShareDefaults;
use Drupal\Tests\apex\Functional\ApexThemeBrowserTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Rule 27a for apex_share, proven over a real HTTP POST.
 *
 * ThemeSettingsResetTest (Unit) already asserts what
 * ThemeSettingsSubscriber::resetGatedSettingsSubmit() does to a FormState. It
 * cannot assert the three things that make the handler necessary, because all
 * three only exist once a browser is involved:
 *
 *   1. '#states' is client-side only, so the gated field is still in the DOM
 *      and still POSTs its value alongside an unchecked toggle. That is the
 *      whole premise of the rule; a Unit test constructs the submission by
 *      hand and therefore assumes it.
 *   2. The handler is array_unshift()ed onto '#submit', so it must run before
 *      core's theme-settings save — the thing that actually writes
 *      apex_theme.settings. Ordering is invisible to a Unit test.
 *   3. Two more handlers run after the save
 *      (apex_theme_settings_remove_disabled_module_settings_submit,
 *      ..._reset_disabled_features_submit); the value has to survive them.
 *
 * apex_share has exactly one gating toggle — share__float_breakpoint_on over
 * share__float_breakpoint_value — and ApexShareDefaults::gatedSettings()
 * documents at length why the other checkboxes and the three select-driven
 * '#states' gates are deliberately not toggles. Both methods key off that map
 * rather than restating the pair, so a toggle added there is covered here.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_share')]
#[RunTestsInSeparateProcesses]
final class ShareThemeSettingsResetTest extends ApexThemeBrowserTestBase {

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex_share'];

  /**
   * The theme settings form path for the installed APEX theme.
   */
  private const SETTINGS_PATH = 'admin/appearance/settings/apex_theme';

  /**
   * A stored breakpoint that is nothing like the default.
   */
  private const DIRTY_BREAKPOINT = 1200;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->drupalLogin($this->drupalCreateUser(['administer themes']));
  }

  /**
   * The gated value is kept while the toggle is on and restored when it is off.
   *
   * Both directions in one method on purpose: a site install per assertion is
   * the dominant cost here, and the two halves are the same story — the value
   * has to be honored before it can meaningfully be taken back.
   */
  public function testToggleOffRestoresTheGatedDefaultOverAPost(): void {
    $assert = $this->assertSession();

    $this->drupalGet(self::SETTINGS_PATH);
    $assert->statusCodeEquals(200);

    // Toggle on: the submitted value is stored verbatim.
    $this->submitForm([
      'share__position' => 'float_left',
      'share__float_breakpoint_on' => TRUE,
      'share__float_breakpoint_value' => (string) self::DIRTY_BREAKPOINT,
    ], 'Save configuration');
    $assert->statusCodeEquals(200);
    $this->assertSame(
      self::DIRTY_BREAKPOINT,
      $this->storedSetting('share__float_breakpoint_value'),
      'The breakpoint was not stored while its toggle was on.',
    );

    // Toggle off, leaving the gated field at the value it just stored — which
    // is what a real browser posts, because '#states' only hides it.
    $this->submitForm([
      'share__float_breakpoint_on' => FALSE,
    ], 'Save configuration');
    $assert->statusCodeEquals(200);

    foreach (ApexShareDefaults::gatedSettings() as $toggle => $gated) {
      $this->assertFalse(
        $this->storedSetting($toggle),
        sprintf('%s did not store as off.', $toggle),
      );
      foreach ($gated as $setting => $default) {
        if (!is_string($setting)) {
          continue;
        }
        // INVERTED 2026-10-11 (Plan A, B4 G2): the reset writes the default
        // and the default dropper then keeps it out of config, so the key is
        // absent rather than stored as the default. Asserted on the raw data:
        // get() returns NULL for a key stored as NULL too. The schema default
        // it now reads as is pinned by ApexShareDefaultsDriftTest.
        $this->assertArrayNotHasKey(
          $setting,
          $this->config('apex_theme.settings')->getRawData(),
          sprintf('%s was not restored to %s when %s went off.', $setting, var_export($default, TRUE), $toggle),
        );
      }
    }
  }

  /**
   * Each gated field is present in the POST, and its '#states' names it right.
   *
   * The first half is the rule's premise: the field the toggle gates is in the
   * DOM, enabled, and carries a value — it is hidden by JavaScript, not
   * omitted, so unchecking the box without the reset handler would store it.
   *
   * The second half is a defect class this suite has already met once: in
   * apex_menu_badge (board item 1.14) three '#states' selectors named
   * `apex_menu_badge_settings[auto_badges][...]` while the rendered input was
   * `auto_badges[...]`, so the toggle hid nothing. A selector naming an input
   * that does not exist is silent — nothing errors, the field simply never
   * hides — so it is only findable by reading the emitted
   * `data-drupal-states` back against the real input names, which is what this
   * does for every apex_share field that has any.
   */
  public function testGatedFieldsPostAndTheirStatesNameRealInputs(): void {
    $this->drupalGet(self::SETTINGS_PATH);
    $page = $this->getSession()->getPage();

    foreach (ApexShareDefaults::gatedSettings() as $gated) {
      foreach (array_keys($gated) as $setting) {
        $input = $page->findField($setting);
        $this->assertNotNull(
          $input,
          sprintf('%s is not in the DOM, so it cannot post.', $setting),
        );
        $this->assertNull(
          $input->getAttribute('disabled'),
          sprintf('%s is disabled, so it would not post.', $setting),
        );
      }
    }

    $checked = 0;
    foreach ($page->findAll('css', '[data-drupal-states]') as $element) {
      $states = (string) $element->getAttribute('data-drupal-states');
      if (!str_contains($states, 'share__')) {
        continue;
      }
      // The attribute holds JSON. Drupal's Json::encode() sets
      // JSON_HEX_QUOT, so the quotes wrapping the field name arrive as the
      // six characters backslash-u-0-0-2-2; a plain encoder would emit
      // backslash-quote instead. Both are matched, because a regex that
      // silently stopped matching would turn this whole check into a no-op —
      // which is what the count assertion below exists to catch.
      preg_match_all(
        '/:input\[name=(?:\\\\"|\\\\u0022)([^\\\\]+)(?:\\\\"|\\\\u0022)\]/',
        $states,
        $m,
      );
      foreach ($m[1] as $name) {
        $this->assertNotNull(
          $page->findField($name),
          sprintf(
            "A '#states' selector names %s, which is not a field on this "
            . 'form, so the condition can never fire.',
            $name,
          ),
        );
        $checked++;
      }
    }
    $this->assertGreaterThan(
      0,
      $checked,
      "No apex_share '#states' selectors were found to check.",
    );
  }

  /**
   * The custom color is the shared APEX color field.
   *
   * It was hand-built with its own pattern, picker wrapper and validator, and
   * a separate call applied the schema bound. It now comes from
   * `apex.form.color_field_builder`, which derives the 7 from the schema's
   * `Length` and keeps this module's placeholder and `data-module`.
   */
  public function testTheCustomColorIsTheSharedColorField(): void {
    $this->drupalGet(self::SETTINGS_PATH);
    $field = $this->assertSession()->fieldExists('share__custom_color');
    $this->assertStringContainsString(
      'apex-color-input',
      (string) $field->getAttribute('class'),
    );
    $this->assertSame('^#[a-fA-F0-9]{6}$', $field->getAttribute('pattern'));
    $this->assertSame('7', $field->getAttribute('maxlength'));
    $this->assertSame('apex_share', $field->getAttribute('data-module'));
    $this->assertSame('Use brand colors', $field->getAttribute('placeholder'));
  }

  /**
   * Reads a stored theme setting back from the saved config object.
   *
   * @param string $key
   *   The theme-settings key.
   *
   * @return mixed
   *   The stored value, or NULL when the key is unset.
   */
  private function storedSetting(string $key): mixed {
    // Re-read rather than reuse: the form save happened in the request the
    // browser made, not in this process.
    return $this->config('apex_theme.settings')->get($key);
  }

}
