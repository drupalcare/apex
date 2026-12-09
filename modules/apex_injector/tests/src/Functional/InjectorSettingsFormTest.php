<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_injector\Functional;

use Drupal\Component\Serialization\Yaml;
use Drupal\apex_injector\Service\Injector\InjectorOptionsProviderInterface;
use Drupal\Tests\apex\Functional\ApexThemeBrowserTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The admin half of apex_injector: the permission gate and the file round trip.
 *
 * This module is the sharpest trust boundary in the tree: an administrator
 * pastes CSS and JavaScript that runs on every page for every visitor. These
 * claims are reachable only by building and posting the real form:
 *
 *   1. The Code Injection accordion hangs off one `#access` check for a
 *      dedicated restrict-access permission, and `submitForm()` repeats the
 *      check as defense in depth. `#access` is enforced by the form builder,
 *      so neither is observable from a Unit test.
 *   2. Injected code lives in files and never in config. The submit handler
 *      runs before core's save, removes the three code values from the form
 *      state for every account, and clears the six keys an earlier save may
 *      have stored.
 *   3. Unchecking a toggle deletes the file. `#states` is client-side, so the
 *      textarea still POSTs its content on the save that turns the feature
 *      off; skipping the write would leave live code under an "off" checkbox.
 *   4. The sanitizer is the only thing between a paste and a <style> tag
 *      rendered through Markup::create(); its guarantee is a property of what
 *      lands on disk.
 *
 * The enable flags are stored in apex_theme.settings, and the merged schema
 * exists for that config object alone. Generated files have stable names
 * (`dynamic.css`, `dynamic.js`); cache busting is core's asset query string.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_injector')]
#[RunTestsInSeparateProcesses]
final class InjectorSettingsFormTest extends ApexThemeBrowserTestBase {

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex_injector'];

  /**
   * The APEX theme's settings form — the module's whole admin surface.
   */
  private const APEX_SETTINGS_PATH = 'admin/appearance/settings/apex_theme';

  /**
   * A core theme's settings form, which apex_injector must leave alone.
   */
  private const CORE_SETTINGS_PATH = 'admin/appearance/settings/stark';

  /**
   * The dedicated restrict-access permission the whole section hangs on.
   */
  private const PERMISSION = 'administer apex code injection';

  /**
   * The three enable toggles, in tab order.
   */
  private const TOGGLES = [
    InjectorOptionsProviderInterface::SETTING_CSS_INLINE_ON,
    InjectorOptionsProviderInterface::SETTING_CSS_DYNAMIC_ON,
    InjectorOptionsProviderInterface::SETTING_JS_DYNAMIC_ON,
  ];

  /**
   * The three content textareas, in the same tab order.
   */
  private const TEXTAREAS = [
    'css_inline_content',
    'css_dynamic_content',
    'js_dynamic_content',
  ];

  /**
   * The section is built only for an APEX theme and only for the permission.
   *
   * Three directions in one method (a site install per assertion is costly),
   * all one claim about one `#access` line. The silent regression is the
   * negative one: `#access => TRUE` renders a working code-injection form to
   * every user who can administer themes, which is exactly the account the
   * gate has to hold against.
   */
  public function testTheSectionIsGatedByItsOwnPermission(): void {
    $assert = $this->assertSession();

    // A themes administrator without the injection permission.
    $this->drupalLogin($this->drupalCreateUser(['administer themes']));
    $this->drupalGet(self::APEX_SETTINGS_PATH);
    $assert->statusCodeEquals(200);
    $assert->pageTextNotContains('Code Injection');
    foreach (self::TOGGLES as $toggle) {
      $assert->fieldNotExists($toggle);
    }
    foreach (self::TEXTAREAS as $textarea) {
      $assert->fieldNotExists($textarea);
    }

    // The same account, once granted the injection permission.
    $this->drupalLogin($this->drupalCreateUser([
      'administer themes',
      self::PERMISSION,
    ]));
    $this->drupalGet(self::APEX_SETTINGS_PATH);
    $assert->statusCodeEquals(200);
    $assert->pageTextContains('Code Injection');
    $assert->pageTextContains('CSS Injector');
    $assert->pageTextContains('CSS Dynamic');
    $assert->pageTextContains('JavaScript Dynamic');
    foreach (self::TOGGLES as $toggle) {
      $assert->fieldExists($toggle);
    }
    foreach (self::TEXTAREAS as $textarea) {
      $assert->fieldExists($textarea);
    }

    // The risk notice is the only place an administrator is told what
    // granting this permission means.
    $assert->pageTextContains('runs on every page for every visitor');

    // A core theme's settings form never grows any of it.
    $this->drupalGet(self::CORE_SETTINGS_PATH);
    $assert->statusCodeEquals(200);
    $assert->pageTextNotContains('Code Injection');
    $assert->fieldNotExists(self::TOGGLES[0]);
  }

