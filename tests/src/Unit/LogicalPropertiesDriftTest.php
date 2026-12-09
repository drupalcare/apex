<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit;

use Drupal\Tests\apex\Traits\MonorepoRootTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Shipped CSS uses logical properties, so RTL works without a second sheet.
 *
 * A physical `margin-left` fails no gate, looks right in English, and breaks
 * silently the first time the suite is used in Arabic or Hebrew. Core ships
 * `[dir="rtl"]` overrides to repair its own physical properties; APEX avoids
 * needing them, which only holds if it holds everywhere.
 *
 * Violations: `margin-left/right`, `padding-left/right`, `border-left/right`,
 * `text-align: left|right`, and a `left:`/`right:` inset with a length. The
 * logical spellings (`margin-inline-start`, `inset-inline-end`,
 * `text-align: start|end`) are not flagged;
 * ::testTheScannerIsTrustworthyBothWays proves the difference.
 *
 * Vendored files (Font Awesome, the Material Symbols sheets) are excluded by
 * name, not folder, since an upgrade would overwrite an edit; the exclusion
 * list is asserted to still match something.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex')]
final class LogicalPropertiesDriftTest extends TestCase {

  use MonorepoRootTrait;

  /**
   * Trees that ship to drupal.org and must be RTL-clean.
   *
   * @var list<string>
   */
  private const ROOTS = ['modules/apex', 'modules/apex_builder', 'themes'];

  /**
   * Third-party stylesheets this project does not author.
   *
   * @var list<string>
   */
  private const VENDORED = ['font-awesome', 'material-symbols'];

  /**
   * A scan that reads almost nothing must not be able to pass.
   */
  private const MINIMUM_FILES = 300;

  /**
   * No shipped stylesheet uses a physical direction.
   */
  public function testNoShippedCssUsesPhysicalDirections(): void {
    $files = $this->stylesheets();
    $this->assertGreaterThan(
      self::MINIMUM_FILES,
      count($files),
      'The scan found far fewer stylesheets than this suite has, so a clean '
      . 'result would mean nothing. Check ::ROOTS before believing it.',
    );

    $violations = [];
    foreach ($files as $file) {
      foreach ($this->physicalDeclarations($this->read($file)) as $hit) {
        $violations[] = $this->relative($file) . ' ' . $hit;
      }
    }

    $this->assertSame(
      [],
      $violations,
      "Physical-direction CSS has appeared in shipped stylesheets:\n\n"
      . implode("\n", array_slice($violations, 0, 40))
      . "\n\nUse the logical equivalent — `margin-inline-start`, "
      . '`padding-inline-end`, `inset-inline-start`, `text-align: start`. '
      . 'A physical property breaks RTL silently and passes every other gate.',
    );
  }

  /**
   * The scanner catches real violations and spares the logical spellings.
   *
   * The negative half matters most: a scanner that flagged
   * `margin-inline-start` too would fail on correct code and be switched off.
   */
  public function testTheScannerIsTrustworthyBothWays(): void {
    $mustFlag = [
      'margin-left' => '.a { margin-left: 1rem; }',
      'text-align right' => '.a { text-align: right; }',
      'left inset' => '.a { position: absolute; left: 0; }',
      'border-right' => '.a { border-right: 1px solid red; }',
    ];
    foreach ($mustFlag as $label => $css) {
      $this->assertNotSame(
        [],
        $this->physicalDeclarations($css),
        sprintf('The scanner missed a real violation: %s.', $label),
      );
    }

    $mustNotFlag = [
      'logical inline' => '.a { margin-inline-start: 1rem; padding-inline: 0; }',
      'text-align start' => '.a { text-align: start; }',
      'inset-inline' => '.a { inset-inline-start: 0; }',
      'inside a comment' => '/* margin-left: 1rem; text-align: right; */ .a { color: red; }',
    ];
    foreach ($mustNotFlag as $label => $css) {
      $this->assertSame(
        [],
        $this->physicalDeclarations($css),
        sprintf('The scanner flagged correct code: %s.', $label),
      );
    }
  }

