<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_form\FunctionalJavascript;

use Drupal\Component\Serialization\Yaml;
use Drupal\editor\Entity\Editor;
use Drupal\filter\Entity\FilterFormat;
use Drupal\node\Entity\Node;
use Drupal\Tests\apex\FunctionalJavascript\ApexThemeWebDriverTestBase;
use Drupal\Tests\ckeditor5\Traits\CKEditor5TestTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The front-end editor writes in the page's text, and helps with its a11y.
 *
 * Step 1 (owner, 2026-10-06: front end only): on an APEX page the editor's
 * paragraph takes the same font family, size and line height as the same
 * paragraph on the rendered node, and its H2 the same family. The fixture
 * sets a base size of 19px and a line height of 1.8 so a match cannot come
 * from CKEditor's own `medium` / 1.5 by coincidence, and the page values are
 * asserted first as a control.
 *
 * Step 5: the accessibility helper lists suggestions after the editor (H2
 * then H4 gives exactly one, fixing it gives none; an empty heading, "click
 * here", a bare web address and a table with no header cells each give one),
 * announces the change, and never stops a save or changes what is stored.
 *
 * Negative control (rule 12b): under Olivero the editor keeps CKEditor's
 * typography and the helper is not in the editor's plugin list.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_form')]
#[RunTestsInSeparateProcesses]
final class CkeditorContentTypographyTest extends ApexThemeWebDriverTestBase {

  use CKEditor5TestTrait;

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['node', 'ckeditor5'];

  /**
   * The main editable on the node form.
   */
  private const EDITABLE = '.ck-editor__main > .ck-editor__editable';

  /**
   * The helper's list region: a plain list, never a live region.
   */
  private const REGION = '.ck-editor + .apex-form-a11y-helper:not([role]):not([aria-live])';

  /**
   * Reads core's announcement live region, or '' when none was made.
   */
  private const ANNOUNCED = "(document.getElementById('drupal-live-announce') || { textContent: '' }).textContent";

  /**
   * The CKEditor plugin the helper registers.
   */
  private const PLUGIN = 'apexForm.ApexA11yHelper';

  /**
   * The text format the node form uses.
   */
  private const FORMAT = 'full_html';

  /**
   * Browser-side reader of the three typography values of an element.
   */
  private const READ = <<<'JS'
const read = (el) => {
  const s = getComputedStyle(el);
  return { family: s.fontFamily, size: s.fontSize, lineHeight: s.lineHeight };
};
const byText = (root, tag, text) => Array.from(root.querySelectorAll(tag))
  .find((el) => el.textContent.trim() === text);
JS;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->drupalCreateContentType(['type' => 'page', 'name' => 'Page']);
    // Core's standard full_html pair: headings H2-H6, links and tables.
    $profile = $this->root . '/core/profiles/standard/config/install/';
    FilterFormat::create(Yaml::decode((string) file_get_contents($profile . 'filter.format.full_html.yml')))->save();
    Editor::create(Yaml::decode((string) file_get_contents($profile . 'editor.editor.full_html.yml')))->save();

    // A typography that differs from CKEditor's own (medium, 1.5).
    $this->config('apex_theme.settings')
      ->set('typography__fluid_auto_on', FALSE)
      ->set('typography__base_size_value', 19.0)
      ->set('typography__base_size_unit', 'px')
      ->set('typography__line_height', 1.8)
      ->save();

    // The node form renders in the front-end theme.
    $this->config('node.settings')->set('use_admin_theme', FALSE)->save();
    $this->container->get('router.builder')->rebuild();

