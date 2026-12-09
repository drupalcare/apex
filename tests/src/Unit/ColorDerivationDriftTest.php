<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit;

use Drupal\Tests\apex\Traits\MonorepoRootTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Derived colors are made with color-mix(in srgb, ...) and nothing else.
 *
 * One mechanism means one way to read a tint, one set of browser behavior,
 * and one place a forced-colors or high-contrast override has to reach. It
 * drifts through a different interpolation space (`color-mix(in oklch, ...)`
 * gives different midpoints) or an alpha derivation outside color-mix
 * (`rgba(var(--x-rgb), .5)`, `rgb(var(--x) / 50%)`, `rgb(from ...)`,
 * `hsl(var(...))`).
 *
 * The bare form `rgb(var(--apex-tab-rgb))` (`apex_tabs`) builds a color from a
 * stored triplet with no alpha and no mixing; it is composition, not
 * derivation, and stays allowed.
 */
#[Group('apex')]
final class ColorDerivationDriftTest extends TestCase {

  use MonorepoRootTrait;

  /**
   * Trees graded.
   *
   * @var list<string>
   */
  private const TREES = ['modules/apex', 'modules/apex_builder', 'themes'];

  /**
   * Derivations outside color-mix: pattern => description.
   *
   * @var array<string, string>
   */
  private const OUTSIDE_MIX = [
    '/\brgba\(\s*var\(/' => 'rgba() over a token',
    '/\brgb\(\s*var\([^()]*\)\s*[,\/]/' => 'rgb() over a token with alpha',
    '/\b(?:rgb|hsl|oklch|lab|lch)a?\(\s*from\b/' => 'relative color syntax',
    '/\bhsla?\(\s*var\(/' => 'hsl() over a token',
  ];

  /**
   * Deliberate derivations outside color-mix: path => why.
   *
   * @var array<string, string>
   */
  private const ALLOWED = [
    'themes/apex_theme/css/base/apex-variables-regions.css' => 'Duo mode '
    . 'darkens each shell with oklch(from ...) by a fixed 4% lightness, so the '
    . 'outer layer is the same perceptual step darker on any hue; '
    . 'color-mix(in srgb, ..., black) cannot do that. The reason is written '
    . 'above the rule.',
  ];

  /**
   * Every derivation uses color-mix(in srgb, ...).
   */
  public function testDerivedColorsUseColorMixInSrgb(): void {
    $violations = [];
    $mixes = 0;
    foreach ($this->files() as $path) {
      $relative = str_replace($this->root() . '/', '', $path);
      $css = (string) file_get_contents($path);
      $mixes += preg_match_all('/color-mix\(/', $this->code($css));
      if (isset(self::ALLOWED[$relative])) {
        continue;
      }
      foreach ($this->problems($css) as [$line, $problem]) {
        $violations[] = "{$relative}:{$line}  {$problem}";
      }
    }

    self::assertGreaterThanOrEqual(
      200,
      $mixes,
      "Only {$mixes} color-mix() calls were read, against 290 when this was "
      . 'written. The walk is broken.'
    );
    self::assertSame(
      [],
      $violations,
      sprintf(
        "%d color derivation(s) do not use color-mix(in srgb, ...).\n\n"
        . "PATCH 002: write a tint as color-mix(in srgb, var(--token) N%%, "
        . "transparent) and a blend as color-mix(in srgb, A N%%, B).\n\n  %s",
        count($violations),
        implode("\n  ", $violations)
      )
    );
  }

  /**
   * Each allowed file still holds a derivation, so the list cannot go stale.
   */
  public function testEveryAllowanceIsStillUsed(): void {
    foreach (array_keys(self::ALLOWED) as $relative) {
      $css = (string) file_get_contents($this->root() . '/' . $relative);
      self::assertNotSame(
        [],
        $this->problems($css),
        "{$relative} no longer derives outside color-mix; delete it from "
        . 'ALLOWED.'
      );
    }
  }

  /**
   * The checker reports each drift and passes srgb mixes and composition.
   */
  public function testTheCheckerSeesEachDrift(): void {
    $css = <<<'CSS'
      /* color-mix(in oklch, red, blue); rgba(var(--x), .5) */
      .a { color: color-mix(in srgb, var(--x) 50%, transparent); }
      .b { color: color-mix(in oklch, var(--x), white); }
      .c { color: rgba(var(--x-rgb), 0.5); }
      .d { color: rgb(var(--x-rgb) / 50%); }
      .e { color: rgb(from var(--x) r g b / 0.5); }
      .f { color: rgb(var(--x-rgb)); }
      CSS;
    self::assertSame(
      [
        [3, 'color-mix in oklch, not srgb'],
        [4, 'rgba() over a token'],
        [5, 'rgb() over a token with alpha'],
        [6, 'relative color syntax'],
      ],
      $this->problems($css)
    );
  }

  /**
   * Derivation problems in one stylesheet.
   *
   * @param string $css
   *   Stylesheet contents.
   *
   * @return list<array{0: int, 1: string}>
   *   [line, problem] pairs in source order.
   */
  private function problems(string $css): array {
    $code = $this->code($css);
    $found = [];
    preg_match_all(
      '/color-mix\(\s*in\s+([\w-]+)/',
      $code,
      $spaces,
      PREG_OFFSET_CAPTURE
    );
    foreach ($spaces[1] as [$space, $offset]) {
      if ($space !== 'srgb') {
        $found[] = [
          $this->line($code, $offset),
          "color-mix in {$space}, not srgb",
        ];
      }
    }
    foreach (self::OUTSIDE_MIX as $pattern => $problem) {
      preg_match_all($pattern, $code, $hits, PREG_OFFSET_CAPTURE);
      foreach ($hits[0] as [, $offset]) {
        $found[] = [$this->line($code, $offset), $problem];
      }
    }
    usort($found, static fn(array $a, array $b): int => $a[0] <=> $b[0]);

    return $found;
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
   * The 1-based line of an offset.
   *
   * @param string $code
   *   The text.
   * @param int $offset
   *   A byte offset into it.
   *
   * @return int
   *   The line number.
   */
  private function line(string $code, int $offset): int {
    return substr_count(substr($code, 0, $offset), "\n") + 1;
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
