<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_form\FunctionalJavascript;

use Drupal\Component\Serialization\Yaml;
use Drupal\editor\Entity\Editor;
use Drupal\filter\Entity\FilterFormat;
use Drupal\node\Entity\Node;
use Drupal\Tests\apex\FunctionalJavascript\ApexThemeWebDriverTestBase;
use Drupal\Tests\apex_form\Traits\RegionContrastProbeTrait;
use Drupal\Tests\ckeditor5\Traits\CKEditor5TestTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * In the front-end editor, block content looks as it does on the page.
 *
 * Step 1b (owner, 2026-10-07): CKEditor 5's content styles are un-layered,
 * so in the editor its own blockquote, table, hr, code and pre styles beat
 * apex_theme's layered ones. apex_form's
 * css/components/apex-form-ckeditor5-content.css hands those properties
 * back with `revert-layer`. Under a dark scheme each element in the editor
 * must compute the same border, background, padding, font, color and list
 * marker as the same element on the rendered node.
 *
 * Nested lists are compared too, though apex_form does nothing for them:
 * Drupal core clears CKEditor's list-style-type rules in the editor
 * (Drupal.behaviors.editorStyleFix), and this keeps that true here.
 *
 * Negative control (rule 12b): under Olivero the stylesheet does not load
 * and CKEditor keeps its own look.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_form')]
#[RunTestsInSeparateProcesses]
final class CkeditorContentElementsTest extends ApexThemeWebDriverTestBase {

  use CKEditor5TestTrait;
  use RegionContrastProbeTrait;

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
   * The text format the node form uses.
   */
  private const FORMAT = 'full_html';

  /**
   * One of each element, findable by its text.
   */
  private const BODY = '<blockquote><p>Probe quote</p></blockquote>'
    . '<table><thead><tr><th>Probe head</th></tr></thead><tbody><tr><td>Probe cell</td></tr></tbody></table>'
    . '<hr>'
    . '<p>Inline <code>probe code</code> here</p>'
    . '<pre><code class="language-plaintext">probe pre</code></pre>'
    . '<ol><li>Probe item<ol><li>Probe nested ol</li></ol></li></ol>'
    . '<ul><li>Probe item<ul><li>Probe nested ul</li></ul></li></ul>';

  /**
   * Browser-side reader: the compared properties of each probe element.
   *
   * `root` is the element holding the body. Each probe is found by its text
   * (the hr as the first one under the root), and `table` also reports how
   * much of the root's content width it fills.
   */
  private const READ = <<<'JS'
const PROPS = [
  'borderTopWidth', 'borderRightWidth', 'borderBottomWidth', 'borderLeftWidth',
  'borderTopStyle', 'borderRightStyle', 'borderBottomStyle', 'borderLeftStyle',
  'borderTopColor', 'borderRightColor', 'borderBottomColor', 'borderLeftColor',
  'borderRadius', 'backgroundColor', 'backgroundImage',
  'paddingTop', 'paddingRight', 'paddingBottom', 'paddingLeft',
  'marginLeft', 'marginRight',
  'fontFamily', 'fontStyle', 'fontWeight', 'color', 'opacity',
  'listStyleType', 'whiteSpace', 'borderCollapse',
];
const read = (el, extra) => {
  if (!el) {
    return null;
  }
  const s = getComputedStyle(el);
  const out = {};
  PROPS.forEach((p) => { out[p] = s[p]; });
  (extra || []).forEach((p) => { out[p] = s[p]; });
  return out;
};
const byText = (selector, text) => Array.from(root.querySelectorAll(selector))
  .find((el) => el.textContent.trim() === text) || null;
const quote = Array.from(root.querySelectorAll('blockquote'))
  .find((el) => el.textContent.trim() === 'Probe quote');
const pre = Array.from(root.querySelectorAll('pre'))
  .find((el) => el.textContent.trim() === 'probe pre');
const table = Array.from(root.querySelectorAll('table'))
  .find((el) => el.textContent.includes('Probe cell'));
const box = getComputedStyle(root);
const inner = root.clientWidth - parseFloat(box.paddingLeft) - parseFloat(box.paddingRight);
return {
  blockquote: read(quote),
  th: read(table && Array.from(table.querySelectorAll('th')).find((el) => el.textContent.trim() === 'Probe head'), ['textAlign']),
  td: read(table && Array.from(table.querySelectorAll('td')).find((el) => el.textContent.trim() === 'Probe cell')),
  table: read(table),
  hr: read(root.querySelector('hr'), ['height', 'marginTop', 'marginBottom']),
  code: read(Array.from(root.querySelectorAll('p code')).find((el) => el.textContent.trim() === 'probe code')),
  pre: read(pre, ['direction', 'tabSize', 'minWidth', 'marginTop', 'marginBottom']),
  olNested: read(byText('ol ol', 'Probe nested ol')),
  ulNested: read(byText('ul ul', 'Probe nested ul')),
  tableFill: table ? Math.round(table.getBoundingClientRect().width / inner * 100) : null,
};
JS;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->drupalCreateContentType(['type' => 'page', 'name' => 'Page']);
    // Core's standard full_html pair, plus inline code on the toolbar.
    $profile = $this->root . '/core/profiles/standard/config/install/';
    FilterFormat::create(Yaml::decode((string) file_get_contents($profile . 'filter.format.full_html.yml')))->save();
    $editor = Yaml::decode((string) file_get_contents($profile . 'editor.editor.full_html.yml'));
    $editor['settings']['toolbar']['items'][] = 'code';
    Editor::create($editor)->save();