  /**
   * A themes admin without the permission cannot erase injected code.
   *
   * The three textareas are `#access`-hidden for this account, so the form
   * builder fills them from `#default_value` (the file contents) and the
   * toggles from the stored flags. On this consistent page a guard-less
   * handler rewrites the same bytes, so this test stays green with the
   * permission check removed (measured 2026-10-10, QA).
   * ::testALesserAdminSaveCannotActOnADriftedToggle() is the one that goes
   * red without the guard.
   */
  public function testALesserAdminSavingTheFormCannotEraseInjectedCode(): void {
    $this->drupalLogin($this->drupalCreateUser([
      'administer themes',
      self::PERMISSION,
    ]));
    $this->drupalGet(self::APEX_SETTINGS_PATH);
    $this->submitForm($this->allThreeEnabled(), 'Save configuration');

    $contents = $this->storedContents();
    $this->assertNotSame('', $contents[0], 'Nothing was stored to protect.');
    $this->assertTrue($this->injectedFileExists(
      $this->themeUri('inline.css'),
    ));

    // A different administrator, without the injection permission, saves the
    // page for an unrelated reason.
    $this->drupalLogin($this->drupalCreateUser(['administer themes']));
    $this->drupalGet(self::APEX_SETTINGS_PATH);
    $this->submitForm([], 'Save configuration');
    $this->assertSession()->statusCodeEquals(200);

    $this->assertSame(
      $contents,
      $this->storedContents(),
      'A save by an account without the permission changed the code.',
    );
    foreach ($this->allFileUris() as $uri) {
      $this->assertTrue(
        $this->injectedFileExists($uri),
        sprintf('%s was deleted by an account that cannot edit it.', $uri),
      );
    }
  }

  /**
   * A themes admin without the permission cannot copy injected code to config.
   *
   * SECURITY. The textareas are `#access`-hidden for this account, so the
   * form builder fills their values from `#default_value`, which is the file
   * on disk. Core's theme-settings submit then saves every value into
   * `apex_theme.settings` (ThemeSettingsForm.php:533), and from there the
   * code reaches every config export this account can produce. The cleanup
   * must therefore run before core's save and for every account, while the
   * file write stays behind the permission.
   *
   * The code is planted through the real form by an account that holds the
   * permission, so the file exists with known content; the control asserts
   * that save left config clean, so the leak below is the lesser save's.
   *
   * Stale copies an earlier, leaking save stored are planted first: the
   * permitted save must clear them. The handler clears them without its own
   * save(), relying on core saving the same config object, so this is the
   * assertion that proves that reliance holds.
   */
  public function testALesserAdminSaveCopiesNoInjectedCodeIntoConfig(): void {
    $this->plantStaleSettings([
      'css_dynamic_content' => '.apex-dynamic-stale{}',
      'injector__css_dynamic' => '.apex-dynamic-stale{}',
    ]);

    $this->drupalLogin($this->drupalCreateUser([
      'administer themes',
      self::PERMISSION,
    ]));
    $this->drupalGet(self::APEX_SETTINGS_PATH);
    $this->submitForm($this->allThreeEnabled(), 'Save configuration');
    $this->assertSession()->statusCodeEquals(200);

    $planted = $this->storedContents();
    $this->assertSame(
      [
        '.apex-inline{color: red}',
        '.apex-dynamic{color: blue}',
        'window.apexTest = 1;',
      ],
      $planted,
      'The permitted save did not write the three files to protect.',
    );
    // Control: the permitted save itself left no code in config, and cleared
    // the stale copies.
    $this->assertNoInjectedCodeInConfig();
    $this->assertNull(
      $this->config('apex_theme.settings')->get('injector__css_dynamic'),
      'A legacy code key survived the permitted save.',
    );

    // Stale copies planted again: clearing them writes no code, so the lesser
    // save must clear them too, not only a permitted one.
    $this->plantStaleSettings([
      'css_inline_content' => '.apex-inline-stale{}',
      'injector__js_dynamic' => 'window.apexStale = 1;',
    ]);

    // A themes administrator without the permission saves the page untouched.
    $this->drupalLogin($this->drupalCreateUser(['administer themes']));
    $this->drupalGet(self::APEX_SETTINGS_PATH);
    $this->submitForm([], 'Save configuration');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()
      ->pageTextContains('The configuration options have been saved.');

    $this->container->get('config.factory')->reset('apex_theme.settings');
    $this->assertNull(
      $this->config('apex_theme.settings')->get('injector__js_dynamic'),
      'A legacy code key survived the lesser save.',
    );
    $this->assertNoInjectedCodeInConfig();
    $this->assertSame(
      $planted,
      $this->storedContents(),
      'A save by an account without the permission changed the code.',
    );
  }

