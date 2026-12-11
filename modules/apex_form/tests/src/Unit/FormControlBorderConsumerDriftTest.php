<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_form\Unit;

use Drupal\Tests\apex\Traits\CssRuleReaderTrait;
use Drupal\Tests\apex\Traits\MonorepoRootTrait;
use Drupal\Tests\apex\Traits\SourceTreeWalkerTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Pins apex_form's reading of the form control border token.
 *
 * Apex_theme owns `--apex-form-border-color` (its own
 * FormControlBorderTokenDriftTest pins the declaration). apex_form only
 * reads it, for every boundary that identifies a field (WCAG 2.1 1.4.11,
 * 3:1), and keeps decorative edges on the region's `--r-border`:
 *
 * - (a) No module declares the token; a second owner drifts from the first.
 * - (b) `.apex-check` / `.apex-radio`, the text format wrapper and every
 *   CKEditor field-edge variable read it; every other CKEditor border
 *   variable is classified decorative (`--r-border`), and under
 *   `prefers-contrast: more` raised to the token as well.
 * - (c) The sixteen decorative borders of apex-form-elements.css stay on
 *   `--r-border`.
 * - (d) No other border-named custom property copies the mix (the old
 *   CKEditor-only token, 75% text over the form background, was one).
 *
 * The browser half is CkeditorRegionContrastTest.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_form')]
final class FormControlBorderConsumerDriftTest extends TestCase {

  use CssRuleReaderTrait;
  use MonorepoRootTrait;
  use SourceTreeWalkerTrait;

  /**
   * The token.
   */
  private const TOKEN = '--apex-form-border-color';

  /**
   * The apex_form element stylesheet, relative to the module.
   */
  private const ELEMENTS = '/css/components/apex-form-elements.css';

  /**
   * The CKEditor integration stylesheet, relative to the module.
   */
  private const CKEDITOR = '/css/components/apex-form-ckeditor5.css';

  /**
   * The CKEditor palette rule's selector list, whitespace-normalized.
   */
  private const CKEDITOR_PALETTE = '.apex-page .ck.ck-editor, .ck-body-wrapper.apex-form-ckeditor-body';

  /**
   * CKEditor border variables that draw a field's or the editor's edge.
   *
   * @var list<string>
   */
  private const CKEDITOR_CONTROL_BORDERS = [
    '--ck-color-base-border',
    '--ck-color-toolbar-border',
    '--ck-color-input-border',
    '--ck-color-input-disabled-border',
  ];

  /**
   * CKEditor border variables that draw a decorative edge.
   *
   * Panel and dialog edges, the split button's divider, and the toolbar
   * separators (--ck-color-toolbar-border fed on the separator alone).
   *
   * @var list<string>
   */
  private const CKEDITOR_DECORATIVE_BORDERS = [
    '--ck-color-dropdown-panel-border',
    '--ck-color-panel-border',
    '--ck-color-dialog-form-header-border',
    '--ck-color-split-button-hover-border',
  ];

  /**
   * Decorative `--r-border` uses in apex-form-elements.css.
   *
   * Color swatch frames, the file button, the strength meter, the password
   * suggestions panel, fieldset and vertical-tab frames and dividers, the
   * filter wrapper, form actions, labelled buttons and the autocomplete
   * panel. None identifies a field, so 1.4.11 does not ask 3:1 of them.
   */
  private const DECORATIVE_IN_ELEMENTS = 16;

  /**
   * Fact (a): no module declares the token.
   */
  public function testNoModuleDeclaresTheToken(): void {
    $declared = [];
    foreach ($this->stylesheets(['modules/apex', 'modules/apex_builder']) as $relative => $css) {
      foreach ($this->cssRules($css) as $rule) {
        foreach ($this->cssDeclarations($rule['body']) as [$name]) {
          if ($name === self::TOKEN) {
            $declared[] = $relative . ' `' . $rule['selector'] . '`';
          }
        }
      }
    }
    $this->assertSame([], $declared, self::TOKEN . ' is owned by apex_theme (apex-variables-regions.css). A module may read it, never declare it.');
  }