  /**
   * Every vendored exclusion still matches a real file.
   */
  public function testTheVendorExclusionsStillMatchSomething(): void {
    $all = [];
    foreach (self::ROOTS as $relative) {
      $all = array_merge($all, $this->walk($relative, FALSE));
    }

    foreach (self::VENDORED as $needle) {
      $matched = array_filter(
        $all,
        static fn(string $p): bool => str_contains($p, $needle),
      );
      $this->assertNotEmpty(
        $matched,
        sprintf(
          'Nothing matches the vendored exclusion "%s" any more, so it is a '
          . 'hole rather than an exemption. Remove it.',
          $needle,
        ),
      );
    }
  }

  /**
   * Finds physical-direction declarations in one stylesheet.
   *
   * @param string $css
   *   Stylesheet source.
   *
   * @return list<string>
   *   Descriptions of each hit, empty when clean.
   */
  private function physicalDeclarations(string $css): array {
    $css = (string) preg_replace('#/\*.*?\*/#s', ' ', $css);
    $patterns = [
      'physical box' => '/(?<![-\w])(margin-left|margin-right|padding-left'
      . '|padding-right|border-left|border-right)\s*:/i',
      'text-align' => '/(?<![-\w])text-align\s*:\s*(left|right)\b/i',
      'inset' => '/(?<![-\w])(left|right)\s*:\s*(-?[\d.]+[a-z%]*|auto|0)\b/i',
    ];

    $hits = [];
    foreach ($patterns as $label => $pattern) {
      if (preg_match_all($pattern, $css, $matches, PREG_OFFSET_CAPTURE) < 1) {
        continue;
      }
      foreach ($matches[0] as $match) {
        $line = substr_count(substr($css, 0, (int) $match[1]), "\n") + 1;
        $hits[] = sprintf('%s line %d: %s', $label, $line, trim($match[0]));
      }
    }

    return $hits;
  }

  /**
   * Every shipped stylesheet in the graded trees.
   *
   * @return list<string>
   *   Absolute paths.
   */
  private function stylesheets(): array {
    $files = [];
    foreach (self::ROOTS as $relative) {
      $files = array_merge($files, $this->walk($relative, TRUE));
    }
    sort($files);

    return $files;
  }

  /**
   * Walks one tree for stylesheets.
   *
   * @param string $relative
   *   Tree root, relative to the repository.
   * @param bool $skipVendored
   *   Whether to drop third-party files.
   *
   * @return list<string>
   *   Absolute paths.
   */
  private function walk(string $relative, bool $skipVendored): array {
    $dir = self::requireMonorepoRoot() . '/' . $relative;
    if (!is_dir($dir)) {
      return [];
    }

    $files = [];
    $iterator = new \RecursiveIteratorIterator(
      new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
    );
    foreach ($iterator as $file) {
      $path = (string) $file;
      if (substr($path, -4) !== '.css') {
        continue;
      }
      if (str_contains($path, '/tests/') || str_contains($path, '/node_modules/')) {
        continue;
      }
      if ($skipVendored) {
        foreach (self::VENDORED as $needle) {
          if (str_contains($path, $needle)) {
            continue 2;
          }
        }
      }
      $files[] = $path;
    }

    return $files;
  }

  /**
   * Path relative to the repository root.
   *
   * @param string $path
   *   Absolute path.
   *
   * @return string
   *   Relative path.
   */
  private function relative(string $path): string {
    return str_replace(self::requireMonorepoRoot() . '/', '', $path);
  }

  /**
   * Reads a file.
   *
   * @param string $path
   *   Absolute path.
   *
   * @return string
   *   Contents.
   */
  private function read(string $path): string {
    return (string) file_get_contents($path);
  }

}