  /**
   * Plants retired, schema-less keys the way an old leaking save left them.
   *
   * Written through config.storage, not Config::save(): the schema checker
   * subscribes to the save event only, and stale keys correctly have no schema.
   *
   * @param array<string, string> $stale
   *   Retired keys and their stale values.
   */
  private function plantStaleSettings(array $stale): void {
    $storage = $this->container->get('config.storage');
    $data = $storage->read('apex_theme.settings');
    $storage->write('apex_theme.settings', $stale + (is_array($data) ? $data : []));
    $this->container->get('config.factory')->reset('apex_theme.settings');
  }

  /**
   * Asserts no transport key and no byte of the planted code is in config.
   */
  private function assertNoInjectedCodeInConfig(): void {
    $this->container->get('config.factory')->reset('apex_theme.settings');
    $stored = $this->config('apex_theme.settings');
    foreach (self::TEXTAREAS as $textarea) {
      $this->assertNull(
        $stored->get($textarea),
        sprintf('The %s textarea was saved into theme config.', $textarea),
      );
    }

    $raw = serialize($stored->getRawData());
    foreach (['apex-inline', 'apex-dynamic', 'apexTest'] as $needle) {
      $this->assertStringNotContainsString(
        $needle,
        $raw,
        sprintf('Injected code (%s) reached apex_theme.settings.', $needle),
      );
    }
  }

  /**
   * A lesser save leaves a file alone even when its toggle reads "off".
   *
   * The textareas and toggles are `#access`-hidden for an account without
   * the permission, so the form builder fills them from `#default_value`:
   * the file contents and the stored flags. On an ordinary page those agree,
   * a guard-less handler rewrites the same bytes, and nothing observable
   * changes. They disagree after a config import that switched a flag off
   * while the file stayed on disk. Without `submitForm()`'s permission
   * check, that lesser save takes the delete branch for the "off" toggle;
   * with it, an account that cannot edit the code cannot remove it either.
   *
   * This is the Functional red-proof of the guard: removing the early return
   * keeps every other test in this class green.
   */
  public function testALesserAdminSaveCannotActOnADriftedToggle(): void {
    $this->drupalLogin($this->drupalCreateUser([
      'administer themes',
      self::PERMISSION,
    ]));
    $this->drupalGet(self::APEX_SETTINGS_PATH);
    $this->submitForm($this->allThreeEnabled(), 'Save configuration');
    $planted = $this->storedContents();
    $this->assertSame('.apex-inline{color: red}', $planted[0]);

    // The flag goes off outside the form, as a config import would do.
    $this->config('apex_theme.settings')
      ->set(self::TOGGLES[0], FALSE)
      ->save();

    $this->drupalLogin($this->drupalCreateUser(['administer themes']));
    $this->drupalGet(self::APEX_SETTINGS_PATH);
    $this->submitForm([], 'Save configuration');
    $this->assertSession()
      ->pageTextContains('The configuration options have been saved.');

    $this->assertSame(
      $planted,
      $this->storedContents(),
      'An account without the permission deleted or rewrote injected code.',
    );
  }

