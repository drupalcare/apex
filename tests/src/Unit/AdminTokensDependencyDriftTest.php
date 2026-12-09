<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Every stylesheet reading --apex-admin- depends on apex/admin-tokens.
 *
 * `apex-admin-tokens.css` declares the `--apex-admin-*` palette and the
 * border, radius, space and duration scales. A `var(--apex-admin-*)` read on
 * a page that never loaded `apex/admin-tokens` computes as if unset, silently.
 *
 * Scope is `modules/apex/**` only. A stylesheet ships either as a
 * `*.libraries.yml` `css:` entry or as an SDC component's own stylesheet
 * described by `libraryOverrides:` in its `*.component.yml`
 * (`apex_schemes:picker`); both are resolved here.
 *
 * It does not `use AdminCssRosterTrait`: in a git-worktree, a PSR-4 class
 * reached through the composer autoloader resolves to the main checkout's
 * copy, so the trait's `suiteRoot()` would grade the wrong tree. This class
 * keeps its own path helpers so `__DIR__` resolves from where PHPUnit loaded
 * this file.
 */
#[Group('apex')]
final class AdminTokensDependencyDriftTest extends TestCase {

  /**
   * The library every consumer must depend on.
   */
  private const TOKENS_LIBRARY = 'apex/admin-tokens';

  /**
   * The file that DEFINES the tokens, excluded as its own consumer.
   */
  private const TOKENS_FILE_SUFFIX = 'css/admin/apex-admin-tokens.css';

  /**
   * A file known to read the tokens, used as the positive control.
   */
  private const KNOWN_CONSUMER_SUFFIX
    = 'modules/apex_social/css/admin/admin-social.css';

  /**
   * Every `--apex-admin-` reader's library depends on apex/admin-tokens.
   */
  public function testEveryAdminTokenConsumerDeclaresTheDependency(): void {
    $consumers = $this->cssFilesReadingAdminTokens();
    $violations = [];

    foreach ($consumers as $file) {
      $deps = $this->dependenciesFor($file);
      if ($deps === NULL) {
        $violations[] = $this->relativeToSuite($file)
          . ': no *.libraries.yml or *.component.yml declaration found for '
          . 'this stylesheet, so it cannot be proved to load apex/admin-tokens.';
        continue;
      }
      if (!in_array(self::TOKENS_LIBRARY, $deps, TRUE)) {
        $violations[] = $this->relativeToSuite($file)
          . ' reads var(--apex-admin-*) but its library/component does not '
          . 'depend on ' . self::TOKENS_LIBRARY . '.';
      }
    }

    $this->assertSame([], $violations, sprintf(
      "%d stylesheet(s) read --apex-admin-* without their library "
      . "declaring apex/admin-tokens as a dependency (B7-E). A token used "
      . "where the tokens file is not loaded renders differently.\n  %s",
      count($violations),
      implode("\n  ", $violations),
    ));
  }

  /**
   * The scan finds a real, known consumer.
   *
   * An empty list must mean clean, never "found nothing".
   */
  public function testScanFindsAKnownConsumer(): void {
    $found = array_filter(
      $this->cssFilesReadingAdminTokens(),
      fn (string $file): bool => str_ends_with($file, self::KNOWN_CONSUMER_SUFFIX),
    );

    $this->assertNotEmpty(
      $found,
      self::KNOWN_CONSUMER_SUFFIX . ' reads var(--apex-admin-border) and '
      . 'var(--apex-admin-bg). If the scan cannot see it, "no violations" '
      . 'proves nothing.',
    );
  }

  /**
   * The definer itself is excluded from the consumer scan.
   *
   * It declares the tokens, it does not consume them, and it has no library
   * to depend on itself.
   */
  public function testTheDefinerFileIsNotTreatedAsAConsumer(): void {
    $found = array_filter(
      $this->cssFilesReadingAdminTokens(),
      fn (string $file): bool => str_ends_with($file, self::TOKENS_FILE_SUFFIX),
    );

    $this->assertSame(
      [],
      array_values($found),
      'apex-admin-tokens.css itself was scanned as a consumer of its own '
      . 'tokens; the exclusion regressed.',
    );
  }

  /**
   * The YAML-light parser finds a real dependency in a real fixture.
   */
  public function testDependencyParserReadsARealFile(): void {
    $deps = $this->dependenciesFor(
      $this->suiteRoot() . '/modules/apex_social/css/admin/admin-social.css',
    );

    $this->assertNotNull($deps);
    $this->assertContains(self::TOKENS_LIBRARY, $deps);
  }

  /**
   * Every CSS file with a var(--apex-admin-) read, minus the definer.
   *
   * @return list<string>
   *   Absolute paths.
   */
  private function cssFilesReadingAdminTokens(): array {
    $found = [];
    foreach ($this->cssSourceFiles() as $file) {
      if (str_ends_with($file, self::TOKENS_FILE_SUFFIX)) {
        continue;
      }
      $css = $this->stripCssComments((string) file_get_contents($file));
      if (preg_match('/var\(\s*--apex-admin-/', $css) === 1) {
        $found[] = $file;
      }
    }
    sort($found);

    return $found;
  }

  /**
   * The `dependencies:` list for whichever library ships a CSS file.
   *
   * @param string $cssFile
   *   Absolute path to the stylesheet.
   *
   * @return list<string>|null
   *   The dependency strings, or NULL when no declaration was found at all.
   */
  private function dependenciesFor(string $cssFile): ?array {
    $componentDeps = $this->componentDependenciesFor($cssFile);
    if ($componentDeps !== NULL) {
      return $componentDeps;
    }

    foreach ($this->libraryFiles() as $ymlPath) {
      $moduleDir = dirname($ymlPath);
      foreach ($this->libraryStanzas($ymlPath) as $stanza) {
        foreach ($stanza['css'] as $relative) {
          if ($moduleDir . '/' . $relative === $cssFile) {
            return $stanza['dependencies'];
          }
        }
      }
    }

    return NULL;
  }

