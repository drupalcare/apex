<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Every media-feature query in the suite names a value the CSS spec has.
 *
 * `prefers-contrast` accepts `no-preference | less | more | custom`. An
 * invalid media query is computed as `not all`, so a block naming an invalid
 * value is dead CSS that parses fine and never applies.
 *
 * Validity cannot be probed by text round-tripping (CSSOM `mediaText` echoes
 * even a bogus feature name). Negation can: `not (prefers-contrast: banana)`
 * is false because the query is invalid, while a valid value negates true. A
 * probe on a value the browser is currently in needs the raw match instead
 * (`matchMedia(q).matches === true` proves validity).
 *
 * `@media print` is not graded: it is a media type, and an unknown type is
 * treated as not matching without being replaced by `not all`, so the
 * negation probe cannot grade it. The spec defines exactly three types
 * (`all`, `print`, `screen`).
 *
 * Scope is `modules/apex/**`; `apex_builder` has its own copy of this test
 * (separate d.o. project). Comments are stripped before scanning, because
 * docblocks quote invalid values to describe them.
 */
#[Group('apex')]
final class MediaFeatureValueDriftTest extends TestCase {

  /**
   * The values each media feature the suite uses actually accepts.
   *
   * Each feature's values were probed in a browser rather than trusted.
   * `@media print` is a media type and absent (see the class docblock). The
   * bare boolean form, `(prefers-contrast)`, carries nothing to check and is
   * not matched. Dimension features such as `min-width` take a length, so an
   * allowlist is the wrong instrument.
   */
  private const VALID_VALUES = [
    'prefers-contrast' => ['no-preference', 'less', 'more', 'custom'],
    'prefers-reduced-motion' => ['no-preference', 'reduce'],
    'forced-colors' => ['none', 'active'],
    'prefers-color-scheme' => ['light', 'dark'],
  ];

  /**
   * No shipped stylesheet names a value its feature does not have.
   */
  public function testEveryMediaFeatureValueIsReal(): void {
    $bad = [];
    $sites = 0;

    foreach ($this->sourceFiles() as $file) {
      $css = $this->stripComments((string) file_get_contents($file));
      // The feature list derives from the allowlist's keys.
      $names = implode('|', array_map(
        static fn (string $f): string => preg_quote($f, '/'),
        array_keys(self::VALID_VALUES),
      ));
      preg_match_all(
        '/(' . $names . ')\s*:\s*([a-zA-Z-]+)/',
        $css,
        $matches,
        PREG_SET_ORDER | PREG_OFFSET_CAPTURE,
      );

      foreach ($matches as $match) {
        $sites++;
        $feature = $match[1][0];
        $value = $match[2][0];
        if (in_array($value, self::VALID_VALUES[$feature], TRUE)) {
          continue;
        }
        $line = substr_count(substr($css, 0, (int) $match[0][1]), "\n") + 1;
        $bad[] = $this->relative($file) . ':' . $line
          . ' -> ' . $feature . ': "' . $value . '"';
      }
    }

    // Control: "nothing is invalid" also passes on a scan that read no files.
    // The floor sits well under the real count.
    $this->assertGreaterThanOrEqual(
      400,
      $sites,
      'Expected at least 400 media-feature query sites in modules/apex. The '
      . 'suite uses roughly 450 across four features. A smaller number means '
      . 'this scan is looking in the wrong place, not that the suite dropped '
      . 'its accessibility overrides.',
    );

    $this->assertSame([], $bad, sprintf(
      "%d media quer(ies) name a value their feature does not have. "
      . "Media Queries 4 is explicit: an unknown feature name or value "
      . "\"results in the value unknown\", and such a query \"must be "
      . "replaced with not all\" -- so the block never applies.\n  %s",
      count($bad),
      implode("\n  ", $bad),
    ));
  }

  /**
   * Comment stripping removes prose without eating the rules beside it.
   *
   * A too-greedy `stripComments()` would make the test above scan nothing
   * and pass.
   */
  public function testCommentStrippingKeepsRealRules(): void {
    $sample = <<<'CSS'
    /* A comment mentioning prefers-contrast: high, which is prose. */
    @media (prefers-contrast: more) {
      .a { color: red; }
    }
    CSS;

    $stripped = $this->stripComments($sample);

    $this->assertStringNotContainsString('high', $stripped);
    $this->assertStringContainsString('prefers-contrast: more', $stripped);
  }

  /**
   * CSS with its comments removed, so prose is never graded as a rule.
   *
   * @param string $css
   *   The file contents.
   *
   * @return string
   *   The same string with every comment replaced by newline-preserving
   *   whitespace, so reported line numbers stay true.
   */
  private function stripComments(string $css): string {
    return (string) preg_replace_callback(
      '#/\*.*?\*/#s',
      static fn (array $m): string
        => str_repeat("\n", substr_count($m[0], "\n")),
      $css,
    );
  }

  /**
   * Every stylesheet the suite ships.
   *
   * Excludes `tests/`, where a fixture may hold a deliberately broken query,
   * and `node_modules/`, which is not ours.
   *
   * @return list<string>
   *   Absolute paths.
   */
  private function sourceFiles(): array {
    $root = dirname(__DIR__, 3);
    $found = [];

    $iterator = new \RecursiveIteratorIterator(
      new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS),
    );
    foreach ($iterator as $file) {
      if (!$file instanceof \SplFileInfo || !$file->isFile()) {
        continue;
      }
      $path = $file->getPathname();
      if (str_contains($path, '/tests/') || str_contains($path, '/node_modules/')) {
        continue;
      }
      if (str_ends_with($path, '.css')) {
        $found[] = $path;
      }
    }

    return $found;
  }

  /**
   * A path relative to the suite root, for readable failure messages.
   *
   * @param string $file
   *   The absolute path.
   *
   * @return string
   *   The relative path.
   */
  private function relative(string $file): string {
    return str_replace(dirname(__DIR__, 3) . '/', '', $file);
  }

}
