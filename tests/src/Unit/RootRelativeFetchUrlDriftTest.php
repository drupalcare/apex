<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * No JS fetch() takes a hard-coded root-relative URL.
 *
 * `fetch('/session/token')` resolves against the host, not the Drupal base
 * path, so on a site installed in a subdirectory (`example.com/drupal/`) it
 * requests `example.com/session/token` and fails. Build the URL with
 * `Drupal.url('session/token')`, which prefixes `drupalSettings.path.baseUrl`
 * and the path prefix - as apex_color_editor/js/live-editor.js already does.
 *
 * KNOWN_OFFENDERS is empty. Its one entry (Plan B class 3, batch B2) left
 * with the apex_schemes rule enable/disable feature it named, which was
 * deleted (docs/planning/plans/PLAN-D-DELETE-SCHEME-RULE-OPERATIONS.md). The
 * roster stays so a future exception has to be named, and it only shrinks:
 * an entry that no longer offends fails, so it cannot outlive its fix.
 *
 * The scan is line-based and only sees a string literal written as fetch()'s
 * first argument on the same line. Known gaps, not detected: a URL held in a
 * variable or constant (`const url = '/x'; fetch(url)`), a literal on the
 * line after `fetch(`, and `new Request('/x')` or XMLHttpRequest.open().
 */
#[Group('apex')]
final class RootRelativeFetchUrlDriftTest extends TestCase {

  /**
   * Directory names never walked: vendored code and the other lane's module.
   *
   * @var list<string>
   */
  private const EXCLUDED_DIRS = ['node_modules', 'apex_widgets'];

  /**
   * A fetch() whose first argument is a string literal starting with one `/`.
   *
   * `//host` (protocol-relative) is a different defect and is not matched.
   */
  private const PATTERN = '/\bfetch\s*\(\s*([\'"`])\/(?!\/)/';

  /**
   * Measured 2026-10-10: 6 fetch( call sites; the floor proves the walk.
   */
  private const MINIMUM_FETCH_CALLS = 5;

  /**
   * Root-relative fetch() sites today, as "suite-relative path:line".
   *
   * @var array<string, string>
   */
  private const KNOWN_OFFENDERS = [];

  /**
   * Every root-relative fetch() is on the roster, and the roster is current.
   */
  public function testNoRootRelativeFetchUrl(): void {
    $root = dirname(__DIR__, 3);
    $found = [];
    $calls = 0;

    foreach ($this->jsFiles($root) as $path) {
      $relative = substr($path, strlen($root) + 1);
      $result = $this->scan((string) file_get_contents($path));
      $calls += $result['calls'];
      foreach ($result['lines'] as $line) {
        $found[] = $relative . ':' . $line;
      }
    }

    self::assertGreaterThanOrEqual(
      self::MINIMUM_FETCH_CALLS,
      $calls,
      'Only ' . $calls . ' fetch( call sites were found; 6 were measured on '
      . '2026-10-10. Fix the walk before trusting a PASS.'
    );

    self::assertSame(
      [],
      array_values(array_diff($found, array_keys(self::KNOWN_OFFENDERS))),
      "A fetch() takes a hard-coded root-relative URL, which breaks every\n"
      . "site installed in a subdirectory. Use Drupal.url('path') instead.\n"
      . "Do not add it to KNOWN_OFFENDERS: that roster only shrinks.\n"
    );

    self::assertSame(
      [],
      array_values(array_diff(array_keys(self::KNOWN_OFFENDERS), $found)),
      "KNOWN_OFFENDERS lists a site that no longer offends (fixed, moved or\n"
      . "deleted). Remove the entry in the same commit as the fix.\n"
    );
  }

  /**
   * The detector catches a planted offender and passes the correct forms.
   */
  public function testDetectorSeparatesRootRelativeFromBuiltUrls(): void {
    $planted = [
      "fetch('/session/token', { credentials: 'same-origin' });",
      'window.fetch("/apex/api/x");',
      'fetch( `/apex/${id}` );',
    ];
    foreach ($planted as $source) {
      self::assertSame(
        [1],
        $this->scan($source)['lines'],
        'The planted offender was not caught: ' . $source
      );
    }

    $correct = [
      "fetch(Drupal.url('session/token'));",
      'fetch(url, { method: \'POST\' });',
      "fetch('//cdn.example.com/x.json');",
      "// fetch('/session/token') in a comment.",
      " * Calls fetch('/session/token') in a docblock.",
    ];
    foreach ($correct as $source) {
      self::assertSame(
        [],
        $this->scan($source)['lines'],
        'A correct or commented form was flagged: ' . $source
      );
    }
  }

  /**
   * Find root-relative fetch() lines in one source.
   *
   * Comment lines (`//`, `/*`, ` *`) are skipped; that is the only comment
   * form in the suite's JS that names a fetch URL.
   *
   * @param string $source
   *   The JS source.
   *
   * @return array{calls: int, lines: list<int>}
   *   The number of fetch( call sites, and the 1-based offending lines.
   */
  private function scan(string $source): array {
    $calls = 0;
    $lines = [];
    foreach (explode("\n", $source) as $index => $line) {
      $trimmed = ltrim($line);
      if (str_starts_with($trimmed, '//') || str_starts_with($trimmed, '*')
        || str_starts_with($trimmed, '/*')) {
        continue;
      }
      $calls += preg_match_all('/\bfetch\s*\(/', $line);
      if (preg_match(self::PATTERN, $line)) {
        $lines[] = $index + 1;
      }
    }

    return ['calls' => $calls, 'lines' => $lines];
  }

  /**
   * Every JS file under the suite, minus excluded and minified files.
   *
   * @param string $root
   *   The suite root.
   *
   * @return list<string>
   *   Absolute paths, sorted.
   */
  private function jsFiles(string $root): array {
    $files = [];
    $iterator = new \RecursiveIteratorIterator(
      new \RecursiveCallbackFilterIterator(
        new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS),
        static fn (\SplFileInfo $file): bool => !($file->isDir()
          && in_array($file->getFilename(), self::EXCLUDED_DIRS, TRUE))
      )
    );
    foreach ($iterator as $file) {
      $name = $file->getFilename();
      if (str_ends_with($name, '.js') && !str_ends_with($name, '.min.js')) {
        $files[] = $file->getPathname();
      }
    }
    sort($files);

    return $files;
  }

}
