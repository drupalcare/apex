<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit;

use Drupal\Tests\apex\Traits\MonorepoRootTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * No non-ASCII character reaches CSS/JS **code** — comments and t() excepted.
 *
 * DevTools garbling bites an identifier, a selector or a value, something the
 * browser must match or compute. It does not bite a comment the parser
 * discards, nor a string that goes to a translator's catalogue (user-facing
 * copy such as an em dash in `Drupal.t()` is correct typography). So the rule
 * covers code only.
 *
 * "Outside a comment" means this blanks block comments and `//` line comments
 * before looking. It is not a JavaScript tokenizer: a `//` inside a string
 * literal (a URL) would truncate that line early and could hide a violation
 * after it, a false negative, never a false positive.
 *
 * `testTheScannerCanSeeAKnownPositive()` runs the identical scanner over
 * fixtures that do contain each shape, since an empty set and a scanner that
 * read zero files produce the same output.
 */
#[Group('apex')]
final class NonAsciiInCodeDriftTest extends TestCase {

  use MonorepoRootTrait;

  /**
   * Trees graded. Both are this lane's; `apex_author` is not.
   *
   * @var list<string>
   */
  private const TREES = ['modules/apex', 'modules/apex_builder', 'themes'];

  /**
   * Extensions graded — the two the rule names.
   *
   * @var list<string>
   */
  private const EXTENSIONS = ['css', 'js'];

  /**
   * No shipped CSS or JS carries a non-ASCII character in code.
   */
  public function testNoNonAsciiOutsideCommentsAndTranslatableStrings(): void {
    $offenders = [];
    $scanned = 0;

    foreach (self::TREES as $tree) {
      foreach ($this->files($this->root() . '/' . $tree) as $file) {
        $scanned++;
        $body = (string) file_get_contents($file);
        foreach ($this->offendingLines($body) as $line => $text) {
          $relative = substr($file, strlen($this->root()) + 1);
          $offenders[] = $relative . ':' . $line . ': ' . trim($text);
        }
      }
    }

    // An empty scan and a clean tree look identical.
    self::assertGreaterThan(
      100,
      $scanned,
      'The scan read ' . $scanned . ' files, which is too few to be a real '
      . 'sweep of three trees. Fix the traversal before trusting a PASS.'
    );

    self::assertSame(
      [],
      $offenders,
      "Non-ASCII in CSS/JS code (not a comment, not a t()/Drupal.t() string).\n"
      . "Identifiers, selectors and values must be ASCII -- that is what the\n"
      . "rule's own reason, DevTools garbling, actually covers.\n\n"
      . implode("\n", $offenders)
    );
  }

  /**
   * The scanner reports each shape it is supposed to catch.
   *
   * A control: the assertion above is an absence, and a scanner that reads
   * nothing produces the identical result.
   */
  public function testTheScannerCanSeeAKnownPositive(): void {
    $caught = $this->offendingLines(".a { content: '\u{2014}'; }\n");
    self::assertNotSame(
      [],
      $caught,
      'The scanner missed a non-ASCII value in a declaration, so a PASS from '
      . 'it means nothing.'
    );

    $caught = $this->offendingLines("const x = 1;\nlet caf\u{e9} = 2;\n");
    self::assertNotSame(
      [],
      $caught,
      'The scanner missed a non-ASCII identifier.'
    );
  }

  /**
   * The scanner does NOT report the two shapes the rule deliberately allows.
   *
   * The negative half of the control: a scanner that flags everything would
   * pass the test above and still be useless.
   */
  public function testTheScannerAllowsCommentsAndTranslatableStrings(): void {
    self::assertSame(
      [],
      $this->offendingLines("/* Defaults \u{2014} apex.tokens, so it loses. */\n"),
      'A block comment was flagged; comments are explicitly allowed.'
    );

    self::assertSame(
      [],
      $this->offendingLines("// \u{26a0} this is a note.\n"),
      'A line comment was flagged; comments are explicitly allowed.'
    );

    self::assertSame(
      [],
      $this->offendingLines(
        "head.textContent = Drupal.t('Draft ready \u{2014} review');\n"
      ),
      'A Drupal.t() string was flagged. User-facing copy is allowed: an em '
      . 'dash there is correct typography, and it reaches a translator, not '
      . 'a selector.'
    );
  }

  /**
   * Lines carrying a non-ASCII character in code, keyed by 1-indexed line.
   *
   * @param string $body
   *   The file contents.
   *
   * @return array<int, string>
   *   Offending lines, keyed by line number.
   */
  private function offendingLines(string $body): array {
    $stripped = $this->blankComments($body);
    $out = [];

    foreach (explode("\n", $stripped) as $index => $line) {
      if (preg_match('/[^\x00-\x7F]/', $line) !== 1) {
        continue;
      }
      // Translatable strings are the other allowed home. Blank the arguments
      // of t() / Drupal.t() and re-test what is left, so a line that carries
      // BOTH a t() string and a stray selector is still caught.
      $rest = (string) preg_replace(
        '/\b(?:Drupal\.)?t\s*\(\s*([\'"]).*?\1/s',
        't(',
        $line
      );
      if (preg_match('/[^\x00-\x7F]/', $rest) === 1) {
        $out[$index + 1] = $line;
      }
    }

    return $out;
  }

  /**
   * Replace comment bodies with spaces, preserving line numbering.
   *
   * Not a tokenizer (see the class docblock): it can under-report but not
   * over-report.
   *
   * @param string $body
   *   The file contents.
   *
   * @return string
   *   The same text with comment bodies blanked.
   */
  private function blankComments(string $body): string {
    $blank = static fn (array $m): string
      => (string) preg_replace('/[^\n]/', ' ', $m[0]);

    $body = (string) preg_replace_callback('#/\*.*?\*/#s', $blank, $body);

    return (string) preg_replace_callback('#//[^\n]*#', $blank, $body);
  }

  /**
   * Every CSS and JS file under a directory, vendored assets excluded.
   *
   * @param string $dir
   *   Directory to walk.
   *
   * @return list<string>
   *   Absolute file paths.
   */
  private function files(string $dir): array {
    if (!is_dir($dir)) {
      return [];
    }

    $found = [];
    $iterator = new \RecursiveIteratorIterator(
      new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)
    );

    foreach ($iterator as $file) {
      if (!$file instanceof \SplFileInfo || !$file->isFile()) {
        continue;
      }
      $path = $file->getPathname();
      // Third-party assets are not ours to police, and a minified bundle is
      // not code anyone reads in DevTools.
      if (str_contains($path, '/node_modules/')
        || str_contains($path, '/vendor/')
        || str_contains($path, '/assets/vendor/')
        || str_ends_with($path, '.min.css')
        || str_ends_with($path, '.min.js')) {
        continue;
      }
      if (in_array($file->getExtension(), self::EXTENSIONS, TRUE)) {
        $found[] = $path;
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
