<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit;

use Drupal\Tests\apex\Traits\MonorepoRootTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * No stylesheet may set `display: block` on every `<svg>` on the page.
 *
 * A responsive-media reset that lists `svg` beside `img/video/canvas/picture`
 * (`.apex-page img, .apex-page svg, ... { display: block; }`) is wrong: an
 * `<img>` is usually a block-level picture, but an `<svg>` is usually an icon
 * inside a line of text, and `display: block` drops it onto its own line
 * (extlink icons, CKEditor toolbar icons, slideshow buttons). Icons carrying
 * `.apex-icon` escape because it sets `display: inline-flex` in a later
 * layer, so the theme's own icons hid the breakage.
 *
 * A blanket `svg` selector is a violation: the last compound is a bare `svg`
 * and everything before it is a page-level hook (`.apex-page`, `html`,
 * `body`, `:root`, `*`) or nothing. A component-scoped one is allowed
 * (`.apex-performance-facade__play svg { display: block }` is a standalone
 * play button), and the negative control asserts it is left alone.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex')]
final class SvgDisplayResetDriftTest extends TestCase {

  use MonorepoRootTrait;

  /**
   * Page-level hooks that make a trailing `svg` compound a blanket selector.
   *
   * @var list<string>
   */
  private const PAGE_HOOKS = ['.apex-page', 'html', 'body', ':root', '*'];

  /**
   * The trees this test grades.
   *
   * @var list<string>
   */
  private const ROOTS = ['themes', 'modules/apex'];

  /**
   * A scan that reads nothing must not be able to pass.
   */
  private const MINIMUM_FILES = 200;

  /**
   * No shipped stylesheet sets display: block on every SVG on the page.
   */
  public function testNoStylesheetForcesDisplayBlockOnEverySvg(): void {
    $files = $this->stylesheets();

    $this->assertGreaterThan(
      self::MINIMUM_FILES,
      count($files),
      'The scan found almost no stylesheets, so a clean result would mean '
      . 'nothing. Check the roots before believing this test.',
    );

    $violations = [];
    foreach ($files as $file) {
      $css = (string) file_get_contents($file);
      foreach ($this->blanketSvgBlockRules($css) as $selector) {
        $violations[] = $this->relative($file) . ': ' . $selector;
      }
    }

    $this->assertSame(
      [],
      $violations,
      "A stylesheet sets `display: block` on every `<svg>` in the page:\n\n"
      . implode("\n", $violations)
      . "\n\nThat forces display: block on inline icons from core and contrib — the whole "
      . 'reason this test exists. Scope the rule to the component that needs '
      . 'a block-level SVG, or use `vertical-align: middle`, which solves the '
      . 'descender gap without leaving the line box.',
    );
  }

  /**
   * The detector catches the real rule and spares a scoped one.
   *
   * The negative half decides whether this test can be trusted: a scanner
   * flagging every `display: block` next to an `svg` would pass the positive
   * half and fail on legitimate component-scoped rules.
   */
  public function testTheDetectorSeparatesBlanketFromScoped(): void {
    $blanket = <<<'CSS'
    .apex-page img,
    .apex-page svg,
    .apex-page video {
      display: block;
      max-inline-size: 100%;
    }
    CSS;
    $this->assertNotSame(
      [],
      $this->blanketSvgBlockRules($blanket),
      'The detector missed the exact rule this test was written for.',
    );

    $bare = "svg { display: block; }";
    $this->assertNotSame(
      [],
      $this->blanketSvgBlockRules($bare),
      'An unscoped `svg` selector is the broadest form of the defect.',
    );

    $scoped = <<<'CSS'
    .apex-performance-facade__play svg {
      display: block;
      inline-size: 4rem;
    }
    CSS;
    $this->assertSame(
      [],
      $this->blanketSvgBlockRules($scoped),
      'A component-scoped rule is correct and must not be flagged.',
    );

    $notBlock = ".apex-page svg { vertical-align: middle; }";
    $this->assertSame(
      [],
      $this->blanketSvgBlockRules($notBlock),
      'Only `display: block` is the defect; the replacement must pass.',
    );
  }

  /**
   * Finds blanket `svg { display: block }` selectors in one stylesheet.
   *
   * @param string $css
   *   The stylesheet source.
   *
   * @return list<string>
   *   The offending selectors, empty when there are none.
   */
  private function blanketSvgBlockRules(string $css): array {
    // Comments can contain example CSS — this file's own header does.
    $css = (string) preg_replace('#/\*.*?\*/#s', ' ', $css);

    $found = [];
    // Selector list, then a declaration block containing display:block.
    $pattern = '/([^{}]+)\{([^{}]*)\}/s';
    preg_match_all($pattern, $css, $matches, PREG_SET_ORDER);

    foreach ($matches as $match) {
      if (!preg_match('/\bdisplay\s*:\s*block\b/i', $match[2])) {
        continue;
      }
      foreach (explode(',', $match[1]) as $selector) {
        $selector = trim(preg_replace('/\s+/', ' ', $selector) ?? '');
        if ($selector === '' || !$this->isBlanketSvg($selector)) {
          continue;
        }
        $found[] = $selector;
      }
    }

    return $found;
  }

  /**
   * Whether a selector reaches every SVG on the page.
   *
   * @param string $selector
   *   One whitespace-normalized selector.
   *
   * @return bool
   *   TRUE when the last compound is a bare `svg` under a page-level hook.
   */
  private function isBlanketSvg(string $selector): bool {
    // Combinators other than descendant narrow the match to a structure, so
    // they are treated as scoping. `a + svg` is a targeted fix, not a reset.
    if (preg_match('/[>+~]/', $selector) === 1) {
      return FALSE;
    }
    $parts = explode(' ', $selector);
    $last = array_pop($parts);
    if (strtolower((string) $last) !== 'svg') {
      return FALSE;
    }
    foreach ($parts as $part) {
      if (!in_array(strtolower($part), self::PAGE_HOOKS, TRUE)) {
        return FALSE;
      }
    }

    return TRUE;
  }

  /**
   * Every shipped stylesheet in the graded trees.
   *
   * @return list<string>
   *   Absolute paths.
   */
  private function stylesheets(): array {
    $root = self::requireMonorepoRoot();
    $files = [];
    foreach (self::ROOTS as $relative) {
      $dir = $root . '/' . $relative;
      if (!is_dir($dir)) {
        continue;
      }
      $iterator = new \RecursiveIteratorIterator(
        new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
      );
      foreach ($iterator as $file) {
        $path = (string) $file;
        if (substr($path, -4) !== '.css') {
          continue;
        }
        if (str_contains($path, '/node_modules/')) {
          continue;
        }
        $files[] = $path;
      }
    }
    sort($files);

    return $files;
  }

  /**
   * Path relative to the repository root, for readable failures.
   *
   * @param string $path
   *   An absolute path.
   *
   * @return string
   *   The relative path.
   */
  private function relative(string $path): string {
    return str_replace(self::requireMonorepoRoot() . '/', '', $path);
  }

}
