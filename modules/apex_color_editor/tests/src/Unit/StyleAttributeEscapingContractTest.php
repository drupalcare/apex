<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_color_editor\Unit;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Nothing is interpolated into a `style="…"` attribute without escaping.
 *
 * **This module builds its whole panel as an HTML string** and assigns it with
 * `innerHTML`, so every `${…}` in a template literal is a place a value reaches
 * the document unparsed. The file is disciplined about it — `esc()`, i.e.
 * `Drupal.checkPlain()`, wraps the region id, the group key and every label.
 *
 * **One call site disagreed with its neighbors.** The category legend swatch
 * was written `style="background-color: ${color};"` with the value raw, while
 * the two interpolations on the lines either side of it were escaped. Fixed
 * 2026-08-21.
 *
 * **It was not a live hole, and saying so matters.** The value comes from
 * `apex_color.fields:category_legend.*.color`, and the server refuses a non-hex
 * one: `ColorAttributeProvider::legendSwatch()` requires
 * `Color::validateHex()` and returns `''`, after which the JS substitutes its
 * own fallback. So the guard existed — one layer away, in another module.
 *
 * **Why it was still worth fixing, and why it is pinned here.** A `style`
 * attribute is delimited by the very character `checkPlain()` neutralizes, so
 * the escape is exactly the right shape for this sink; valid hex passes through
 * byte for byte. And a lone exception to a rule the rest of a file keeps is a
 * *provenance* question before it is a quality one — this project has already
 * paid for that lesson once, when a borrowed `fetch()` was the only one of
 * eight that skipped `response.ok`.
 *
 * **A source-reading pin, and that is a limitation, not a preference.** The
 * behavior lives in JavaScript that no tier in this repo can execute today —
 * the FunctionalJavascript tier is down repo-wide on a Chrome/chromedriver
 * major mismatch (see `stage2/apex_off_canvas.md` § BLOCKER). When it returns,
 * the honest upgrade is an FJS test that renders the panel with a hostile
 * swatch and asserts the DOM. Until then this reads the file, which is the only
 * instrument available.
 *
 * @group apex_color_editor
 */
#[Group('apex_color_editor')]
final class StyleAttributeEscapingContractTest extends TestCase {

  /**
   * Every interpolation inside a `style="…"` attribute is escaped.
   */
  public function testNoRawValueIsInterpolatedIntoAStyleAttribute(): void {
    $js = $this->editorJs();

    $found = preg_match_all('/style="[^"]*\$\{([^}]*)\}/', $js, $matches);

    // The control. If the pattern matches nothing, every assertion below is
    // vacuous — and a file that stopped building style attributes at all would
    // look identical to one that never had any.
    $this->assertGreaterThan(
      0,
      $found,
      'No `style="…${…}"` interpolation was found at all. Either the panel '
      . 'stopped building style attributes, or this pattern no longer matches '
      . 'the code — and both make this test prove nothing.',
    );

    foreach ($matches[1] as $expression) {
      $this->assertStringContainsString(
        'esc(',
        $expression,
        'A value reaches a style="…" attribute unescaped: `' . $expression
        . '`. The panel is assigned with innerHTML, and a style attribute is '
        . 'delimited by the very character checkPlain() neutralizes. Escape '
        . 'it like the interpolations around it.',
      );
    }
  }

  /**
   * The escaping helper is the one this file already relies on.
   *
   * Without this, `esc(` above could be satisfied by any function of that
   * name — including one that returned its input untouched.
   */
  public function testEscDelegatesToDrupalCheckPlain(): void {
    // Deliberately tolerant of intervening braces: esc() opens with a
    // `if (!s) {return '';}` guard, and a `[^}]*` pattern stops dead at that
    // first closing brace. Measured 2026-08-21 — the stricter pattern went red
    // against correct code, which is a failing test that proves nothing about
    // the thing it names.
    $this->assertMatchesRegularExpression(
      '/esc\s*\([^)]*\)\s*\{.{0,200}?Drupal\.checkPlain/s',
      $this->editorJs(),
      'esc() no longer delegates to Drupal.checkPlain(), so the assertion '
      . 'that values are "escaped" no longer means they are HTML-escaped.',
    );
  }

  /**
   * Returns the live editor's JavaScript source.
   *
   * @return string
   *   File contents.
   */
  private function editorJs(): string {
    $path = dirname(__DIR__, 3) . '/js/live-editor.js';
    // Fail loudly on a moved file rather than scanning an empty string.
    $this->assertFileExists($path, 'Expected the editor JS at ' . $path);
    $js = file_get_contents($path);
    $this->assertIsString($js);
    $this->assertNotSame('', $js, 'The editor JS is empty.');

    return $js;
  }

}
