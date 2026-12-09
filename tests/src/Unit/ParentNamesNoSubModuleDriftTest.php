<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit;

use Drupal\Tests\apex\Traits\MonorepoRootTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * The parent module's shipped code names no sub-module.
 *
 * The parent owns contracts, registries and discovery; sub-modules own
 * feature behavior and reach the parent through DI. A parent that names a
 * sub-module in code knows something only that sub-module should know (file
 * layout, service ids, settings), and that knowledge rots silently because
 * the sub-module's tests do not look at the parent.
 * `docs/architecture/PARENT_SUBMODULE_DRUPAL_CORE.md` states it as "no
 * hardcoded lists of optional modules in the core code". For example, a
 * sub-module's early-load stylesheet is a flag its library declares
 * (`apex_load_early: true` in `apex_font.libraries.yml`) which the parent
 * honours for any sub-module, rather than a path the parent skips.
 *
 * Graded: every shipped file under `modules/apex` outside
 * `modules/apex/modules/`, with comments removed (a comment explaining which
 * sub-module uses a contract is documentation, not coupling). Not graded:
 * `tests/`, `scripts/` (export-ignored), `recipes/` (a recipe's job is to list
 * modules) and `.gitlab-ci.yml`.
 *
 * One declared exception lives in ::EXEMPT with its reason;
 * ::testEveryExemptionStillMatches() fails when it stops matching.
 */
#[Group('apex')]
final class ParentNamesNoSubModuleDriftTest extends TestCase {

  use MonorepoRootTrait;

  /**
   * Graded file extensions.
   *
   * @var list<string>
   */
  private const EXTENSIONS = [
    'php',
    'module',
    'install',
    'inc',
    'yml',
    'twig',
    'js',
    'css',
  ];

  /**
   * Path fragments that are not graded; see the class docblock for why.
   *
   * @var list<string>
   */
  private const SKIP = [
    '/modules/apex/modules/',
    '/tests/',
    '/scripts/',
    '/recipes/',
    '/node_modules/',
    '/vendor/',
    '/.gitlab-ci.yml',
  ];

  /**
   * Allowed mentions: repository-relative path => [name, reason].
   *
   * @var array<string, array{0: string, 1: string}>
   */
  private const EXEMPT = [
    'modules/apex/src/Event/ApexThemeSettingsEvents.php' => [
      'apex_theme_settings',
      'Event NAMES in a contract the parent owns. The strings are namespaced '
      . 'to the sub-module that dispatches them '
      . '(ApexThemeSettingsFormAlterHooks), and the parent neither loads nor '
      . 'calls anything from it -- rule 24 puts contracts in the parent.',
    ],
  ];

  /**
   * No graded parent file names a sub-module outside the exemptions.
   */
  public function testTheParentNamesNoSubModule(): void {
    $names = $this->subModules();
    self::assertGreaterThanOrEqual(
      35,
      count($names),
      'Only ' . count($names) . ' sub-modules were discovered, against 40 '
      . 'when this test was written. The discovery is broken, and every '
      . 'absence below would be true of a shorter list.'
    );

    $found = [];
    $graded = 0;
    foreach ($this->files() as $path) {
      $graded++;
      $relative = $this->relative($path);
      $exempt = self::EXEMPT[$relative][0] ?? NULL;
      $code = $this->stripComments((string) file_get_contents($path), $path);
      foreach ($this->mentions($code, $names) as [$line, $name]) {
        if ($name !== $exempt) {
          $found[] = $relative . ':' . $line . '  ' . $name;
        }
      }
    }

    self::assertGreaterThanOrEqual(
      50,
      $graded,
      "Only {$graded} parent files were graded. The walk is broken."
    );
    self::assertSame(
      [],
      $found,
      sprintf(
        "The parent module names %d sub-module(s) in shipped code.\n\n"
        . "Rule 24: the parent must not know a sub-module's paths, service "
        . "ids or settings. Give the parent a contract the sub-module fills "
        . "(a tagged service, an event, a library flag such as "
        . "apex_load_early) instead of naming it. If the mention is a "
        . "contract the parent genuinely owns, add it to EXEMPT with the "
        . "reason.\n\n  %s",
        count($found),
        implode("\n  ", $found)
      )
    );
  }

  /**
   * Each exemption still names what it says, so the list cannot go stale.
   */
  public function testEveryExemptionStillMatches(): void {
    $names = $this->subModules();
    foreach (self::EXEMPT as $relative => [$name, $reason]) {
      self::assertContains($name, $names, "{$name} is no longer a sub-module.");
      $path = $this->root() . '/' . $relative;
      self::assertFileExists($path);
      $code = $this->stripComments((string) file_get_contents($path), $path);
      self::assertNotSame(
        [],
        $this->mentions($code, [$name]),
        "{$relative} no longer names {$name}; delete its exemption ({$reason})."
      );
    }
  }

