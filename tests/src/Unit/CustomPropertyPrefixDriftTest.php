<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit;

use Drupal\Tests\apex\Traits\MonorepoRootTrait;
use Drupal\Tests\apex\Traits\SourceTreeWalkerTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Every custom property APEX declares carries the APEX prefix.
 *
 * Names carry the `apex` prefix. An unprefixed custom property
 * (`--tab-color`) shares a global namespace with every theme, contrib module
 * and site stylesheet on the page, so the first one picking the same generic
 * name silently overrides it. stylelint's custom-property-pattern is `null`
 * in all three configs. `--r-*` and four foreign namespaces are allowed below
 * with their reasons.
 *
 * NOT GRADED: custom properties written from PHP or JS strings (the `--r-*`
 * region palette is mostly generated), and properties that are only READ.
 */
#[Group('apex')]
final class CustomPropertyPrefixDriftTest extends TestCase {

  use MonorepoRootTrait;
  use SourceTreeWalkerTrait;

  /**
   * Trees graded.
   *
   * @var list<string>
   */
  private const TREES = ['modules/apex', 'modules/apex_builder', 'themes'];

  /**
   * Prefixes any APEX file may declare.
   *
   * @var list<string>
   */
  private const PREFIXES = ['--apex-', '--r-'];

  /**
   * Foreign prefixes, allowed only in matching files: prefix => [globs, why].
   *
   * The globs are one pattern or a list of them, for a prefix declared in more
   * than one place.
   *
   * @var array<string, array{0: string|list<string>, 1: string}>
   */
  private const FOREIGN = [
    '--fa' => [
      'modules/apex/modules/apex_font/assets/font-awesome-*.css',
      'Font Awesome\'s own vendor stylesheet, shipped unmodified.',
    ],
    '--selectify-' => [
      'modules/apex/modules/apex_schemes/signature_schemes/*',
      'Signature schemes theme the maintainer\'s selectify contrib by '
        . 'feeding the properties it reads.',
    ],
    '--banner-' => [
      'modules/apex/css/integrations/cookies.css',
      'The Cookies module (cookiesjsr) reads its own variables; the '
        . 'integration feeds them from the scheme.',
    ],
    '--btn-' => [
      'modules/apex/css/integrations/cookies.css',
      'The Cookies module (cookiesjsr) reads its own variables; the '
        . 'integration feeds them from the scheme.',
    ],
    '--layer-' => [
      'modules/apex/css/integrations/cookies.css',
      'The Cookies module (cookiesjsr) reads its own variables; the '
        . 'integration feeds them from the scheme.',
    ],
    '--link-list-' => [
      'modules/apex/css/integrations/cookies.css',
      'The Cookies module (cookiesjsr) reads its own variables; the '
        . 'integration feeds them from the scheme.',
    ],
    '--switch-' => [
      'modules/apex/css/integrations/cookies.css',
      'The Cookies module (cookiesjsr) reads its own variables; the '
        . 'integration feeds them from the scheme.',
    ],
    '--pb-' => [
      [
        'modules/apex/modules/apex_patterns/css/*',
        'themes/*/css/pb/*.css',
      ],
      'Paragraphs Bundles\' channel, owned by that module and never renamed '
        . 'here (CLAUDE.md rule 31). The pattern library restyles it in '
        . 'apex_patterns and each sub-theme sets it in css/pb/.',
    ],
    '--ck-' => [
      'modules/apex/modules/apex_form/css/components/apex-form-ckeditor5.css',
      'CKEditor 5 reads its own public theming variables; apex_form feeds '
        . 'them from the region tokens (CkeditorRegionPaletteDriftTest).',
    ],
  ];

  /**
   * Every declared custom property is prefixed or allowed where it is.
   */
  public function testEveryDeclaredPropertyIsPrefixed(): void {
    $violations = [];
    $declarations = 0;
    foreach ($this->files() as $path) {
      $relative = $this->relative($path);
      $css = (string) file_get_contents($path);
      foreach ($this->declared($css) as [$line, $name]) {
        $declarations++;
        if (!$this->allowed($name, $relative)) {
          $violations[] = $relative . ':' . $line . '  ' . $name;
        }
      }
    }

    self::assertGreaterThanOrEqual(
      10000,
      $declarations,
      "Only {$declarations} declarations were read, against 14,000+ when "
      . 'this was written. The walk or the pattern is broken.'
    );
    self::assertSame(
      [],
      $violations,
      sprintf(
        "%d custom property declaration(s) lack the APEX prefix.\n\n"
        . "PATCH 001: name it --apex-<component>-<property>. If it feeds a "
        . "property another project owns, add that prefix and file to "
        . "FOREIGN with the reason.\n\n  %s",
        count($violations),
        implode("\n  ", array_slice($violations, 0, 40))
      )
    );
  }

