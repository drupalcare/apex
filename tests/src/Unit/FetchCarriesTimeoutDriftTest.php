<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Every JS fetch() carries a signal that times out.
 *
 * A request the server never answers never settles, so `.finally()` never
 * runs: apex_color_editor's Save button stayed disabled with a spinner, and
 * apex_form's memoized logo request blocked every later editor from retrying
 * (docs/planning/plans/PLAN-SWEEP-B.md, C13). The rule is requirement 4 of
 * "Fetch discipline" in docs/requirements/javascript.md.
 *
 * A fetch() passes when its options carry `signal` and that signal either
 * contains `AbortSignal.timeout(` inline, or is a name whose definition in
 * the same file does, directly or through one function it calls (the
 * live-editor helper returns the combined signal from a destructured call).
 *
 * KNOWN_OFFENDERS is empty and only shrinks: an entry that no longer offends
 * fails, so it cannot outlive its fix.
 *
 * Known gaps, not detected: a fetch() whose options object is built in a
 * variable (`fetch(url, opts)`), `new Request()`, XMLHttpRequest, and a
 * definition in another file. Names are resolved across the whole file, not
 * the enclosing scope, so a bare `fetch(u, { signal })` whose own `signal` is
 * untimed passes when another `signal` in the file is timed. The scanner reads the call's text, so a
 * timeout written inside a string or a comment in that call would pass.
 */
#[Group('apex')]
final class FetchCarriesTimeoutDriftTest extends TestCase {

  /**
   * Directory names never walked: vendored code and the other lane's module.
   *
   * @var list<string>
   */
  private const EXCLUDED_DIRS = ['node_modules', 'apex_widgets'];

  /**
   * Measured 2026-10-16: 6 fetch( call sites; the floor proves the walk.
   */
  private const MINIMUM_FETCH_CALLS = 6;

  /**
   * How many function calls deep a signal's definition is followed.
   */
  private const MAX_DEPTH = 2;

  /**
   * Fetch calls without a timed signal today, as "relative path:line".
   *
   * @var array<string, string>
   */
  private const KNOWN_OFFENDERS = [];

  /**
   * Every fetch() under the suite carries a timed signal.
   */
  public function testEveryFetchCarriesATimeout(): void {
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
      . '2026-10-16. Fix the walk before trusting a PASS.'
    );

    self::assertSame(
      [],
      array_values(array_diff($found, array_keys(self::KNOWN_OFFENDERS))),
      "A fetch() has no signal that times out, so a hung request never\n"
      . "settles. Pass AbortSignal.any([controller.signal,\n"
      . "AbortSignal.timeout(FETCH_TIMEOUT_MS)]) (docs/requirements/javascript.md,\n"
      . "Fetch discipline, requirement 4). Do not add it to KNOWN_OFFENDERS.\n"
    );

