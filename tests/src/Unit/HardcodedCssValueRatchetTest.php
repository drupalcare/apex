<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit;

use Drupal\Tests\apex\Traits\MonorepoRootTrait;
use Drupal\Tests\apex\Traits\SourceTreeWalkerTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * No stylesheet gains a hardcoded value: the debt can only shrink.
 *
 * Colors, dimensions, durations and opacity come from design tokens, but the
 * literal values (px lengths, hex and rgb/hsl colors, s/ms durations) are a
 * cleanup campaign, so this is a ratchet: each file's count is pinned in
 * hardcoded-css-baseline.json, a file may not exceed its count, a file not in
 * the baseline must have none, and a file that improves must lower its entry.
 *
 * What counts: a value in an ordinary declaration, after var() calls
 * (including their fallbacks) are removed. A custom property's own value is
 * never counted (that is where a token is defined), and media-query
 * conditions are removed before matching. Idioms such as the visually-hidden
 * `inline-size: 1px` are pinned like everything else rather than
 * special-cased.
 *
 * To update the baseline after a real reduction, run this test with
 * APEX_WRITE_CSS_BASELINE=1 and commit the rewritten JSON with the change.
 */
#[Group('apex')]
final class HardcodedCssValueRatchetTest extends TestCase {

  use MonorepoRootTrait;
  use SourceTreeWalkerTrait;

  /**
   * Trees graded.
   *
   * @var list<string>
   */
  private const TREES = ['modules/apex', 'modules/apex_builder', 'themes'];

  /**
   * The baseline, relative to this file.
   */
  private const BASELINE = '/../../fixtures/hardcoded-css-baseline.json';

  /**
   * Literal patterns, by kind.
   *
   * @var array<string, string>
   */
  private const PATTERNS = [
    'hex' => '/#[0-9a-fA-F]{3,8}\b/',
    'rgb' => '/\b(?:rgba?|hsla?)\(\s*\d/',
    'px' => '/(?<![\w.-])(?!0px)\d*\.?\d+px\b/',
    'time' => '/(?<![\w.-])\d*\.?\d+m?s\b/',
  ];

  /**
   * No file exceeds its pinned count, and improvements are recorded.
   */
  public function testNoStylesheetGainsHardcodedValue(): void {
    $counts = $this->counts();
    if (getenv('APEX_WRITE_CSS_BASELINE') === '1') {
      file_put_contents(
        __DIR__ . self::BASELINE,
        json_encode($counts, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n"
      );
      self::markTestSkipped('Baseline rewritten; commit it with the change.');
    }

    $baseline = json_decode(
      (string) file_get_contents(__DIR__ . self::BASELINE),
      TRUE,
      flags: JSON_THROW_ON_ERROR
    );
    self::assertGreaterThanOrEqual(
      590,
      array_sum($baseline),
      'The baseline holds fewer than 590 values; it was 1,200+ when written, '
      . '799 after the 2026-09-27 token passes and 599 after the 2026-12-10 '
      . 'token pass (28 entries lowered, none raised). '
      . 'If that is a real reduction, lower this floor with it.'
    );

    $grew = [];
    $improved = [];
    foreach ($counts as $file => $count) {
      $pinned = $baseline[$file] ?? 0;
      if ($count > $pinned) {
        $grew[] = "{$file}: {$pinned} -> {$count}";
      }
      elseif ($count < $pinned) {
        $improved[] = "{$file}: {$pinned} -> {$count}";
      }
    }
    foreach (array_diff_key($baseline, $counts) as $file => $pinned) {
      $improved[] = "{$file}: {$pinned} -> 0 (gone)";
    }

    self::assertSame(
      [],
      $grew,
      "Stylesheets gained hardcoded values (PATCH 002: use design tokens).\n\n"
      . "  " . implode("\n  ", $grew)
    );
    self::assertSame(
      [],
      $improved,
      "These stylesheets have FEWER hardcoded values than pinned -- good. "
      . "Lock the gain in: rerun with APEX_WRITE_CSS_BASELINE=1 and commit "
      . "the baseline.\n\n  " . implode("\n  ", $improved)
    );
  }

  /**
   * The counter sees literals in declarations and nothing else.
   */
  public function testTheCounterReadsOnlyDeclarationValues(): void {
    $css = <<<'CSS'
      /* color: #fff; padding: 4px; */
      :root { --apex-x: #fff; --apex-y: 4px; }
      @media (min-width: 992px) {
        .a {
          color: #fff;
          padding: 4px 8px;
          margin: var(--apex-space, 12px);
          transition: opacity 0.2s;
          border: 0px solid var(--r-border);
          background: rgb(1 2 3);
        }
      }
      CSS;
    self::assertSame(5, $this->literals($css));
  }

  /**
   * Per-file literal counts for every shipped stylesheet that has any.
   *
   * @return array<string, int>
   *   Repository-relative path => count, sorted by path.
   */
  private function counts(): array {
    $counts = [];
    foreach ($this->files() as $path) {
      $count = $this->literals((string) file_get_contents($path));
      if ($count > 0) {
        $counts[str_replace($this->root() . '/', '', $path)] = $count;
      }
    }
    ksort($counts);

    return $counts;
  }

  /**
   * Literal values in one stylesheet's ordinary declarations.
   *
   * @param string $css
   *   Stylesheet contents.
   *
   * @return int
   *   The number of literals found.
   */
  private function literals(string $css): int {
    $code = (string) preg_replace('#/\*.*?\*/#s', '', $css);
    // A media, supports or container condition is not a declaration.
    $code = (string) preg_replace(
      '/@(?:media|supports|container)[^{]*\{/',
      '{',
      $code
    );
    preg_match_all(
      '/([\w-]+)\s*:\s*([^;{}]+)/',
      $code,
      $matches,
      PREG_SET_ORDER
    );
    $total = 0;
    foreach ($matches as [, $property, $value]) {
      if (str_starts_with($property, '--')) {
        continue;
      }
      // Remove var() calls with their fallbacks, one nesting level deep.
      $value = (string) preg_replace(
        '/var\([^()]*(?:\([^()]*\)[^()]*)*\)/',
        '',
        $value
      );
      foreach (self::PATTERNS as $pattern) {
        $total += preg_match_all($pattern, $value);
      }
    }

    return $total;
  }

  /**
   * Every shipped stylesheet in the graded trees.
   *
   * @return list<string>
   *   Absolute paths, sorted.
   */
  private function files(): array {
    $found = [];
    foreach (self::TREES as $tree) {
      $iterator = self::sourceTreeWalker($this->root() . '/' . $tree);
      foreach ($iterator as $file) {
        if (!$file instanceof \SplFileInfo || !$file->isFile()) {
          continue;
        }
        $path = $file->getPathname();
        if ($file->getExtension() === 'css'
          && !str_contains($path, '/tests/')
          && !str_contains($path, '/scripts/')
          && !str_contains($path, '/node_modules/')
          && !str_contains($path, '/vendor/')) {
          $found[] = $path;
        }
      }
    }
    sort($found);

    return $found;
  }

  /**
   * The repository root.
   *
   * @return string
   *   Absolute path.
   */
  private function root(): string {
    return self::requireMonorepoRoot();
  }

}