  /**
   * An enabled toggle saved with an empty textarea deletes its file.
   *
   * "Enabled, no content" is the delete branch of processFileContent(), not
   * a write of an empty file; whitespace-only content is trimmed to the same
   * thing. The empty value is transport too, so it must not reach config.
   */
  public function testAnEnabledToggleWithAnEmptyTextareaDeletesItsFile(): void {
    $this->drupalLogin($this->drupalCreateUser([
      'administer themes',
      self::PERMISSION,
    ]));
    $this->drupalGet(self::APEX_SETTINGS_PATH);
    $this->submitForm($this->allThreeEnabled(), 'Save configuration');
    foreach ($this->allFileUris() as $uri) {
      $this->assertTrue($this->injectedFileExists($uri), $uri . ' was never written.');
    }

    $this->drupalGet(self::APEX_SETTINGS_PATH);
    $this->submitForm([
      self::TOGGLES[0] => TRUE,
      self::TOGGLES[1] => TRUE,
      self::TOGGLES[2] => TRUE,
      'css_inline_content' => '',
      'css_dynamic_content' => "  \n\t ",
      'js_dynamic_content' => '',
    ], 'Save configuration');
    $this->assertSession()->statusCodeEquals(200);

    foreach ($this->allFileUris() as $uri) {
      $this->assertFalse(
        $this->injectedFileExists($uri),
        sprintf('%s survived a save with an empty textarea.', $uri),
      );
    }
    $this->assertNoInjectedCodeInConfig();
    $stored = $this->config('apex_theme.settings');
    foreach (self::TEXTAREAS as $textarea) {
      $this->assertArrayNotHasKey(
        $textarea,
        $stored->getRawData(),
        sprintf('The empty %s value was stored as a config key.', $textarea),
      );
    }
  }

  /**
   * A lesser save of a second APEX theme copies none of its code to config.
   *
   * The leak is per theme: `apex_corporate` has its own files and its own
   * `apex_corporate.settings`, and the same core save writes every value
   * into that object. Covering only `apex_theme` would miss a fix keyed to
   * one theme name.
   */
  public function testALesserAdminSaveOfASecondThemeCopiesNoCode(): void {
    $this->container->get('theme_installer')->install(['apex_corporate']);

    $this->drupalLogin($this->drupalCreateUser([
      'administer themes',
      self::PERMISSION,
    ]));
    $this->drupalGet('admin/appearance/settings/apex_corporate');
    $this->submitForm($this->allThreeEnabled(), 'Save configuration');
    $planted = $this->storedContents('apex_corporate');
    $this->assertSame('.apex-inline{color: red}', $planted[0]);

    $this->drupalLogin($this->drupalCreateUser(['administer themes']));
    $this->drupalGet('admin/appearance/settings/apex_corporate');
    $this->submitForm([], 'Save configuration');
    $this->assertSession()
      ->pageTextContains('The configuration options have been saved.');

    $this->container->get('config.factory')->reset('apex_corporate.settings');
    $raw = $this->config('apex_corporate.settings')->getRawData();
    // Positive control: the save did reach this config object.
    $this->assertArrayHasKey(self::TOGGLES[0], $raw);
    foreach (self::TEXTAREAS as $textarea) {
      $this->assertArrayNotHasKey(
        $textarea,
        $raw,
        sprintf('The %s textarea was saved into apex_corporate.settings.', $textarea),
      );
    }
    $serialized = serialize($raw);
    foreach (['apex-inline', 'apex-dynamic', 'apexTest'] as $needle) {
      $this->assertStringNotContainsString($needle, $serialized);
    }
    $this->assertSame($planted, $this->storedContents('apex_corporate'));
  }