    self::assertSame(
      [],
      array_values(array_diff(array_keys(self::KNOWN_OFFENDERS), $found)),
      "KNOWN_OFFENDERS lists a site that no longer offends. Remove the entry\n"
      . "in the same commit as the fix.\n"
    );
  }

  /**
   * The detector catches planted offenders and passes the compliant forms.
   */
  public function testDetectorSeparatesTimedFromUntimedSignals(): void {
    $planted = [
      'bare controller signal' => "const controller = new AbortController();\n"
      . "fetch(url, { signal: controller.signal });",
      'controller signal beside a timed helper' => "function make(){const c = new "
      . "AbortController();return {c, signal: AbortSignal.any([c.signal, "
      . "AbortSignal.timeout(MS)])};}\nconst { c, signal } = make();\n"
      . "fetch(u, { signal: c.signal });",
      'no signal at all' => "fetch(url, { credentials: 'same-origin' });",
      'no options' => 'fetch(url);',
      'untimed helper' => "const make = () => new AbortController().signal;\n"
      . "fetch(url, {\n  signal: make(),\n});",
    ];
    foreach ($planted as $label => $source) {
      self::assertNotSame(
        [],
        $this->scan($source)['lines'],
        'The planted offender was not caught: ' . $label
      );
    }

    $correct = [
      'inline any + timeout' => "fetch(url, {\n  signal: AbortSignal.any([c.signal, "
      . "AbortSignal.timeout(MS)]),\n});",
      'helper call' => "const withTimeout = (s) =>\n  AbortSignal.any([s, "
      . "AbortSignal.timeout(MS)]);\nfetch(url, { signal: withTimeout(p.signal) });",
      'destructured from a helper' => "function make() {\n  const c = new "
      . "AbortController();\n  return { c, signal: AbortSignal.any([c.signal, "
      . "AbortSignal.timeout(MS)]) };\n}\nconst { c, signal } = make();\n"
      . "fetch(url, {\n  method: 'GET',\n  signal,\n});",
      'commented fetch' => "// fetch(url) in a comment.\n * fetch(url) in a docblock.",
    ];
    foreach ($correct as $label => $source) {
      self::assertSame(
        [],
        $this->scan($source)['lines'],
        'A compliant or commented form was flagged: ' . $label
      );
    }
  }

  /**
   * Find fetch() calls without a timed signal in one source.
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
    $offset = 0;
    foreach (explode("\n", $source) as $index => $line) {
      $trimmed = ltrim($line);
      $isComment = str_starts_with($trimmed, '//') || str_starts_with($trimmed, '*')
        || str_starts_with($trimmed, '/*');
      if (!$isComment && preg_match_all('/\bfetch\s*\(/', $line, $matches, PREG_OFFSET_CAPTURE)) {
        foreach ($matches[0] as [$text, $column]) {
          $calls++;
          $open = $offset + $column + strlen($text) - 1;
          $call = $this->balanced($source, $open);
          if (!$this->hasTimedSignal($call, $source)) {
            $lines[] = $index + 1;
          }
        }
      }
      $offset += strlen($line) + 1;
    }

    return ['calls' => $calls, 'lines' => array_values(array_unique($lines))];
  }

  /**
   * Whether a fetch() call's text carries a timed signal.
   *
   * @param string $call
   *   The call's argument text, parentheses included.
   * @param string $source
   *   The whole file, where names are resolved.
   *
   * @return bool
   *   TRUE when the signal is, or resolves to, an AbortSignal.timeout().
   */
  private function hasTimedSignal(string $call, string $source): bool {
    // The `signal` key: not a `.signal` property read, and followed by `:`
    // (an expression) or by `,` / `}` / a newline (shorthand).
    if (!preg_match('/(?<![.\w$])signal\s*([:,}\n])/', $call, $match, PREG_OFFSET_CAPTURE)) {
      return FALSE;
    }
    $expression = 'signal';
    if ($match[1][0] === ':') {
      $expression = $this->value($call, $match[1][1] + 1);
    }
    if (str_contains($expression, 'AbortSignal.timeout(')) {
      return TRUE;
    }
    // A bare `<name>.signal` is the controller's own signal, never the timed
    // one: do not resolve `<name>` (a destructured call elsewhere in the file
    // would make it look compliant).
    if (preg_match('/^\s*[A-Za-z_$][\w$]*\.signal\s*$/', $expression)) {
      return FALSE;
    }
    if (!preg_match('/^\s*([A-Za-z_$][\w$]*)/', $expression, $name)) {
      return FALSE;
    }

    return $this->resolvesToTimeout($name[1], $source, 0);
  }

  /**
   * An object property's value: to `,` or `}` at depth 0.
   *
   * @param string $text
   *   The object text.
   * @param int $start
   *   Offset just after the property's `:`.
   *
   * @return string
   *   The value expression.
   */
  private function value(string $text, int $start): string {
    $depth = 0;
    $length = strlen($text);
    for ($i = $start; $i < $length; $i++) {
      $char = $text[$i];
      if ($char === '(' || $char === '[' || $char === '{') {
        $depth++;
      }
      elseif ($char === ')' || $char === ']' || $char === '}') {
        if ($depth === 0) {
          break;
        }
        $depth--;
      }
      elseif ($char === ',' && $depth === 0) {
        break;
      }
    }

    return substr($text, $start, $i - $start);
  }

  /**
   * Whether a name's definition contains AbortSignal.timeout(.
   *
   * @param string $name
   *   A variable or function name.
   * @param string $source
   *   The whole file.
   * @param int $depth
   *   How many calls have already been followed.
   *
   * @return bool
   *   TRUE when the definition, or one function it calls, has a timeout.
   */
  private function resolvesToTimeout(string $name, string $source, int $depth): bool {
    $quoted = preg_quote($name, '/');
    $patterns = [
      '/\bfunction\s+' . $quoted . '\s*\(/',
      '/\b(?:const|let|var)\s+' . $quoted . '\s*=/',
      '/\b(?:const|let|var)\s*\{[^}]*\b' . $quoted . '\b[^}]*\}\s*=/',
    ];
    foreach ($patterns as $pattern) {
      if (!preg_match_all($pattern, $source, $found, PREG_OFFSET_CAPTURE)) {
        continue;
      }
      foreach ($found[0] as [, $start]) {
        $definition = $this->statement($source, $start);
        if (str_contains($definition, 'AbortSignal.timeout(')) {
          return TRUE;
        }
        if ($depth >= self::MAX_DEPTH) {
          continue;
        }
        $body = (string) preg_replace('/^[^=(]*[=(]/', '', $definition, 1);
        preg_match_all('/\b([A-Za-z_$][\w$]*)\s*\(/', $body, $callees);
        foreach (array_unique($callees[1]) as $callee) {
          if ($callee !== $name && $this->resolvesToTimeout($callee, $source, $depth + 1)) {
            return TRUE;
          }
        }
      }
    }

    return FALSE;
  }

  /**
   * The text of a balanced bracket group starting at an opening bracket.
   *
   * @param string $source
   *   The source.
   * @param int $open
   *   Offset of the opening bracket.
   *
   * @return string
   *   The group, brackets included; the rest of the source if unbalanced.
   */
  private function balanced(string $source, int $open): string {
    $depth = 0;
    $length = strlen($source);
    for ($i = $open; $i < $length; $i++) {
      $char = $source[$i];
      if ($char === '(' || $char === '[' || $char === '{') {
        $depth++;
      }
      elseif ($char === ')' || $char === ']' || $char === '}') {
        $depth--;
        if ($depth === 0) {
          return substr($source, $open, $i - $open + 1);
        }
      }
    }

    return substr($source, $open);
  }

  /**
   * One declaration statement: to `;` at depth 0, or a function's body.
   *
   * @param string $source
   *   The source.
   * @param int $start
   *   Offset of the declaration keyword.
   *
   * @return string
   *   The statement text.
   */
  private function statement(string $source, int $start): string {
    $depth = 0;
    $length = strlen($source);
    $isFunction = str_starts_with(substr($source, $start, 9), 'function');
    for ($i = $start; $i < $length; $i++) {
      $char = $source[$i];
      if ($char === '(' || $char === '[' || $char === '{') {
        $depth++;
      }
      elseif ($char === ')' || $char === ']' || $char === '}') {
        $depth--;
        if ($isFunction && $depth === 0 && $char === '}') {
          return substr($source, $start, $i - $start + 1);
        }
      }
      elseif ($char === ';' && $depth === 0) {
        return substr($source, $start, $i - $start + 1);
      }
    }

    return substr($source, $start);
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
