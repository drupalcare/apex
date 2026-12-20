<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit;

use Drupal\Tests\apex\Traits\MonorepoRootTrait;
use Drupal\Tests\apex\Traits\SourceTreeWalkerTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * The :root selector is used only where the value is genuinely global.
 *
 * A custom property that belongs to one component is declared on that
 * component's own elements, never hoisted to `:root`, which hands the
 * component's private values to every element in the document. The test is
 * one line: a bare `<div>` on `<body>` must not compute the value.
 *
 * Every shipped CSS, PHP and JS file in the three trees is read with comments
 * removed, and any `:root` used as a selector (followed by a `{` before the
 * next `;` or `}`) must be in a file matching ::ALLOWED. Allowing by file
 * rather than property prefix is deliberate: a prefix list would pass a
 * component reusing a global-looking name, while a file list makes every new
 * `:root` a decision someone writes down.
 */
#[Group('apex')]
final class RootScopeDriftTest extends TestCase {

  use MonorepoRootTrait;
  use SourceTreeWalkerTrait;

  /**
   * Trees graded.
   *
   * @var list<string>
   */
  private const TREES = ['modules/apex', 'modules/apex_builder', 'themes'];

  /**
   * Graded extensions.
   *
   * @var list<string>
   */
  private const EXTENSIONS = ['css', 'php', 'module', 'theme', 'inc', 'js'];

  /**
   * Files allowed to use `:root`, as fnmatch() patterns => why.
   *
   * @var array<string, string>
   */
  private const ALLOWED = [
    'themes/*/css/base/*.css' => 'A theme\'s token layer: site-wide design '
      . 'tokens (space, text, shadow, z, brand palette) every page consumes.',
    'modules/apex/css/admin/apex-admin-tokens.css' => 'The admin design '
      . 'system: read by independent admin components on many admin pages, '
      . 'and re-themed by Gin dark mode at the document level.',
    'modules/apex/modules/apex_font/assets/*' => 'Font families are global '
      . 'by nature, and Font Awesome ships its own vendor tokens.',
    'modules/apex/modules/apex_font/src/Service/Font/'
      . 'FontTypographyBuilder.php' => 'Injects the selected font families and '
      . 'the body line-height adjustment, site-wide by the same reasoning.',
    'modules/apex/modules/apex_performance/src/Service/Performance/'
      . 'FontMetricOverridesBuilder.php' => 'Injects metric-adjusted fallback '
      . 'font families; they replace the site-wide fallback variables.',
    'modules/apex/modules/apex_a11y/css/apex-a11y-aaa.css' => 'AAA mode '
      . 'raises the focus-ring width for every focusable element on the page.',
    'modules/apex/modules/apex_animation/src/Hook/ApexAnimationHooks.php'
      => '::view-transition-* pseudo-elements are outside the DOM and cannot '
      . 'inherit from .apex-page, the one out-of-tree case rule 35 names.',
    'modules/apex/modules/apex_schemes/src/SchemePaletteRootCss.php' => 'The '
      . 'scheme\'s five palette colors and polarity, published on :root by '
      . 'owner ruling 2026-10-01 so markup outside every region (a contrib '
      . 'popup appended to <body>) can read them.',
    'modules/apex/modules/apex_schemes/signature_schemes/*/*.css' => 'Each '
      . 'signature scheme carries the same :root palette block, rendered by '
      . 'SchemePaletteRootCss from its YAML (SignatureSchemePaletteRootDriftTest).',
  ];

  /**
   * No file outside ::ALLOWED uses `:root` as a selector.
   */
  public function testRootIsUsedOnlyWhereGlobal(): void {
    $violations = [];
    $allowedHits = 0;
    foreach ($this->files() as $path) {
      $relative = $this->relative($path);
      $lines = $this->rootLines(
        $this->stripComments((string) file_get_contents($path), $path)
      );
      if ($lines === []) {
        continue;
      }
      if ($this->allowedBy($relative) !== NULL) {
        $allowedHits++;
        continue;
      }
      foreach ($lines as $line) {
        $violations[] = $relative . ':' . $line;
      }
    }

    // Floor: a walk that finds none has stopped seeing the token files, and
    // "no violations" would then be true of nothing.
    self::assertGreaterThanOrEqual(
      15,
      $allowedHits,
      "Only {$allowedHits} allowed files use :root. The walk or the "
      . 'selector pattern is broken.'
    );
    self::assertSame(
      [],
      $violations,
      sprintf(
        "%d :root selector(s) outside the files allowed to use one.\n\n"
        . "Rule 35: a component's custom properties are declared on its own "
        . "elements. If the reader is elsewhere in the tree, name that "
        . "element in the selector (a JS-appended element still matches). "
        . "If the value is genuinely global, add the file to ALLOWED with "
        . "the reason.\n\n  %s",
        count($violations),
        implode("\n  ", $violations)
      )
    );
  }