  /**
   * Saving a second theme's Code Injection tab does not overwrite the first.
   *
   * `apex_corporate` is a real `apex_theme` sub-theme, so `isApexBasedTheme()`
   * builds the same Code Injection accordion for it at the same core route.
   * Files live in a per-theme directory; at one shared path, saving
   * `apex_corporate` would replace `apex_theme`'s stored code while its enable
   * flags still pointed at it.
   */
  public function testASecondThemeDoesNotOverwriteTheFirstsStoredCode(): void {
    $this->container->get('theme_installer')->install(['apex_corporate']);

    $this->drupalLogin($this->drupalCreateUser([
      'administer themes',
      self::PERMISSION,
    ]));

    $this->drupalGet(self::APEX_SETTINGS_PATH);
    $this->submitForm([
      self::TOGGLES[0] => TRUE,
      'css_inline_content' => '.apex-theme-a { color: red; }',
    ], 'Save configuration');
    $this->assertSession()->statusCodeEquals(200);

    $this->drupalGet('admin/appearance/settings/apex_corporate');
    $this->submitForm([
      self::TOGGLES[0] => TRUE,
      'css_inline_content' => '.apex-theme-b { color: blue; }',
    ], 'Save configuration');
    $this->assertSession()->statusCodeEquals(200);

    $this->assertSame(
      '.apex-theme-a{color: red}',
      $this->readFile($this->themeUri('inline.css', 'apex_theme')),
      "Saving apex_corporate's Code Injection tab overwrote apex_theme's "
      . 'stored inline CSS.',
    );
    $this->assertSame(
      '.apex-theme-b{color: blue}',
      $this->readFile($this->themeUri('inline.css', 'apex_corporate')),
    );

    // Control: apex_theme's own settings page still reflects what it saved.
    $this->drupalGet(self::APEX_SETTINGS_PATH);
    $this->assertSession()
      ->fieldValueEquals('css_inline_content', '.apex-theme-a{color: red}');
  }

  /**
   * Submitted code lands in files, and never in the theme config.
   *
   * Drupal's theme-settings submit handler saves every form value into
   * `{theme}.settings`, so the subscriber has to take the textareas out of
   * the form state first; without that the module still works while every
   * config export carries a copy of the injected JavaScript.
   *
   * The CSS is asserted as compressed and the JavaScript as verbatim apart
   * from the outer trim(): CSS is sanitized and minified, while JS cannot be
   * sanitized meaningfully and is gated by the permission instead. Minifying
   * JS would corrupt snippets relying on ASI.
   */
  public function testContentRoundTripsThroughFilesAndNeverIntoConfig(): void {
    $js = "// A comment that must survive.\nwindow.apexTest = 1;";

    $this->drupalLogin($this->drupalCreateUser([
      'administer themes',
      self::PERMISSION,
    ]));
    $this->drupalGet(self::APEX_SETTINGS_PATH);
    $this->submitForm([
      self::TOGGLES[0] => TRUE,
      self::TOGGLES[1] => TRUE,
      self::TOGGLES[2] => TRUE,
      'css_inline_content' => "/* dropped */\n.apex-inline {\n  color: red;\n}\n",
      'css_dynamic_content' => ".apex-dynamic {\n  color: blue;\n}\n",
      'js_dynamic_content' => $js . "\n",
    ], 'Save configuration');
    $this->assertSession()->statusCodeEquals(200);

    // CSS: sanitized, then compressed. Comments and slack whitespace go;
    // the space after `:` stays, because the compressor no longer touches
    // characters where whitespace can be syntax (calc, selectors).
    $this->assertSame(
      '.apex-inline{color: red}',
      $this->readFile($this->themeUri('inline.css')),
    );
    $this->assertSame(
      '.apex-dynamic{color: blue}',
      $this->readFile($this->themeUri('dynamic.css')),
    );

    // JavaScript: untouched, comment and trailing newline included.
    $this->assertSame(
      $js,
      $this->readFile($this->themeUri('dynamic.js')),
    );

    // The file keeps a stable, readable name; cache busting belongs to core
    // (aggregate cache key and global asset query string).
    $manager = $this->container->get('apex.css.file_manager');
    $jsUri = $manager->getUri($this->themeUri('dynamic.js'));
    $this->assertSame('dynamic.js', basename((string) $jsUri));

    $stored = $this->config('apex_theme.settings');

    // Not one byte of the code is in config, under any of the six keys the
    // submit handler clears.
    foreach (self::TEXTAREAS as $textarea) {
      $this->assertNull(
        $stored->get($textarea),
        sprintf('The %s textarea was saved into theme config.', $textarea),
      );
    }
    foreach (['injector__css_inline', 'injector__css_dynamic', 'injector__js_dynamic'] as $legacy) {
      $this->assertNull($stored->get($legacy));
    }

    // The editor coming back sees what is on disk, so changing one tab does
    // not blank the other two.
    $this->drupalGet(self::APEX_SETTINGS_PATH);
    $this->assertSession()
      ->fieldValueEquals('css_inline_content', '.apex-inline{color: red}');
    $this->assertSession()->fieldValueEquals('js_dynamic_content', $js);
  }

