<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_form\FunctionalJavascript;

use Drupal\Component\Serialization\Yaml;
use Drupal\editor\Entity\Editor;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\filter\Entity\FilterFormat;
use Drupal\node\Entity\Node;
use Drupal\Tests\apex\FunctionalJavascript\ApexThemeWebDriverTestBase;
use Drupal\Tests\ckeditor5\Traits\CKEditor5TestTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Edge cases for the CKEditor 5 accessibility helper (QA, gate 5).
 *
 * Covers what the engineer's CkeditorContentTypographyTest does not: two
 * editors on one form, user text holding "<" and "&", undo / redo / paste,
 * a text-format switch (editor destroyed and re-created), and a save with
 * suggestions in two fields. Every test also reads the browser console
 * through chromedriver's log endpoint (needs `goog:loggingPrefs` in
 * MINK_DRIVER_ARGS_WEBDRIVER) and fails on any SEVERE entry or any
 * "Failed to load" plugin warning; core's js_testing_log_test only sees
 * uncaught errors, not the console.error() core's ckeditor5.js uses when an
 * editor fails to start.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_form')]
#[RunTestsInSeparateProcesses]
final class CkeditorA11yHelperEdgeCaseTest extends ApexThemeWebDriverTestBase {

  use CKEditor5TestTrait;

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['node', 'ckeditor5', 'field', 'text'];

  /**
   * The second field's label: markup characters and a required field.
   */
  private const NOTES_LABEL = 'Q&A <em>notes</em>';

  /**
   * The label's text once core's admin XSS filter rendered it.
   */
  private const NOTES_TEXT = 'Q&A notes';

  /**
   * Reads core's announcement live region.
   */
  private const ANNOUNCED = "(document.getElementById('drupal-live-announce') || { textContent: '' }).textContent";

  /**
   * Console entries collected over the test.
   *
   * @var list<array<string, mixed>>
   */
  private array $console = [];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    // BrowserTestBase::initMink() opens the base URL (initFrontPage()) BEFORE
    // it sets the test-site cookie, so that first page is whatever site the
    // web server answers without the cookie. Under tools/fjs.sh that is the
    // demo's own default site, whose console errors are not this module's
    // (measured 2026-10-08: theme=solo assets refused, a contrib script's
    // "Drupal is not defined"). Drain the log once here; every page this
    // test loads after it is still checked.
    $this->readConsole();
    $this->console = [];
    $this->drupalCreateContentType(['type' => 'page', 'name' => 'Page']);
    $profile = $this->root . '/core/profiles/standard/config/install/';
    foreach (['full_html', 'basic_html'] as $id) {
      FilterFormat::create(Yaml::decode((string) file_get_contents($profile . 'filter.format.' . $id . '.yml')))->save();
      Editor::create(Yaml::decode((string) file_get_contents($profile . 'editor.editor.' . $id . '.yml')))->save();
    }

    FieldStorageConfig::create([
      'field_name' => 'field_notes',
      'entity_type' => 'node',
      'type' => 'text_long',
    ])->save();
    FieldConfig::create([
      'field_name' => 'field_notes',
      'entity_type' => 'node',
      'bundle' => 'page',
      'label' => self::NOTES_LABEL,
      'required' => TRUE,
    ])->save();
    $this->container->get('entity_display.repository')
      ->getFormDisplay('node', 'page')
      ->setComponent('field_notes', ['type' => 'text_textarea'])
      ->save();