  /**
   * Fact (b): every field edge reads the token; the rest is classified.
   */
  public function testEveryFieldEdgeReadsTheToken(): void {
    $reads = 'var(' . self::TOKEN . ')';
    $elements = $this->read($this->moduleRoot() . self::ELEMENTS);
    foreach (['.apex-check, .apex-radio', '.text-format-wrapper'] as $selector) {
      $values = $this->cssValuesOf($elements, $selector, 'border');
      $this->assertCount(1, $values, "Expected one `border` in `{$selector}` in apex-form-elements.css.");
      $this->assertStringContainsString($reads, $values[0], "`{$selector}` identifies a field and must border in " . self::TOKEN . '.');
    }

    $expected = [];
    foreach (self::CKEDITOR_CONTROL_BORDERS as $name) {
      $expected[$name] = $reads;
    }
    foreach (self::CKEDITOR_DECORATIVE_BORDERS as $name) {
      $expected[$name] = 'var(--r-border)';
    }
    $expected['--ck-color-focus-border'] = 'var(--r-link)';
    $seen = [];
    $raised = [];
    foreach ($this->cssRules($this->read($this->moduleRoot() . self::CKEDITOR)) as $rule) {
      $more = in_array('@media (prefers-contrast: more)', $rule['context'], TRUE);
      foreach ($this->cssDeclarations($rule['body']) as [$name, $value]) {
        if (!preg_match('/^--ck-color-[a-z-]*border$/', $name)) {
          continue;
        }
        $this->assertArrayHasKey($name, $expected, sprintf(
          'apex-form-ckeditor5.css sets %s, which this test has not '
          . 'classified as a field edge or a decorative edge. Decide which.',
          $name,
        ));
        if ($more) {
          // High contrast raises decorative edges to the field edge color.
          $this->assertSame($reads, $value, "Under prefers-contrast: more, {$name} must read " . self::TOKEN . '.');
          $raised[$name] = TRUE;
          continue;
        }
        $want = $name === '--ck-color-toolbar-border' && $rule['selector'] !== self::CKEDITOR_PALETTE
          ? 'var(--r-border)'
          : $expected[$name];
        $this->assertSame($want, $value, sprintf(
          'apex-form-ckeditor5.css `%s` sets %s to `%s`, expected `%s`.',
          $rule['selector'],
          $name,
          $value,
          $want,
        ));
        $seen[$name] = TRUE;
      }
    }
    // Control: every classified variable must actually be set.
    $this->assertSame([], array_values(array_diff(array_keys($expected), array_keys($seen))), 'apex-form-ckeditor5.css no longer sets these border variables.');
    $this->assertSame([], array_values(array_diff(array_merge(self::CKEDITOR_DECORATIVE_BORDERS, ['--ck-color-toolbar-border']), array_keys($raised))), 'Under prefers-contrast: more these decorative edges are not raised.');
  }

  /**
   * Fact (c): decorative borders stay on --r-border.
   */
  public function testDecorativeBordersStayOnTheRegionBorder(): void {
    $css = $this->cssStripComments($this->read($this->moduleRoot() . self::ELEMENTS));
    $this->assertSame(self::DECORATIVE_IN_ELEMENTS, substr_count($css, 'var(--r-border)'), sprintf(
      'apex-form-elements.css should read --r-border %d times (its decorative '
      . 'borders). A change is either a control moved to %s (lower this '
      . 'count and add the control to fact (b)) or a divider moved off the '
      . 'region border (do not).',
      self::DECORATIVE_IN_ELEMENTS,
      self::TOKEN,
    ));
    $this->assertSame(2, substr_count($css, 'var(' . self::TOKEN . ')'));
  }

  /**
   * Fact (d): no local copy of the mix under another border name.
   */
  public function testNoOtherBorderTokenCopiesTheMix(): void {
    $copies = [];
    $mixes = 0;
    foreach ($this->stylesheets(['modules/apex', 'modules/apex_builder', 'themes']) as $relative => $css) {
      foreach ($this->cssRules($css) as $rule) {
        foreach ($this->cssDeclarations($rule['body']) as [$name, $value]) {
          if (!str_starts_with($name, '--') || !str_contains($name, 'border')) {
            continue;
          }
          if (!preg_match('/color-mix\(\s*in srgb\s*,\s*var\(--r-text\)\s*\d+%\s*,\s*var\(--r-(?:border|form-background)\)\s*\)/', $value)) {
            continue;
          }
          $mixes++;
          if ($name !== self::TOKEN) {
            $copies[] = "{$relative}: {$name}: {$value}";
          }
        }
      }
    }
    $this->assertSame([], $copies, 'A border token mixes the text into the border or the form background outside ' . self::TOKEN . '. Read the token instead of copying it.');
    if (!is_dir($this->repoRoot() . '/themes/apex_theme')) {
      $this->markTestSkipped('apex_theme is not present in this checkout, so the token itself cannot be found.');
    }
    // Control: the scan must find the token itself.
    $this->assertSame(1, $mixes, 'The scan did not find ' . self::TOKEN . ' itself; it stopped matching.');
  }

  /**
   * Reads every stylesheet under the given trees that exist.
   *
   * @param list<string> $trees
   *   Directories relative to the repo root.
   *
   * @return array<string, string>
   *   Contents keyed by path relative to the repo root.
   */
  private function stylesheets(array $trees): array {
    $root = $this->repoRoot();
    $sheets = [];
    foreach ($trees as $tree) {
      if (!is_dir($root . '/' . $tree)) {
        continue;
      }
      $files = self::sourceTreeWalker($root . '/' . $tree);
      foreach ($files as $file) {
        if ($file->getExtension() !== 'css' || str_contains($file->getPathname(), '/node_modules/')) {
          continue;
        }
        $sheets[substr($file->getPathname(), strlen($root) + 1)] = (string) file_get_contents($file->getPathname());
      }
    }
    // Control: apex_form's own stylesheets must be among them. The key is
    // built under the monorepo root, not from the resolved module path (the
    // module is a symlink into the d.o. checkout, so it is not under $root).
    $this->assertArrayHasKey('modules/apex/modules/apex_form' . self::ELEMENTS, $sheets);
    return $sheets;
  }

  /**
   * Returns apex_form's directory.
   */
  private function moduleRoot(): string {
    return dirname(__DIR__, 3);
  }

  /**
   * Returns the repository root (the directory holding modules/).
   */
  private function repoRoot(): string {
    return self::requireMonorepoRoot();
  }

  /**
   * Reads a file, failing loudly when it is missing.
   *
   * @param string $path
   *   An absolute path.
   *
   * @return string
   *   The contents.
   */
  private function read(string $path): string {
    $this->assertFileExists($path);
    return (string) file_get_contents($path);
  }

}