  /**
   * The scanner reports a sub-module named in code and ignores a comment.
   */
  public function testTheScannerSeesCodeAndIgnoresComments(): void {
    $names = ['apex_font', 'apex_font_extra'];

    // The measured violation, in shape.
    $php = "<?php\n// apex_font is mentioned in a comment only.\n"
      . "if (str_contains(\$p, 'apex_font/assets/css/base/')) {}\n";
    self::assertSame(
      [[3, 'apex_font']],
      $this->mentions($this->stripComments($php, 'x.php'), $names),
      'The scanner must report the code mention on line 3 and nothing from '
      . 'the comment on line 2.'
    );

    // The longest name wins, and a docblock is ignored.
    $php = "<?php\n/**\n * apex_font_extra.\n */\n\$x = 'apex_font_extra.y';\n";
    self::assertSame(
      [[5, 'apex_font_extra']],
      $this->mentions($this->stripComments($php, 'x.php'), $names)
    );

    // A name inside a longer identifier is not a mention.
    self::assertSame(
      [],
      $this->mentions("\$apex_fonts = 1;\n", ['apex_font'])
    );

    // YAML, CSS and Twig comments are stripped; line numbers survive.
    $yml = "# apex_font\nkey: '@apex_font.service' # apex_font\n";
    self::assertSame(
      [[2, 'apex_font']],
      $this->mentions($this->stripComments($yml, 'x.yml'), $names)
    );
    $css = "/* apex_font\n apex_font */\n.a { --x: apex_font; }\n";
    self::assertSame(
      [[3, 'apex_font']],
      $this->mentions($this->stripComments($css, 'x.css'), $names)
    );
    $twig = "{# apex_font #}\n{{ attach_library('apex_font/base') }}\n";
    self::assertSame(
      [[2, 'apex_font']],
      $this->mentions($this->stripComments($twig, 'x.twig'), $names)
    );
  }

  /**
   * Sub-module names mentioned in comment-free source, with line numbers.
   *
   * @param string $code
   *   Source with comments already removed.
   * @param list<string> $names
   *   Sub-module machine names.
   *
   * @return list<array{0: int, 1: string}>
   *   [line, name] pairs in source order.
   */
  private function mentions(string $code, array $names): array {
    usort(
      $names,
      static fn(string $a, string $b): int => strlen($b) <=> strlen($a)
    );
    $quoted = array_map(
      static fn(string $n): string => preg_quote($n, '/'),
      $names
    );
    $pattern = '/(?<![A-Za-z0-9_])(' . implode('|', $quoted)
      . ')(?![A-Za-z0-9_])/';
    $found = [];
    foreach (explode("\n", $code) as $index => $line) {
      if (preg_match_all($pattern, $line, $matches)) {
        foreach ($matches[1] as $name) {
          $found[] = [$index + 1, $name];
        }
      }
    }

    return $found;
  }

  /**
   * Removes comments while keeping every newline, so line numbers hold.
   *
   * @param string $source
   *   File contents.
   * @param string $path
   *   The file's path, for its extension.
   *
   * @return string
   *   The source with comment text replaced by nothing.
   */
  private function stripComments(string $source, string $path): string {
    $keepNewlines = static fn(array $m): string
      => str_repeat("\n", substr_count($m[0], "\n"));
    $block = '#/\*.*?\*/#s';
    $twig = '/\{#.*?#\}/s';

    return match (pathinfo($path, PATHINFO_EXTENSION)) {
      'php', 'module', 'install', 'inc' => $this->stripPhpComments($source),
      'yml' => (string) preg_replace('/(^|\s)#.*$/m', '$1', $source),
      'css' => (string) preg_replace_callback($block, $keepNewlines, $source),
      'js' => (string) preg_replace(
        '#^\s*//.*$#m',
        '',
        (string) preg_replace_callback($block, $keepNewlines, $source)
      ),
      'twig' => (string) preg_replace_callback($twig, $keepNewlines, $source),
      default => $source,
    };
  }

  /**
   * Removes PHP comments and docblocks through the tokenizer.
   *
   * @param string $source
   *   PHP source.
   *
   * @return string
   *   The source without comments, newlines preserved.
   */
  private function stripPhpComments(string $source): string {
    $out = '';
    foreach (token_get_all($source) as $token) {
      $comment = [T_COMMENT, T_DOC_COMMENT];
      if (is_array($token) && in_array($token[0], $comment, TRUE)) {
        $out .= str_repeat("\n", substr_count($token[1], "\n"));
        continue;
      }
      $out .= is_array($token) ? $token[1] : $token;
    }

    return $out;
  }

  /**
   * Machine names of every sub-module under `modules/apex/modules`.
   *
   * @return list<string>
   *   Sorted names.
   */
  private function subModules(): array {
    $names = array_map(
      static fn(string $p): string => basename($p, '.info.yml'),
      glob($this->root() . '/modules/apex/modules/*/*.info.yml') ?: []
    );
    sort($names);

    return $names;
  }

  /**
   * Every graded parent file.
   *
   * @return list<string>
   *   Absolute paths, sorted.
   */
  private function files(): array {
    $found = [];
    $iterator = new \RecursiveIteratorIterator(
      new \RecursiveDirectoryIterator(
        $this->root() . '/modules/apex',
        \FilesystemIterator::SKIP_DOTS
      )
    );
    foreach ($iterator as $file) {
      if (!$file instanceof \SplFileInfo || !$file->isFile()) {
        continue;
      }
      $path = $file->getPathname();
      foreach (self::SKIP as $fragment) {
        if (str_contains($path, $fragment)) {
          continue 2;
        }
      }
      if (in_array($file->getExtension(), self::EXTENSIONS, TRUE)) {
        $found[] = $path;
      }
    }
    sort($found);

    return $found;
  }

  /**
   * A repository-relative path.
   *
   * @param string $file
   *   Absolute path.
   *
   * @return string
   *   The path with the repository root removed.
   */
  private function relative(string $file): string {
    return str_replace($this->root() . '/', '', $file);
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