    $this->config('node.settings')->set('use_admin_theme', FALSE)->save();
    $this->config('filter.settings')->set('always_show_fallback_choice', TRUE)->save();
    $this->container->get('router.builder')->rebuild();
    $this->drupalLogin($this->drupalCreateUser([
      'create page content',
      'edit any page content',
      'access content',
      'use text format full_html',
      'use text format basic_html',
      'view the administration theme',
    ]));
  }

  /**
   * Two editors: each list after its own editor, announcements name it.
   */
  public function testTwoEditorsKeepTheirOwnLists(): void {
    $this->drupalGet('node/add/page');
    $this->waitForEditors(2);
    $this->assertNoConsoleProblems();

    $map = $this->regions();
    $this->assertCount(2, $map, 'Expected one helper region per editor.');
    $this->assertNotSame($map[0]['region'], $map[1]['region']);
    foreach ($map as $row) {
      $this->assertTrue($row['adjacent'], 'A helper region is not right after its own editor.');
      $this->assertContains($row['region'], $row['describedby']);
      $other = $row === $map[0] ? $map[1]['region'] : $map[0]['region'];
      $this->assertNotContains($other, $row['describedby'], 'An editable is described by the other editor\'s list.');
    }

    // Suggestions in Notes only.
    $this->putData(1, '<h2>A</h2><h4>B</h4>');
    $this->waitForCount(1, 1);
    $this->assertSame([], $this->items(0), 'Body shows Notes\' suggestion.');
    $announced = (string) $this->getSession()->evaluateScript(self::ANNOUNCED);
    $this->assertSame('1 accessibility suggestion for ' . self::NOTES_TEXT, trim($announced), 'Announcement for Notes is wrong (label escaping or a required marker leaking).');

    // Then Body.
    $this->putData(0, '<h3>Deep</h3>');
    $this->waitForCount(0, 1);
    $this->assertCount(1, $this->items(1));
    $this->assertSame('1 accessibility suggestion for Body', trim((string) $this->getSession()->evaluateScript(self::ANNOUNCED)));
    $this->assertNoConsoleProblems();
  }

  /**
   * User text with "<" and "&" is shown as typed, and never parsed as HTML.
   */
  public function testUserTextIsShownAsTyped(): void {
    $this->drupalGet('node/add/page');
    $this->waitForEditors(2);
    $url = 'https://example.com/?a=<b>&c=1';
    $escaped = htmlspecialchars($url, ENT_QUOTES);
    $this->putData(0, '<p><a href="' . $escaped . '">' . $escaped . '</a> <a href="https://example.com/x">www.&lt;img/src=x/onerror=window.qaPwned=1&gt;</a></p>');
    $items = $this->waitForCount(0, 2);
    $joined = implode("\n", $items);
    $this->assertStringContainsString('(' . $url . ')', $joined, 'The < and & were not shown as typed.');
    $this->assertStringNotContainsString('&amp;', $joined);
    $this->assertStringNotContainsString('&lt;', $joined);
    $this->assertStringContainsString('www.<img/src=x/onerror=window.qaPwned=1>', $joined);
    $this->assertSame(0, $this->getSession()->evaluateScript("document.querySelectorAll('.apex-form-a11y-helper img').length"));
    $this->assertNull($this->getSession()->evaluateScript('window.qaPwned ?? null'), 'Link text was executed as markup.');
    $this->assertNoConsoleProblems();
  }

  /**
   * Model edits, undo, redo and a real paste event all re-check.
   */
  public function testUndoRedoAndPaste(): void {
    $this->drupalGet('node/add/page');
    $this->waitForEditors(2);
    $this->putData(0, '<h2>Intro</h2><p>Body text</p>');
    $this->waitForCount(0, 0);

    // Turn the paragraph into an H4 through the command (an undo step).
    $this->editorScript(0, "editor.model.change((w) => w.setSelection(editor.model.document.getRoot().getChild(1), 'in')); editor.execute('heading', { value: 'heading4' });");
    $this->waitForCount(0, 1);
    $this->editorScript(0, "editor.execute('undo');");
    $this->waitForCount(0, 0);
    $this->assertSame('No accessibility suggestions for Body', trim((string) $this->getSession()->evaluateScript(self::ANNOUNCED)));
    $this->editorScript(0, "editor.execute('redo');");
    $this->waitForCount(0, 1);

    // A real DOM paste event at the end of the content.
    $this->editorScript(0, "editor.model.change((w) => w.setSelection(editor.model.document.getRoot(), 'end')); editor.editing.view.focus();"
      . "const dt = new DataTransfer(); dt.setData('text/html', '<p><a href=\"https://example.com/p\">click here</a></p>'); dt.setData('text/plain', 'click here');"
      . "editor.editing.view.getDomRoot().dispatchEvent(new ClipboardEvent('paste', { clipboardData: dt, bubbles: true, cancelable: true }));");
    $items = $this->waitForCount(0, 2);
    $this->assertStringContainsString('"click here"', implode("\n", $items));
    $this->assertStringContainsString('click here', (string) $this->getSession()->evaluateScript($this->editorExpr(0) . '.getData()'), 'The paste did not reach the model.');
    $this->assertNoConsoleProblems();
  }

  /**
   * Switching the text format re-creates the editor: one list, still live.
   */
  public function testFormatSwitchLeavesOneLiveList(): void {
    $this->drupalGet('node/add/page');
    $this->waitForEditors(2);
    $select = 'select[name="body[0][format]"]';
    $this->assertSession()->elementExists('css', $select);

    $this->getSession()->getPage()->find('css', $select)->selectOption('basic_html');
    $this->getSession()->wait(3000);
    $this->waitForEditors(2);
    $this->assertCount(2, $this->regions(), 'A format switch left a stale or duplicate list.');
    $this->putData(0, '<h2>A</h2><h4>B</h4>');
    $this->waitForCount(0, 1);
    foreach ($this->regions() as $row) {
      $this->assertTrue($row['adjacent']);
      $this->assertContains($row['region'], $row['describedby']);
    }

    // Plain text has no editor: its list goes with it.
    $this->putData(0, '');
    $this->getSession()->getPage()->find('css', $select)->selectOption('plain_text');
    $this->getSession()->wait(3000);
    $this->assertSame(1, $this->getSession()->evaluateScript("document.querySelectorAll('.apex-form-a11y-helper').length"), 'The list outlived its editor.');
    $this->assertNoConsoleProblems();
  }

  /**
   * Suggestions in both fields: the save goes through, both bodies intact.
   */
  public function testSaveWithSuggestionsInBothFields(): void {
    $this->drupalGet('node/add/page');
    $this->waitForEditors(2);
    $body = '<h2>&nbsp;</h2><p>Fish &amp; chips &lt;b&gt; <a href="https://example.com/?a=1&amp;b=2">click here</a></p><table class="table"><tbody><tr><td>a</td></tr></tbody></table>';
    $notes = '<h4>Deep</h4><p>5 &lt; 6 &amp;&amp; 7 &gt; 3</p>';
    // Body defaults to basic_html (no tables): switch it while empty.
    $this->getSession()->getPage()->find('css', 'select[name="body[0][format]"]')->selectOption('full_html');
    $this->getSession()->wait(3000);
    $this->waitForEditors(2);
    $this->putData(0, $body);
    $this->putData(1, $notes);
    $sentBody = (string) $this->getSession()->evaluateScript($this->editorExpr(0) . '.getData()');
    $sentNotes = (string) $this->getSession()->evaluateScript($this->editorExpr(1) . '.getData()');
    $this->assertSame($body, $sentBody, 'The editor normalized the typed body (control for the byte comparison).');
    $this->assertSame($notes, $sentNotes);
    $this->waitForCount(0, 3);
    $this->waitForCount(1, 1);

    $this->getSession()->getPage()->fillField('title[0][value]', 'QA two fields');
    $this->getSession()->getPage()->find('css', 'form.node-form [data-drupal-selector="edit-submit"]')->press();
    $this->assertTrue($this->getSession()->wait(10000, "document.body.textContent.includes('has been created')"), 'Not saved: ' . substr((string) $this->getSession()->getPage()->getText(), 0, 400));

    $nodes = $this->container->get('entity_type.manager')->getStorage('node')->loadByProperties(['title' => 'QA two fields']);
    $node = reset($nodes);
    $this->assertInstanceOf(Node::class, $node);
    $this->assertSame($body, $node->get('body')->value);
    $this->assertSame($notes, $node->get('field_notes')->value);
    $this->assertNoConsoleProblems();
  }

  /**
   * Non-APEX front end and admin theme: no helper, no console problem.
   */
  public function testNonApexThemesHaveNoHelperAndNoErrors(): void {
    // Control: the console reader sees a known error.
    $this->drupalGet('node/add/page');
    $this->waitForEditors(2);
    $this->getSession()->executeScript("console.error('qa-console-control');");
    $log = $this->readConsole();
    $this->assertNotEmpty(array_filter($log, static fn (array $e): bool => str_contains((string) $e['message'], 'qa-console-control')), 'The console reader is blind: it did not see a known console.error.');

    $this->container->get('theme_installer')->install(['olivero', 'claro']);
    $this->config('system.theme')->set('default', 'olivero')->set('admin', 'claro')->save();
    $this->drupalGet('node/add/page');
    $this->waitForEditors(2);
    $this->assertSession()->responseContains('/core/themes/olivero/');
    $this->assertNotContains('apexForm.ApexA11yHelper', $this->plugins());
    $this->assertNotEmpty($this->plugins());
    $this->putData(0, '<h2>A</h2><h4>B</h4>');
    $this->getSession()->wait(2500);
    $this->assertSession()->elementNotExists('css', '.apex-form-a11y-helper');
    $this->assertNoConsoleProblems();

    // Core's default: node forms in the admin theme.
    $this->config('node.settings')->set('use_admin_theme', TRUE)->save();
    $this->container->get('router.builder')->rebuild();
    $this->drupalGet('node/add/page');
    $this->waitForEditors(2);
    $this->assertSession()->responseContains('/core/themes/claro/');
    $this->assertNotContains('apexForm.ApexA11yHelper', $this->plugins());
    $this->assertSession()->elementNotExists('css', '.apex-form-a11y-helper');
    $this->assertNoConsoleProblems();
  }

  /**
   * Waits for a number of initialized editors.
   */
  private function waitForEditors(int $count): void {
    $this->assertTrue($this->getSession()->wait(10000, "document.querySelectorAll('.ck-editor__main > .ck-editor__editable').length === $count && Array.from(document.querySelectorAll('.ck-editor__main > .ck-editor__editable')).every((e) => e.ckeditorInstance && e.ckeditorInstance.state === 'ready')"), "Expected $count ready editors.");
    // The helper builds its list on the editor's ready event.
    $this->getSession()->wait(500);
  }

  /**
   * A callout without a leading bold label is flagged; a labelled one is not.
   *
   * WCAG 1.4.1: the callout's status color is decoration, so the label
   * carries the meaning. Bold later in the paragraph is not a label.
   */
  public function testCalloutWithoutBoldLabelIsFlagged(): void {
    $this->drupalGet('node/add/page');
    $this->waitForEditors(2);
    // Body defaults to basic_html, which strips the classes: use full_html.
    $this->getSession()->getPage()->find('css', 'select[name="body[0][format]"]')->selectOption('full_html');
    $this->getSession()->wait(3000);
    $this->waitForEditors(2);
    $this->putData(0, '<p class="apex-form-callout apex-form-callout--warning">Mind the <strong>step</strong>.</p>'
      . '<p class="apex-form-callout apex-form-callout--info"><strong>Note:</strong> labelled.</p>');
    $items = $this->waitForCount(0, 1);
    $this->assertStringContainsString('A callout ("Mind the step.") does not start with a bold label', $items[0]);
    // Control: the class reached the model, so the check had a callout.
    $this->assertStringContainsString('apex-form-callout--warning', (string) $this->getSession()->evaluateScript($this->editorExpr(0) . '.getData()'));

    // Two unlabelled callouts give two messages that say which is which.
    $this->putData(0, '<p class="apex-form-callout apex-form-callout--warning">Mind the step.</p>'
      . '<p class="apex-form-callout apex-form-callout--info">Doors open at nine every weekday morning for visitors.</p>');
    $items = $this->waitForCount(0, 2);
    $this->assertNotSame($items[0], $items[1], 'Two unlabelled callouts gave the same message.');
    $this->assertStringContainsString('("Mind the step.")', $items[0]);
    $this->assertStringContainsString('("Doors open at nine every weekday morning...")', $items[1]);

    $this->putData(0, '<p class="apex-form-callout apex-form-callout--warning"><b>Warning:</b> labelled.</p>');
    $this->waitForCount(0, 0);
    $this->assertNoConsoleProblems();
  }

  /**
   * A paragraph or list item holding only an icon is flagged; with words not.
   *
   * The icon is decorative (`aria-hidden` on the page), so an icon-only
   * block reads as empty to a screen reader.
   */
  public function testIconOnlyBlockIsFlagged(): void {
    $format = FilterFormat::load('full_html');
    $format->setFilterConfig('apex_form_icon', ['status' => TRUE, 'weight' => 100])->save();
    $editor = Editor::load('full_html');
    $settings = $editor->getSettings();
    $settings['toolbar']['items'][] = 'apexIcon';
    $editor->setSettings($settings)->save();

    $this->drupalGet('node/add/page');
    $this->waitForEditors(2);
    $this->getSession()->getPage()->find('css', 'select[name="body[0][format]"]')->selectOption('full_html');
    $this->getSession()->wait(3000);
    $this->waitForEditors(2);
    $this->putData(0, '<p><apex-icon name="call"></apex-icon></p><ul><li><apex-icon name="mail"></apex-icon></li></ul><p><apex-icon name="home"></apex-icon> Home page</p>');
    $items = $this->waitForCount(0, 2);
    $this->assertStringContainsString('A paragraph holds only an icon', $items[0]);
    $this->assertStringContainsString('A list item holds only an icon', $items[1]);
    // Control: the icons reached the model, so the check had icons to read.
    $this->assertStringContainsString('<apex-icon name="call">', (string) $this->getSession()->evaluateScript($this->editorExpr(0) . '.getData()'));

    $this->putData(0, '<p><apex-icon name="call"></apex-icon> Call us</p>');
    $this->waitForCount(0, 0);
    $this->assertNoConsoleProblems();
  }

  /**
   * JS expression for the nth editor instance.
   */
  private function editorExpr(int $index): string {
    return "document.querySelectorAll('.ck-editor__main > .ck-editor__editable')[$index].ckeditorInstance";
  }

  /**
   * Runs a script with `editor` bound to the nth editor.
   */
  private function editorScript(int $index, string $script): void {
    $this->getSession()->executeScript('(function (editor) {' . $script . '})(' . $this->editorExpr($index) . ');');
  }

  /**
   * Replaces the nth editor's data.
   */
  private function putData(int $index, string $html): void {
    $this->editorScript($index, 'editor.setData(' . json_encode($html) . ');');
  }

  /**
   * The helper's items for the nth editor (its own following sibling).
   *
   * @return list<string>
   *   Item texts.
   */
  private function items(int $index): array {
    $items = $this->getSession()->evaluateScript('(function () { const ed = document.querySelectorAll(".ck-editor")[' . $index . ']; const r = ed && ed.nextElementSibling; return r && r.classList.contains("apex-form-a11y-helper") ? Array.from(r.querySelectorAll("li")).map((li) => li.textContent) : null; })()');
    $this->assertIsArray($items, "Editor $index has no helper region right after it.");
    return array_values($items);
  }

  /**
   * Waits for the nth editor's list to settle at a count.
   *
   * @return list<string>
   *   Item texts.
   */
  private function waitForCount(int $index, int $count): array {
    $this->getSession()->wait(8000, '(function () { const r = document.querySelectorAll(".ck-editor")[' . $index . ']?.nextElementSibling; return !!r && r.querySelectorAll("li").length === ' . $count . '; })()');
    $this->getSession()->wait(2000);
    $items = $this->items($index);
    $this->assertCount($count, $items, "Editor $index: " . implode(' | ', $items));
    return $items;
  }

  /**
   * Each editor's region, adjacency and describedby list.
   *
   * @return list<array{region: string, adjacent: bool, describedby: list<string>}>
   *   One row per editor that has a region.
   */
  private function regions(): array {
    $rows = $this->getSession()->evaluateScript('Array.from(document.querySelectorAll(".ck-editor")).map((ed) => { const r = ed.nextElementSibling; const editable = ed.querySelector(".ck-editor__main > .ck-editor__editable"); return { region: r && r.classList.contains("apex-form-a11y-helper") ? r.id : "", adjacent: !!r && r.classList.contains("apex-form-a11y-helper"), describedby: (editable.getAttribute("aria-describedby") || "").split(/\\s+/).filter(Boolean) }; })');
    $this->assertIsArray($rows);
    $total = (int) $this->getSession()->evaluateScript("document.querySelectorAll('.apex-form-a11y-helper').length");
    $this->assertSame(count($rows), $total, 'Helper regions do not match editors one to one.');
    return array_values($rows);
  }

  /**
   * The editor plugin list for full_html.
   *
   * @return list<string>
   *   Plugin names.
   */
  private function plugins(): array {
    $plugins = $this->getSession()->evaluateScript('drupalSettings.editor.formats.full_html.editorSettings.plugins');
    $this->assertIsArray($plugins);
    return array_values($plugins);
  }

  /**
   * Drains chromedriver's browser log.
   *
   * @return list<array<string, mixed>>
   *   Entries since the last read.
   */
  private function readConsole(): array {
    $driver = $this->getSession()->getDriver();
    $entries = $driver->getWebDriverSession()->log('browser');
    $this->assertIsArray($entries);
    $this->console = array_merge($this->console, $entries);
    return $entries;
  }

  /**
   * Fails on a SEVERE console entry or a plugin load warning.
   */
  private function assertNoConsoleProblems(): void {
    $bad = array_filter($this->readConsole(), static fn (array $e): bool => $e['level'] === 'SEVERE'
      || str_contains((string) $e['message'], 'Failed to load')
      || stripos((string) $e['message'], 'ckeditor') !== FALSE);
    $this->assertSame([], array_values(array_map(static fn (array $e): string => $e['level'] . ' ' . $e['message'], $bad)), 'Browser console has problems.');
  }

}