  /**
   * Unchecking a toggle deletes the code it gated.
   *
   * The textareas are hidden by `#states`, which is client-side only, so the
   * browser still POSTs their contents on the save that turns the feature off;
   * a handler that only skipped the write would leave live files that
   * re-checking the box resurrects. The files are generated from an admin
   * form, not editor content, so deleting is correct.
   */
  public function testUncheckingAToggleDeletesTheCodeItGated(): void {
    $this->drupalLogin($this->drupalCreateUser([
      'administer themes',
      self::PERMISSION,
    ]));
    $this->drupalGet(self::APEX_SETTINGS_PATH);
    $this->submitForm($this->allThreeEnabled(), 'Save configuration');

    foreach ($this->allFileUris() as $uri) {
      $this->assertTrue($this->injectedFileExists($uri), $uri . ' was never written.');
    }

    // Save again with all three off and the content still posted, as a real
    // browser does.
    $this->drupalGet(self::APEX_SETTINGS_PATH);
    $off = $this->allThreeEnabled();
    foreach (self::TOGGLES as $toggle) {
      $off[$toggle] = FALSE;
    }
    $this->submitForm($off, 'Save configuration');
    $this->assertSession()->statusCodeEquals(200);

    foreach ($this->allFileUris() as $uri) {
      $this->assertFalse(
        $this->injectedFileExists($uri),
        sprintf('%s outlived the toggle that gated it.', $uri),
      );
    }
    $this->assertSame(['', '', ''], $this->storedContents());
    $this->assertNoInjectedCodeInConfig();

    // The checkbox is derived from the stored flag, so the form agrees with
    // the disk.
    $this->drupalGet(self::APEX_SETTINGS_PATH);
    foreach (self::TOGGLES as $toggle) {
      $this->assertSession()->checkboxNotChecked($toggle);
    }
    foreach (self::TEXTAREAS as $textarea) {
      $this->assertSession()->fieldValueEquals($textarea, '');
    }
  }

