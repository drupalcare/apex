<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit;

use Drupal\Tests\apex\Traits\MonorepoRootTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Container queries name a container that something declares.
 *
 * Component responsiveness uses named container queries (`apex-region`,
 * `apex-container`). An anonymous `@container (...)` matches whatever
 * container is nearest, which changes with the surrounding markup; a named
 * query whose name nothing declares matches nothing, so the rule silently
 * never applies. Deliberate anonymous queries are documented in ::ALLOWED.
 */
#[Group('apex')]
final class ContainerQueryNameDriftTest extends TestCase {

  use MonorepoRootTrait;

  /**
   * Trees graded.
   *
   * @var list<string>
   */
  private const TREES = ['modules/apex', 'modules/apex_builder', 'themes'];

  /**
   * Files allowed an anonymous container query: path => why.
   *
   * @var array<string, string>
   */
  private const ALLOWED = [
    'themes/apex_theme/css/base/contrib-overrides.css' => 'The Views grid '
    . 'collapse queries the nearest container of any name, so a grid placed '
    . 'outside every APEX container still collapses; the reason is written '
    . 'above the two rules.',
  ];

  /**
   * CSS keywords that are never container names.
   *
   * @var list<string>
   */
  private const KEYWORDS = ['none', 'normal', 'inherit', 'initial', 'unset'];

  /**
   * Every query is named, and every name is declared.
   */
  public function testContainerQueriesAreNamedAndDeclared(): void {
    $declared = [];
    $queries = [];
    foreach ($this->files() as $path) {
      $relative = str_replace($this->root() . '/', '', $path);
      $code = $this->code((string) file_get_contents($path));
      foreach ($this->declaredNames($code) as $name) {
        $declared[$name] = TRUE;
      }
      foreach ($this->queries($code) as [$line, $name]) {
        $queries[] = [$relative, $line, $name];
      }
    }

    $violations = [];
    foreach ($queries as [$relative, $line, $name]) {
      if ($name === NULL && !isset(self::ALLOWED[$relative])) {
        $violations[] = "{$relative}:{$line}  anonymous @container";
      }
      elseif ($name !== NULL && !isset($declared[$name])) {
        $violations[] = "{$relative}:{$line}  '{$name}' is declared by no "
          . 'container-name';
      }
    }

    self::assertGreaterThanOrEqual(
      30,
      count($queries),
      'Only ' . count($queries) . ' container queries were read, against 39 '
      . 'when this was written. The walk is broken.'
    );
    self::assertSame(
      [],
      $violations,
      "PATCH 002: query a NAMED container that something declares.\n\n  "
      . implode("\n  ", $violations)
    );
  }

  /**
   * Each allowed file still holds an anonymous query.
   */
  public function testEveryAllowanceIsStillUsed(): void {
    foreach (array_keys(self::ALLOWED) as $relative) {
      $code = $this->code(
        (string) file_get_contents($this->root() . '/' . $relative)
      );
      self::assertContains(
        NULL,
        array_column($this->queries($code), 1),
        "{$relative} has no anonymous @container left; delete it from "
        . 'ALLOWED.'
      );
    }
  }

  /**
   * The parser reads names, anonymous queries and declarations.
   */
  public function testTheParserReadsQueriesAndDeclarations(): void {
    $code = $this->code(<<<'CSS'
      /* @container ghost (min-width: 1px) {} */
      .r { container: apex-region / inline-size; }
      .c { container-name: apex-a apex-b; container-type: inline-size; }
      @container apex-region (min-width: 40rem) { .x { gap: 0; } }
      @container (max-width: 30rem) { .y { gap: 0; } }
      @container apex-b (width > 10rem) { .z { gap: 0; } }
      CSS);
    self::assertSame(
      ['apex-region', 'apex-a', 'apex-b'],
      $this->declaredNames($code)
    );
    self::assertSame(
      [[4, 'apex-region'], [5, NULL], [6, 'apex-b']],
      $this->queries($code)
    );
  }

  /**
   * Container names declared by `container-name` or `container` shorthand.
   *
   * @param string $code
   *   Stylesheet text without comments.
   *
   * @return list<string>
   *   Names in source order.
   */
  private function declaredNames(string $code): array {
    preg_match_all(
      '/(?<![\w-])container(-name)?\s*:\s*([^;{}]+)/',
      $code,
      $matches,
      PREG_SET_ORDER
    );
    $names = [];
    foreach ($matches as [, $isName, $value]) {
      if ($isName === '') {
        $value = explode('/', $value)[0];
      }
      foreach (preg_split('/\s+/', trim($value)) ?: [] as $name) {
        if (preg_match('/^[a-z][\w-]*$/i', $name)
          && !in_array($name, self::KEYWORDS, TRUE)) {
          $names[] = $name;
        }
      }
    }

    return $names;
  }

  /**
   * Container queries with their line and name (NULL when anonymous).
   *
   * @param string $code
   *   Stylesheet text without comments.
   *
   * @return list<array{0: int, 1: string|null}>
   *   [line, name] pairs.
   */
  private function queries(string $code): array {
    preg_match_all(
      '/@container\s+([^{]*)\{/',
      $code,
      $matches,
      PREG_OFFSET_CAPTURE
    );
    $queries = [];
    foreach ($matches[1] as [$prelude, $offset]) {
      $name = preg_match('/^([a-z][\w-]*)/i', trim($prelude), $m)
        && !in_array(strtolower($m[1]), ['not', 'style'], TRUE)
        ? $m[1] : NULL;
      $queries[] = [substr_count(substr($code, 0, $offset), "\n") + 1, $name];
    }

    return $queries;
  }

  /**
   * Stylesheet text with comments blanked, newlines kept.
   *
   * @param string $css
   *   Stylesheet contents.
   *
   * @return string
   *   The code without comments.
   */
  private function code(string $css): string {
    return (string) preg_replace_callback(
      '#/\*.*?\*/#s',
      static fn(array $m): string
        => str_repeat("\n", substr_count($m[0], "\n")),
      $css
    );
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
      $iterator = new \RecursiveIteratorIterator(
        new \RecursiveDirectoryIterator(
          $this->root() . '/' . $tree,
          \FilesystemIterator::SKIP_DOTS
        )
      );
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
