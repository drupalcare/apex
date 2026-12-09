<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit;

use Drupal\Tests\apex\Traits\MonorepoRootTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * No service is a facade that only forwards to other services.
 *
 * Each interface owns one concern; consumers inject the specific service they
 * need. "One concern" has no mechanical definition, but a facade leaves a
 * trace: most public methods are a single statement handing the call to an
 * injected service, across more than one of them.
 *
 * The shape: a final class under `src/` that implements an interface, with
 * three or more public methods (constructor excluded), at least 60% of which
 * are one statement of the form `[return] $this->dep->method(...)`, across
 * two or more distinct `dep`s. The thresholds are loose so a class that
 * delegates one or two methods while doing real work in the rest is not
 * caught. There are no exceptions.
 */
#[Group('apex')]
final class FacadeServiceDriftTest extends TestCase {

  use MonorepoRootTrait;

  /**
   * Trees graded.
   *
   * @var list<string>
   */
  private const TREES = ['modules/apex', 'modules/apex_builder'];

  /**
   * No shipped class has the facade shape.
   */
  public function testNoServiceIsAFacade(): void {
    $found = [];
    $graded = 0;
    foreach ($this->files() as $path) {
      $source = (string) file_get_contents($path);
      $implementing = '/^final\s+(?:readonly\s+)?class\s+\w+'
        . '[^{]*\bimplements\b/m';
      if (!preg_match($implementing, $source)) {
        continue;
      }
      $graded++;
      $relative = $this->relative($path);
      if ($this->isFacade($source)) {
        $found[] = $relative;
      }
    }

    self::assertGreaterThanOrEqual(
      200,
      $graded,
      "Only {$graded} final classes were graded. The walk is broken."
    );
    self::assertSame(
      [],
      $found,
      sprintf(
        "%d class(es) only forward calls to two or more injected services.\n\n"
        . "Rule 4a: no facades. Have each consumer inject the specific "
        . "service it needs, and delete the forwarding class.\n\n  %s",
        count($found),
        implode("\n  ", $found)
      )
    );
  }

  /**
   * The detector flags a planted facade and passes a class doing real work.
   */
  public function testTheDetectorSeparatesFacadesFromServices(): void {
    $facade = <<<'PHP'
      <?php
      final class Fac implements FacInterface {
        public function __construct(private A $a, private B $b) {}
        public function one(): int {
          return $this->a->one();
        }
        public function two(): int {
          // Forwarded.
          return $this->b->two();
        }
        public function three(): void {
          $this->a->three();
        }
      }
      PHP;
    self::assertTrue($this->isFacade($facade));

    $real = <<<'PHP'
      <?php
      final class Real implements RealInterface {
        public function one(): int {
          $x = 1;
          return $x + 1;
        }
        public function two(): int {
          return $this->a->two();
        }
        public function three(): int {
          return 3;
        }
      }
      PHP;
    self::assertFalse($this->isFacade($real));

    // Forwarding to ONE service is a wrapper around one concern, not a
    // facade across several.
    $single = str_replace('$this->b->', '$this->a->', $facade);
    self::assertFalse($this->isFacade($single));
  }

  /**
   * Whether a class body has the facade shape.
   *
   * @param string $source
   *   PHP source of one class.
   *
   * @return bool
   *   TRUE when it forwards most public methods to two or more services.
   */
  private function isFacade(string $source): bool {
    $code = $this->withoutComments($source);
    preg_match_all(
      '/\bpublic\s+function\s+(\w+)\s*\([^)]*\)[^{;]*\{/',
      $code,
      $matches,
      PREG_OFFSET_CAPTURE
    );
    $public = 0;
    $forwarding = 0;
    $targets = [];
    foreach ($matches[1] as $index => [$name]) {
      if ($name === '__construct') {
        continue;
      }
      $public++;
      [$signature, $offset] = $matches[0][$index];
      $body = $this->body($code, $offset + strlen($signature));
      $statements = array_values(array_filter(
        array_map('trim', explode(';', $body)),
        static fn(string $s): bool => $s !== ''
      ));
      if (count($statements) === 1
        && preg_match(
          '/^(?:return\s+)?\$this->(\w+)->\w+\(/',
          $statements[0],
          $m
        )) {
        $forwarding++;
        $targets[$m[1]] = TRUE;
      }
    }

    return $public >= 3
      && $forwarding / $public >= 0.6
      && count($targets) >= 2;
  }

  /**
   * The body of a function whose opening brace ends at $start.
   *
   * @param string $code
   *   Source without comments.
   * @param int $start
   *   Offset just after the opening brace.
   *
   * @return string
   *   The text between the braces.
   */
  private function body(string $code, int $start): string {
    $depth = 1;
    $length = strlen($code);
    for ($i = $start; $i < $length && $depth > 0; $i++) {
      $depth += match ($code[$i]) {
        '{' => 1,
        '}' => -1,
        default => 0,
      };
    }

    return substr($code, $start, $i - $start - 1);
  }

  /**
   * PHP source with comments removed.
   *
   * @param string $source
   *   PHP source.
   *
   * @return string
   *   The source without comments or docblocks.
   */
  private function withoutComments(string $source): string {
    $out = '';
    $comment = [T_COMMENT, T_DOC_COMMENT];
    foreach (token_get_all($source) as $token) {
      if (is_array($token) && in_array($token[0], $comment, TRUE)) {
        continue;
      }
      $out .= is_array($token) ? $token[1] : $token;
    }

    return $out;
  }

  /**
   * Every shipped PHP file under a graded tree's src/ directories.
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
        if ($file->getExtension() === 'php'
          && str_contains($path, '/src/')
          && !str_contains($path, '/tests/')
          && !str_contains($path, '/node_modules/')) {
          $found[] = $path;
        }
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