  /**
   * Every foreign allowance still matches a declaration where it says.
   */
  public function testEveryForeignAllowanceIsStillUsed(): void {
    $used = [];
    foreach ($this->files() as $path) {
      $relative = $this->relative($path);
      $css = (string) file_get_contents($path);
      foreach ($this->declared($css) as [, $name]) {
        foreach (self::FOREIGN as $prefix => [$glob]) {
          if (str_starts_with($name, $prefix) && self::matchesGlob($glob, $relative)) {
            $used[$prefix] = TRUE;
          }
        }
      }
    }
    self::assertSame(
      [],
      array_values(array_diff(array_keys(self::FOREIGN), array_keys($used))),
      'These FOREIGN prefixes are no longer declared where allowed; delete '
      . 'them.'
    );
  }

  /**
   * The scanner reads declarations, not reads or comments.
   */
  public function testTheScannerReadsDeclarationsOnly(): void {
    $css = "/* --tab-x: 1; */\n.a {\n  --tab-color: red;\n"
      . "  color: var(--tab-color);\n  --apex-ok: 1;\n}\n";
    self::assertSame(
      [[3, '--tab-color'], [5, '--apex-ok']],
      $this->declared($css)
    );
    self::assertFalse($this->allowed('--tab-color', 'x/y.css'));
    self::assertTrue($this->allowed('--apex-tab-color', 'x/y.css'));
    self::assertFalse(
      $this->allowed('--bp-bg', 'modules/apex/css/other.css'),
      'A foreign prefix is allowed only in its own file.'
    );
  }

  /**
   * Whether a repository-relative path matches one glob or any of a list.
   *
   * @param string|list<string> $globs
   *   One fnmatch pattern, or several.
   * @param string $relative
   *   Repository-relative path.
   *
   * @return bool
   *   TRUE when any pattern matches.
   */
  private static function matchesGlob(string|array $globs, string $relative): bool {
    foreach ((array) $globs as $glob) {
      // phpcs:ignore Drupal.Functions.DiscouragedFunctions.Discouraged -- Test-only glob match; core has no equivalent.
      if (fnmatch($glob, $relative)) {
        return TRUE;
      }
    }

    return FALSE;
  }

  /**
   * Declared custom properties with line numbers, comments removed.
   *
   * @param string $css
   *   Stylesheet contents.
   *
   * @return list<array{0: int, 1: string}>
   *   [line, name] pairs.
   */
  private function declared(string $css): array {
    $code = (string) preg_replace_callback(
      '#/\*.*?\*/#s',
      static fn(array $m): string
        => str_repeat("\n", substr_count($m[0], "\n")),
      $css
    );
    preg_match_all(
      '/(?<![\w-])(--[A-Za-z][\w-]*)\s*:/',
      $code,
      $matches,
      PREG_OFFSET_CAPTURE
    );
    $found = [];
    foreach ($matches[1] as [$name, $offset]) {
      $found[] = [substr_count(substr($code, 0, $offset), "\n") + 1, $name];
    }

    return $found;
  }

  /**
   * Whether a declared name is allowed in a file.
   *
   * @param string $name
   *   The custom property name.
   * @param string $relative
   *   Repository-relative path of the declaring file.
   *
   * @return bool
   *   TRUE when prefixed, or foreign in its allowed file.
   */
  private function allowed(string $name, string $relative): bool {
    foreach (self::PREFIXES as $prefix) {
      if (str_starts_with($name, $prefix)) {
        return TRUE;
      }
    }
    foreach (self::FOREIGN as $prefix => [$glob]) {
      if (str_starts_with($name, $prefix) && self::matchesGlob($glob, $relative)) {
        return TRUE;
      }
    }

    return FALSE;
  }

  /**
   * Every shipped stylesheet in the graded trees.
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