    $this->drupalLogin($this->drupalCreateUser([
      'create page content',
      'edit any page content',
      'access content',
      'use text format ' . self::FORMAT,
    ]));
  }

  /**
   * The editor's text equals the rendered node's text.
   */
  public function testTheEditorWritesInThePageTypography(): void {
    [$rendered, $editor] = $this->measureRenderedAndEditor();

    foreach (['family', 'size'] as $property) {
      $this->assertSame($rendered['p'][$property], $editor['p'][$property], sprintf(
        'Editor <p> %s is %s; the rendered node has %s.',
        $property,
        $editor['p'][$property],
        $rendered['p'][$property],
      ));
    }
    $this->assertIsArray($rendered['h2']);
    $this->assertIsArray($editor['h2']);
    $this->assertSame($rendered['h2']['family'], $editor['h2']['family'], 'Editor <h2> font family differs from the rendered node.');
    // The editor's line height is the page's own (the owner's setting), no
    // longer CKEditor's 1.5.
    $this->assertSame($rendered['page']['lineHeight'], $editor['p']['lineHeight']);
    $this->assertContains(self::PLUGIN, $this->editorPlugins(), 'The helper is missing from the editor on an APEX page.');
  }

  /**
   * The rendered body text takes the owner's line height, as the editor does.
   *
   * Owner, 2026-10-07: reading text follows the typography setting, and tap
   * target spacing is never a line height. apex_form's field display adds
   * `apex-field--items-stacked` to the body field; that class used to carry
   * `line-height: 1.7` in apex_theme (the WCAG 2.5.8 link-stack rule), so a
   * rendered paragraph ignored the setting. The spacing is now a row gap from
   * `--apex-target-spacing-min`, and the paragraph equals `.apex-page`.
   */
  public function testTheEditorLineHeightMatchesTheRenderedNode(): void {
    [$rendered, $editor] = $this->measureRenderedAndEditor();
    $this->assertNotNull($rendered['stacked'], 'The probe paragraph is not inside apex-field--items-stacked, so this no longer tests that class.');
    $this->assertSame($rendered['page']['lineHeight'], $rendered['p']['lineHeight'], sprintf(
      'The rendered body <p> line height is %s; .apex-page (the owner\'s '
      . 'setting) is %s. Its apex-field--items-stacked ancestor measured %s.',
      $rendered['p']['lineHeight'],
      $rendered['page']['lineHeight'],
      $rendered['stacked']['lineHeight'],
    ));
    $this->assertSame($rendered['p']['lineHeight'], $editor['p']['lineHeight'], 'The editor <p> line height differs from the rendered node.');
  }

  /**
   * Measures the probe text on the rendered node, then in its editor.
   *
   * @return array{0: array<string, array{family: string, size: string, lineHeight: string}|null>, 1: array<string, array{family: string, size: string, lineHeight: string}|null>}
   *   The rendered node's readings, then the editor's.
   */
  private function measureRenderedAndEditor(): array {
    $node = $this->createPage('<h2>Probe heading</h2><p>Probe paragraph</p>');

    $this->drupalGet($node->toUrl());
    $rendered = $this->readPair('.apex-page');
    // Control: the fixture reached the page, so equality cannot come from
    // CKEditor's defaults (medium, 1.5, Helvetica/Arial/Tahoma/Verdana).
    $this->assertSame('19px', $rendered['page']['size'], 'The 19px base size did not reach .apex-page.');
    $this->assertSame('34.2px', $rendered['page']['lineHeight'], 'The 1.8 line height did not reach .apex-page.');
    $this->assertStringNotContainsString('Tahoma', $rendered['page']['family']);

    $this->drupalGet($node->toUrl('edit-form'));
    $this->waitForEditor();
    $this->assertNotNull($this->assertSession()->waitForElementVisible('css', self::EDITABLE . ' p'));
    return [$rendered, $this->readPair(self::EDITABLE)];
  }

  /**
   * Under a non-APEX theme the editor keeps CKEditor's own typography.
   */
  public function testANonApexThemeKeepsCkeditorsTypography(): void {
    $this->container->get('theme_installer')->install(['olivero']);
    $this->config('system.theme')->set('default', 'olivero')->save();

    $this->drupalGet('node/add/page');
    $this->waitForEditor();
    $this->assertSession()->responseContains('/core/themes/olivero/');
    $this->assertSession()->elementNotExists('css', '.apex-page');
    $this->setEditorData('<p>Probe paragraph</p>');
    $editor = $this->readPair(self::EDITABLE);
    $this->assertStringContainsString('Tahoma', $editor['p']['family']);
    $this->assertSame('16px', $editor['p']['size']);
    $this->assertSame('24px', $editor['p']['lineHeight']);

    $this->assertNotContains(self::PLUGIN, $this->editorPlugins());
    // Control: the list read is the real one.
    $this->assertNotEmpty($this->editorPlugins());
    $this->setEditorData('<h2>A</h2><h4>B</h4>');
    $this->getSession()->wait(2500);
    $this->assertSession()->elementNotExists('css', '.apex-form-a11y-helper');
  }

  /**
   * The helper warns on a skipped level, clears when fixed, and never blocks.
   */
  public function testTheHelperWarnsAndNeverBlocks(): void {
    $this->drupalGet('node/add/page');
    $this->waitForEditor();
    $this->assertNotNull($this->assertSession()->waitForElement('css', self::REGION), 'The list region is missing, or carries a live-region role.');
    $this->assertSuggestions(0);
    // The editable is described by the list.
    $described = (string) $this->getSession()->evaluateScript("document.querySelector('" . self::EDITABLE . "').getAttribute('aria-describedby') || ''");
    $id = (string) $this->getSession()->evaluateScript("document.querySelector('.apex-form-a11y-helper').id");
    $this->assertNotSame('', $id);
    $this->assertContains($id, preg_split('/\s+/', $described));

    // Content that starts below H2: the message names no H1.
    $this->setEditorData('<h3>Deep start</h3><p>Text</p>');
    $items = $this->assertSuggestions(1);
    $this->assertStringContainsString('starts at H3', $items[0]);
    $this->assertStringNotContainsString('H1', $items[0], 'The message claims an H1 the content does not have.');
    $this->assertStringContainsString('1 accessibility suggestion for Body', (string) $this->getSession()->evaluateScript(self::ANNOUNCED), 'A change from 0 to 1 was not announced with the field label.');
    $this->assertSame('1 accessibility suggestion for Body', $this->getSession()->evaluateScript("document.querySelector('.apex-form-a11y-helper__title').textContent"), 'The visible title does not name the field.');

    $skipped = '<h2>Intro</h2><p>Text</p><h4>Deep</h4><p>More</p>';
    $this->setEditorData($skipped);
    $items = $this->assertSuggestions(1);
    $this->assertStringContainsString('H4', $items[0]);
    $this->assertStringContainsString('H2', $items[0]);

    $this->setEditorData('<h2>Intro</h2><p>Text</p><h3>Deep</h3><p>More</p>');
    $this->assertSuggestions(0);
    $this->assertStringContainsString('No accessibility suggestions for Body', (string) $this->getSession()->evaluateScript(self::ANNOUNCED));

    $links = '<p><a href="https://example.com/a">click here</a> and <a href="https://example.com/?a=1&amp;b=2">https://example.com/?a=1&amp;b=2</a> and <a href="https://example.com/c">read more</a></p>';
    $this->setEditorData('<h2>&nbsp;</h2>' . $links . '<table><tbody><tr><td>a</td><td>b</td></tr></tbody></table>');
    $items = $this->assertSuggestions(5);
    $joined = implode("\n", $items);
    $this->assertStringContainsString('H2 heading is empty', $joined);
    $this->assertStringContainsString('"click here"', $joined);
    $this->assertStringContainsString('"read more"', $joined);
    $this->assertStringContainsString('(https://example.com/?a=1&b=2)', $joined, 'The & in the link text was not shown as typed.');
    $this->assertStringNotContainsString('&amp;', $joined, 'User text was HTML-escaped before textContent.');
    $this->assertStringContainsString('no header cells', $joined);

    // A header column identifies its cells too (WCAG 1.3.1): not flagged.
    $this->setEditorData('<h2>&nbsp;</h2>' . $links . '<table><tbody><tr><th scope="row">a</th><td>b</td></tr></tbody></table>');
    $this->assertSuggestions(4);

    // An unchanged result does not rebuild the list.
    $this->getSession()->executeScript("document.querySelector('.apex-form-a11y-helper li').dataset.probe = 'kept';");
    $this->setEditorData('<h2>&nbsp;</h2>' . $links . '<table><tbody><tr><th scope="row">x</th><td>y</td></tr></tbody></table>');
    $this->assertSuggestions(4);
    $this->assertSame('kept', $this->getSession()->evaluateScript("document.querySelector('.apex-form-a11y-helper li').dataset.probe || ''"), 'The list was re-rendered although the suggestions did not change.');

    // With a warning showing, the node still saves, byte for byte.
    $this->setEditorData($skipped);
    $this->assertSuggestions(1);
    $sent = (string) $this->getSession()->evaluateScript("document.querySelector('" . self::EDITABLE . "').ckeditorInstance.getData()");
    $this->getSession()->getPage()->fillField('title[0][value]', 'Saved with a suggestion');
    // The node form's own button: CKEditor's link balloon also has a Save.
    $this->getSession()->getPage()->find('css', 'form.node-form [data-drupal-selector="edit-submit"]')->press();
    $this->assertTrue(
      $this->getSession()->wait(10000, "document.body.textContent.includes('has been created')"),
      'The node was not saved. URL: ' . $this->getSession()->getCurrentUrl() . ' Text: ' . substr(preg_replace('/\\s+/', ' ', $this->getSession()->getPage()->getText()), 0, 600),
    );

    $nodes = $this->container->get('entity_type.manager')->getStorage('node')
      ->loadByProperties(['title' => 'Saved with a suggestion']);
    $this->assertCount(1, $nodes);
    $saved = reset($nodes);
    $this->assertInstanceOf(Node::class, $saved);
    $this->assertSame($sent, $saved->get('body')->value);
  }

  /**
   * Opening an editor that already has suggestions announces nothing.
   */
  public function testOpeningAnEditorAnnouncesNothing(): void {
    $node = $this->createPage('<h2>Intro</h2><h4>Deep</h4>');
    $this->drupalGet($node->toUrl('edit-form'));
    $this->waitForEditor();
    $this->assertSuggestions(1);
    $this->assertStringNotContainsString('accessibility', (string) $this->getSession()->evaluateScript(self::ANNOUNCED), 'The initial check was announced; the list is already visible.');
  }

  /**
   * Creates a published page with a body in the test format.
   *
   * @param string $body
   *   The body HTML.
   *
   * @return \Drupal\node\Entity\Node
   *   The node.
   */
  private function createPage(string $body): Node {
    $node = Node::create([
      'type' => 'page',
      'title' => 'Typography probe',
      'body' => ['value' => $body, 'format' => self::FORMAT],
      'status' => 1,
    ]);
    $node->save();
    return $node;
  }

  /**
   * Reads the probe paragraph and heading under a root, and the page itself.
   *
   * @param string $root
   *   A selector for the element that holds the probe text.
   *
   * @return array<string, array{family: string, size: string, lineHeight: string}|null>
   *   Keyed `p`, `h2` (NULL when there is none), `page` (`.apex-page`, or
   *   the root if absent) and `stacked` (the paragraph's
   *   `.apex-field--items-stacked` ancestor, or NULL).
   */
  private function readPair(string $root): array {
    $result = $this->getSession()->evaluateScript('(function () {' . self::READ
      . 'const root = document.querySelector(' . json_encode($root) . ');'
      . "const p = byText(root, 'p', 'Probe paragraph');"
      . "const h2 = byText(root, 'h2', 'Probe heading');"
      . "const page = document.querySelector('.apex-page') || root;"
      . "const stacked = p ? p.closest('.apex-field--items-stacked') : null;"
      . 'return { p: p ? read(p) : null, h2: h2 ? read(h2) : null, page: read(page), stacked: stacked ? read(stacked) : null };'
      . '})()');
    $this->assertIsArray($result);
    $this->assertIsArray($result['p'], 'The probe paragraph was not found under ' . $root . '.');
    return $result;
  }

  /**
   * Replaces the editor's content.
   *
   * @param string $html
   *   The new content.
   */
  private function setEditorData(string $html): void {
    $this->getSession()->executeScript(
      "document.querySelector('" . self::EDITABLE . "').ckeditorInstance.setData(" . json_encode($html) . ');',
    );
  }

  /**
   * Waits for the helper to show a number of suggestions, and returns them.
   *
   * @param int $count
   *   The number expected.
   *
   * @return list<string>
   *   The suggestion texts.
   */
  private function assertSuggestions(int $count): array {
    $this->getSession()->wait(8000, 'document.querySelectorAll(' . json_encode(self::REGION . ' li') . ').length === ' . $count);
    // The helper is debounced (1500 ms): let a later run settle.
    $this->getSession()->wait(2000);
    $items = $this->getSession()->evaluateScript('Array.from(document.querySelectorAll(' . json_encode(self::REGION . ' li') . ')).map((li) => li.textContent)');
    $this->assertIsArray($items);
    $this->assertCount($count, $items, 'Suggestions shown: ' . implode(' | ', $items));
    return array_values($items);
  }

  /**
   * Reads the CKEditor plugin list drupalSettings gives the format.
   *
   * @return list<string>
   *   The plugin names.
   */
  private function editorPlugins(): array {
    $plugins = $this->getSession()->evaluateScript('drupalSettings.editor.formats.' . self::FORMAT . '.editorSettings.plugins');
    $this->assertIsArray($plugins);
    return array_values($plugins);
  }

}