  /**
   * The `libraryOverrides.dependencies` for an SDC component's own CSS.
   *
   * @param string $cssFile
   *   Absolute path to the stylesheet.
   *
   * @return list<string>|null
   *   The dependency strings, or NULL when the file is not an SDC
   *   component's own directory stylesheet.
   */
  private function componentDependenciesFor(string $cssFile): ?array {
    $dir = dirname($cssFile);
    $base = basename($cssFile, '.css');
    $componentYml = $dir . '/' . $base . '.component.yml';
    if (!is_file($componentYml)) {
      return NULL;
    }

    $lines = explode("\n", (string) file_get_contents($componentYml));
    $inOverrides = FALSE;
    $inDeps = FALSE;
    $deps = [];
    foreach ($lines as $line) {
      if (preg_match('/^libraryOverrides:\s*$/', $line) === 1) {
        $inOverrides = TRUE;
        continue;
      }
      if (!$inOverrides) {
        continue;
      }
      // A new top-level (column 0) key ends the libraryOverrides block.
      if (preg_match('/^\S/', $line) === 1) {
        break;
      }
      if (preg_match('/^\s+dependencies:\s*$/', $line) === 1) {
        $inDeps = TRUE;
        continue;
      }
      if ($inDeps) {
        // A comment line inside the list does not end it.
        if (trim($line) === '' || str_starts_with(trim($line), '#')) {
          continue;
        }
        if (preg_match('/^\s+-\s+(\S+)\s*$/', $line, $m) === 1) {
          $deps[] = $m[1];
          continue;
        }
        $inDeps = FALSE;
      }
    }

    return $deps;
  }

  /**
   * Every top-level library stanza in one `*.libraries.yml`.
   *
   * @param string $ymlPath
   *   Absolute path to the library file.
   *
   * @return list<array{css: list<string>, dependencies: list<string>}>
   *   One entry per declared library.
   */
  private function libraryStanzas(string $ymlPath): array {
    $stanzas = [];
    $css = [];
    $deps = [];
    $inDeps = FALSE;
    $started = FALSE;

    $lines = explode("\n", (string) file_get_contents($ymlPath));
    $lines[] = 'end-of-file:';
    foreach ($lines as $line) {
      if (preg_match('/^([A-Za-z0-9_.-]+):\s*$/', $line) === 1) {
        if ($started) {
          $stanzas[] = ['css' => $css, 'dependencies' => $deps];
        }
        $css = [];
        $deps = [];
        $inDeps = FALSE;
        $started = TRUE;
        continue;
      }
      if (!$started) {
        continue;
      }
      if (preg_match('/^\s+([\w.\/-]+\.css):/', $line, $m) === 1) {
        $css[] = $m[1];
        $inDeps = FALSE;
        continue;
      }
      if (preg_match('/^\s+dependencies:\s*$/', $line) === 1) {
        $inDeps = TRUE;
        continue;
      }
      if ($inDeps) {
        // A comment line inside the list does not end it.
        if (trim($line) === '' || str_starts_with(trim($line), '#')) {
          continue;
        }
        if (preg_match('/^\s+-\s+(\S+)\s*$/', $line, $m) === 1) {
          $deps[] = $m[1];
          continue;
        }
        $inDeps = FALSE;
      }
    }

    return $stanzas;
  }

  /**
   * Every `*.libraries.yml` the suite ships.
   *
   * @return list<string>
   *   Absolute paths.
   */
  private function libraryFiles(): array {
    return $this->scanSuite(
      static fn (string $path): bool => str_ends_with($path, '.libraries.yml'),
    );
  }

  /**
   * Every stylesheet the suite ships.
   *
   * Self-contained rather than via `AdminCssRosterTrait` -- see the class
   * docblock.
   *
   * @return list<string>
   *   Absolute paths, sorted.
   */
  private function cssSourceFiles(): array {
    $found = $this->scanSuite(
      static fn (string $path): bool => str_ends_with($path, '.css'),
    );
    sort($found);

    return $found;
  }

  /**
   * Every file under the suite root a predicate accepts.
   *
   * @param callable(string): bool $accept
   *   Predicate applied to each absolute path.
   *
   * @return list<string>
   *   Absolute paths.
   */
  private function scanSuite(callable $accept): array {
    $found = [];
    $iterator = new \RecursiveIteratorIterator(
      new \RecursiveDirectoryIterator(
        $this->suiteRoot(),
        \FilesystemIterator::SKIP_DOTS,
      ),
    );

    foreach ($iterator as $file) {
      if (!$file instanceof \SplFileInfo || !$file->isFile()) {
        continue;
      }
      $path = $file->getPathname();
      if (str_contains($path, '/tests/')) {
        continue;
      }
      if (str_contains($path, '/node_modules/')) {
        continue;
      }
      if ($accept($path)) {
        $found[] = $path;
      }
    }

    return $found;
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
  private function stripCssComments(string $css): string {
    return (string) preg_replace_callback(
      '#/\*.*?\*/#s',
      static fn (array $m): string
        => str_repeat("\n", substr_count($m[0], "\n")),
      $css,
    );
  }

  /**
   * The `modules/apex` root this test grades.
   *
   * @return string
   *   Absolute path.
   */
  private function suiteRoot(): string {
    return dirname(__DIR__, 3);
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
  private function relativeToSuite(string $file): string {
    return str_replace($this->suiteRoot() . '/', '', $file);
  }

}