    // A dark scheme: CKEditor's light greys and #353535 text stand out.
    $this->config('apex_theme.settings')
      ->set('schemes__active', $this->firstPredefinedScheme())
      ->set('schemes__mode', 'dark')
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
   * Each element computes the same look in the editor as on the page.
   */
  public function testEditorContentMatchesTheRenderedNode(): void {
    $node = Node::create([
      'type' => 'page',
      'title' => 'Content probe',
      'body' => ['value' => self::BODY, 'format' => self::FORMAT],
      'status' => 1,
    ]);
    $node->save();

    $this->drupalGet($node->toUrl());
    $this->assertSession()->elementAttributeContains('css', 'html', 'data-apex-scheme-mode', 'dark');
    $rendered = $this->readProbes("document.querySelector('.apex-page blockquote').parentElement");

    // Controls: every probe rendered, and the page is not CKEditor's look,
    // so equality cannot come from both sides showing CKEditor's values.
    $this->assertNotSame('rgb(53, 53, 53)', $rendered['pre']['color'], 'The rendered pre has CKEditor\'s text color; the control is void.');
    $this->assertNotSame('4px', $rendered['hr']['height'], 'The rendered hr has CKEditor\'s height; the control is void.');

    $this->drupalGet($node->toUrl('edit-form'));
    $this->waitForEditor();
    $this->assertNotNull($this->assertSession()->waitForElementVisible('css', self::EDITABLE . ' blockquote'));
    $editor = $this->readProbes("document.querySelector('" . self::EDITABLE . "')");

    $differences = [];
    foreach ($rendered as $probe => $values) {
      if (!is_array($values)) {
        continue;
      }
      foreach ($values as $property => $value) {
        if ($editor[$probe][$property] !== $value) {
          $differences[] = sprintf('%s %s: editor %s, page %s', $probe, $property, $editor[$probe][$property], $value);
        }
      }
    }
    $this->assertSame([], $differences, "In the editor these differ from the rendered node:\n" . implode("\n", $differences));
    // The match comes from the stylesheet: emptied, this test lists every
    // CKEditor value above as a difference.
    $this->assertSession()->elementExists('css', 'link[href*="apex-form-ckeditor5-content.css"]');

    // The table fills the content width as it does on the page; CKEditor's
    // own figure shrinks it to fit its text.
    $this->assertGreaterThanOrEqual(95, $rendered['tableFill'], 'Control: the rendered table does not fill its column.');
    $this->assertGreaterThanOrEqual(95, $editor['tableFill'], 'The editor table is narrower than the editor content.');
  }

  /**
   * Under a non-APEX theme CKEditor keeps its own content look.
   */
  public function testANonApexThemeKeepsCkeditorsLook(): void {
    $this->container->get('theme_installer')->install(['olivero']);
    $this->config('system.theme')->set('default', 'olivero')->save();

    $this->drupalGet('node/add/page');
    $this->waitForEditor();
    $this->assertSession()->responseContains('/core/themes/olivero/');
    $this->assertSession()->elementNotExists('css', 'link[href*="apex-form-ckeditor5-content.css"]');
    $this->getSession()->executeScript(
      "document.querySelector('" . self::EDITABLE . "').ckeditorInstance.setData(" . json_encode(self::BODY) . ');',
    );
    $this->assertNotNull($this->assertSession()->waitForElementVisible('css', self::EDITABLE . ' blockquote'));
    $editor = $this->readProbes("document.querySelector('" . self::EDITABLE . "')");
    // CKEditor's own values (block-quote.js, horizontal-line.js and
    // code-block.js).
    $this->assertSame('5px', $editor['blockquote']['borderLeftWidth']);
    $this->assertSame('rgb(204, 204, 204)', $editor['blockquote']['borderLeftColor']);
    $this->assertSame('4px', $editor['hr']['height']);
    $this->assertSame('rgb(53, 53, 53)', $editor['pre']['color']);
  }

  /**
   * Reads every probe under a root.
   *
   * @param string $root
   *   A JavaScript expression for the element that holds the body.
   *
   * @return array<string, mixed>
   *   The computed values, keyed by probe.
   */
  private function readProbes(string $root): array {
    $result = $this->getSession()->evaluateScript('(function () { const root = ' . $root . ';' . self::READ . '})()');
    $this->assertIsArray($result);
    foreach (['blockquote', 'th', 'td', 'table', 'hr', 'code', 'pre', 'olNested', 'ulNested'] as $probe) {
      $this->assertIsArray($result[$probe] ?? NULL, sprintf('The %s probe was not found.', $probe));
    }
    return $result;
  }

}