  /**
   * Every allowed pattern still matches a file that uses `:root`.
   */
  public function testEveryAllowanceIsStillUsed(): void {
    $used = [];
    foreach ($this->files() as $path) {
      $relative = $this->relative($path);
      $pattern = $this->allowedBy($relative);
      if ($pattern !== NULL && $this->rootLines(
        $this->stripComments((string) file_get_contents($path), $path)
      ) !== []) {
        $used[$pattern] = TRUE;
      }
    }
    self::assertSame(
      [],
      array_values(array_diff(array_keys(self::ALLOWED), array_keys($used))),
      'These ALLOWED entries match no file that uses :root any more; delete '
      . 'them so the list cannot outlive its reason.'
    );
  }

  /**
   * The scanner sees `:root` selectors in code and ignores comments.
   */
  public function testTheScannerSeesSelectorsAndIgnoresComments(): void {
    $css = "/* :root { --x: 1; } */\n.a { color: red; }\n"
      . ":root {\n  --x: 1;\n}\n.b, :root:not(.c) { --y: 2; }\n";
    self::assertSame(
      [3, 6],
      $this->rootLines($this->stripComments($css, 'x.css'))
    );

    // The measured shape: a PHP string injected as inline CSS.
    $php = "<?php\n// :root{--z:1}\n\$css = ':root{--apex-x:' . \$v . '}';\n";
    self::assertSame(
      [3],
      $this->rootLines($this->stripComments($php, 'x.php'))
    );

    // `:root` inside a value or a var() name is not a selector.
    self::assertSame(
      [],
      $this->rootLines(".a { content: ':root'; }\n")
    );

    self::assertSame(
      'themes/*/css/base/*.css',
      $this->allowedBy('themes/apex_saas/css/base/variables.css')
    );
    self::assertNull(
      $this->allowedBy('themes/apex_theme/css/components/pager.css')
    );
  }

  /**
   * Lines on which `:root` is used as a selector.
   *
   * @param string $code
   *   Source with comments removed.
   *
   * @return list<int>
   *   1-based line numbers, one per selector occurrence.
   */
  private function rootLines(string $code): array {
    $lines = [];
    preg_match_all(
      '/(?<!-):root\b(?=[^{};\'"]*\{)/',
      $code,
      $matches,
      PREG_OFFSET_CAPTURE
    );
    foreach ($matches[0] as [, $offset]) {
      $lines[] = substr_count(substr($code, 0, $offset), "\n") + 1;
    }

    return $lines;
  }

  /**
   * The ALLOWED pattern a path matches, if any.
   *
   * @param string $relative
   *   Repository-relative path.
   *
   * @return string|null
   *   The matching pattern, or NULL.
   */
  private function allowedBy(string $relative): ?string {
    foreach (array_keys(self::ALLOWED) as $pattern) {
      // phpcs:ignore Drupal.Functions.DiscouragedFunctions.Discouraged -- Test-only glob match; core has no equivalent.
      if (fnmatch($pattern, $relative)) {
        return $pattern;
      }
    }

    return NULL;
  }

  /**
   * Removes comments, keeping newlines so line numbers hold.
   *
   * @param string $source
   *   File contents.
   * @param string $path
   *   The file's path, for its extension.
   *
   * @return string
   *   The source without comments.
   */
  private function stripComments(string $source, string $path): string {
    $keepNewlines = static fn(array $m): string
      => str_repeat("\n", substr_count($m[0], "\n"));
    $extension = pathinfo($path, PATHINFO_EXTENSION);

    if ($extension === 'css') {
      return (string) preg_replace_callback(
        '#/\*.*?\*/#s',
        $keepNewlines,
        $source
      );
    }
    if ($extension === 'js') {
      $source = (string) preg_replace_callback(
        '#/\*.*?\*/#s',
        $keepNewlines,
        $source
      );

      return (string) preg_replace('#^\s*//.*$#m', '', $source);
    }

    $out = '';
    $comment = [T_COMMENT, T_DOC_COMMENT];
    foreach (token_get_all($source) as $token) {
      if (is_array($token) && in_array($token[0], $comment, TRUE)) {
        $out .= str_repeat("\n", substr_count($token[1], "\n"));
        continue;
      }
      $out .= is_array($token) ? $token[1] : $token;
    }

    return $out;
  }

  /**
   * Every graded shipped file.
   *
   * @return list<string>
   *   Absolute paths, sorted.
   */
  private function files(): array {
    static $cache = NULL;
    if ($cache !== NULL) {
      return $cache;
    }

    $found = [];
    foreach (self::TREES as $tree) {
      $dir = $this->root() . '/' . $tree;
      if (!is_dir($dir)) {
        continue;
      }
      $iterator = self::sourceTreeWalker($dir);
      foreach ($iterator as $file) {
        if (!$file instanceof \SplFileInfo || !$file->isFile()) {
          continue;
        }
        $path = $file->getPathname();
        if (str_contains($path, '/tests/')
          || str_contains($path, '/scripts/')
          || str_contains($path, '/node_modules/')
          || str_contains($path, '/vendor/')) {
          continue;
        }
        if (in_array($file->getExtension(), self::EXTENSIONS, TRUE)) {
          $found[] = $path;
        }
      }
    }
    sort($found);
    $cache = $found;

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