  /**
   * Dangerous CSS never reaches disk, null-byte obfuscation included.
   *
   * The stored file is re-processed by InjectorAttacher on every page load, so
   * this is the first of two places the guarantee must hold (the render half
   * asserts the second); the file is the source of truth and the form is not
   * its only possible writer.
   *
   * `\s` does not match a null byte, so `<\0/style>` would slip past the
   * `</style` pattern and reassemble a live `</style>` once the nulls were
   * stripped; nulls are removed before matching.
   *
   * A legitimate declaration rides along as the positive control, or a
   * sanitizer returning the empty string would pass every assertion.
   */
  public function testDangerousCssNeverReachesDisk(): void {
    $this->drupalLogin($this->drupalCreateUser([
      'administer themes',
      self::PERMISSION,
    ]));

    $paste = implode("\n", [
      '.apex-legit { color: rebeccapurple; }',
      '.a { width: expression(alert(1)); }',
      '.b { behavior: url(evil.htc); }',
      '.c { -moz-binding: url(evil.xml); }',
      '.d { background: url(javascript:alert(1)); }',
      '@import url(https://evil.example.test/x.css);',
      '</style><script>alert(1)</script>',
      "<\0/\0style><scr\0ipt>alert(1)</script>",
    ]);

    $this->drupalGet(self::APEX_SETTINGS_PATH);
    $this->submitForm([
      self::TOGGLES[0] => TRUE,
      'css_inline_content' => $paste,
    ], 'Save configuration');
    $this->assertSession()->statusCodeEquals(200);

    $stored = $this->readFile($this->themeUri('inline.css'));

    $this->assertStringContainsString('rebeccapurple', $stored);
    foreach ($this->forbiddenFragments() as $fragment) {
      $this->assertStringNotContainsString(
        $fragment,
        $stored,
        sprintf('"%s" survived sanitization.', $fragment),
      );
    }
    $this->assertStringNotContainsString("\0", $stored);
  }

  /**
   * Schema and the module's writes describe the same four keys.
   *
   * Two independent sources that must agree. A schema key nothing writes can
   * never be set; a key written with no schema entry is untyped config. One
   * of the four keys has no form field at all (written only by the submit
   * handler). The expectation is read from the schema file, so a one-sided
   * addition turns this red.
   */
  public function testSchemaAndTheStoredKeysAgree(): void {
    $this->drupalLogin($this->drupalCreateUser([
      'administer themes',
      self::PERMISSION,
    ]));
    $this->drupalGet(self::APEX_SETTINGS_PATH);
    $this->submitForm($this->allThreeEnabled(), 'Save configuration');

    $schemaKeys = $this->schemaKeys();
    $this->assertNotEmpty($schemaKeys, 'The schema file looks empty.');

    $storedKeys = [];
    foreach (array_keys($this->config('apex_theme.settings')->get()) as $key) {
      // Recursive domain guard: config data.
      if (!is_string($key)) {
        continue;
      }
      if (str_starts_with($key, 'injector__')) {
        $storedKeys[] = $key;
      }
    }

    sort($schemaKeys);
    sort($storedKeys);
    $this->assertSame(
      $schemaKeys,
      $storedKeys,
      'The keys apex_injector stores are not the keys it declares schema for.',
    );

    // The three that do have a field are the three toggles, and no other
    // injector__ control is on the form writing untyped config.
    foreach (self::TOGGLES as $toggle) {
      $this->assertContains($toggle, $schemaKeys);
    }
    $this->assertSame(
      [],
      array_diff($this->renderedInjectorFieldNames(), $schemaKeys),
      'An injector__ field on the form has no config schema entry.',
    );
  }

  /**
   * The form values that enable all three features with real content.
   *
   * @return array<string, mixed>
   *   Values keyed by form control name.
   */
  private function allThreeEnabled(): array {
    return [
      self::TOGGLES[0] => TRUE,
      self::TOGGLES[1] => TRUE,
      self::TOGGLES[2] => TRUE,
      'css_inline_content' => '.apex-inline { color: red; }',
      'css_dynamic_content' => '.apex-dynamic { color: blue; }',
      'js_dynamic_content' => 'window.apexTest = 1;',
    ];
  }

  /**
   * The three file URIs the module owns for one theme, in tab order.
   *
   * @param string $themeName
   *   The theme machine name. Defaults to the theme every test in this
   *   file submits the settings form for.
   *
   * @return list<string>
   *   Stream URIs.
   */
  private function allFileUris(string $themeName = 'apex_theme'): array {
    return [
      $this->themeUri('inline.css', $themeName),
      $this->themeUri('dynamic.css', $themeName),
      $this->themeUri('dynamic.js', $themeName),
    ];
  }

  /**
   * Builds a per-theme injector file URI, matching InjectorOptionsProvider.
   *
   * Deliberately not through the service: ::readFile() and
   * ::injectedFileExists() read independently of InjectorFileManager, so the
   * class under test does not grade itself.
   *
   * @param string $filename
   *   The per-theme filename, e.g. 'inline.css'.
   * @param string $themeName
   *   The theme machine name.
   *
   * @return string
   *   The stream URI.
   */
  private function themeUri(string $filename, string $themeName = 'apex_theme'): string {
    return 'public://apex_injector/' . $themeName . '/' . $filename;
  }

  /**
   * The three stored file contents, in tab order.
   *
   * The stored bytes are compared directly.
   *
   * @param string $themeName
   *   The theme machine name.
   *
   * @return list<string>
   *   File contents, empty strings when the file is absent.
   */
  private function storedContents(string $themeName = 'apex_theme'): array {
    return array_map(
      fn (string $uri): string => $this->readFile($uri),
      $this->allFileUris($themeName),
    );
  }

  /**
   * The substrings that must never appear in a stored stylesheet.
   *
   * @return list<string>
   *   Lower-case fragments.
   */
  private function forbiddenFragments(): array {
    return [
      'expression(',
      'behavior:',
      '-moz-binding',
      'javascript:',
      '@import url(https',
      '<script',
      '</style',
    ];
  }

  /**
   * Reads a file the module wrote, bypassing its own file manager.
   *
   * Deliberately not InjectorFileManager: a test that read through the same
   * service it is checking would agree with itself about a path that moved.
   *
   * @param string $uri
   *   The stream URI to read.
   *
   * @return string
   *   The file contents, or the empty string when absent.
   */
  private function readFile(string $uri): string {
    $path = $this->resolvedPath($uri);
    if ($path === NULL) {
      return '';
    }

    return (string) file_get_contents($path);
  }

  /**
   * Resolves a base URI to the real path of the file it names.
   *
   * The two dynamic files are resolved through the shared manager; the inline
   * file is a stored blob at a fixed path.
   *
   * @param string $baseUri
   *   The unhashed stream URI naming the file.
   *
   * @return string|null
   *   The absolute path, or NULL when no such file exists.
   */
  private function resolvedPath(string $baseUri): ?string {
    $fileSystem = $this->container->get('file_system');

    $generated = $this->container
      ->get('apex.css.file_manager')
      ->getUri($baseUri);
    if ($generated !== NULL) {
      $path = $fileSystem->realpath($generated);
      return ($path !== FALSE && is_file($path)) ? $path : NULL;
    }

    $path = $fileSystem->realpath($baseUri);

    return ($path !== FALSE && is_file($path)) ? $path : NULL;
  }

  /**
   * Whether a file the module owns is present on disk.
   *
   * @param string $uri
   *   The stream URI to check.
   *
   * @return bool
   *   TRUE when the file exists.
   */
  private function injectedFileExists(string $uri): bool {
    return $this->resolvedPath($uri) !== NULL;
  }

  /**
   * Reads the setting keys apex_injector declares schema for.
   *
   * @return list<string>
   *   The mapped key names, in the order the schema declares them.
   */
  private function schemaKeys(): array {
    $file = dirname(__DIR__, 3) . '/config/schema/apex_injector.schema.yml';
    $schema = Yaml::decode((string) file_get_contents($file));
    $configName = (string) array_key_first($schema);
    $mapping = $schema[$configName]['mapping'] ?? [];

    $keys = [];
    foreach (array_keys($mapping) as $key) {
      // Recursive domain guard: decoded YAML.
      if (!is_string($key)) {
        continue;
      }
      $keys[] = $key;
    }

    return $keys;
  }

  /**
   * Names every `injector__` form control on the current page.
   *
   * @return list<string>
   *   Control names, deduplicated, in document order.
   */
  private function renderedInjectorFieldNames(): array {
    $names = [];
    $controls = $this->getSession()->getPage()->findAll(
      'css',
      'input[name^="injector__"], select[name^="injector__"], '
      . 'textarea[name^="injector__"]',
    );
    foreach ($controls as $control) {
      $name = (string) $control->getAttribute('name');
      if (!in_array($name, $names, TRUE)) {
        $names[] = $name;
      }
    }

    return $names;
  }

}
