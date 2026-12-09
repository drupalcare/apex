<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_widgets\Unit;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * The widget markup and CSS obey the suite's markup and typography rules.
 *
 * Templates and components: no inline `style=`, no `|raw`, no font-size or
 * line-height (plan D6, governing brief section 3), and every inline <svg>
 * carries `class="apex-icon"` (rule 39). Module CSS: no font-size and no
 * line-height at all (plan D6, resolved 2026-10-07).
 *
 * A file-count floor keeps a scan that read nothing from passing.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_widgets')]
#[Group('apex')]
final class WidgetMarkupContractTest extends TestCase {

  /**
   * Patterns no template or component may contain, with the rule each breaks.
   */
  private const TEMPLATE_FORBIDDEN = [
    '/\bstyle\s*=/i' => 'inline style (CLAUDE.md rule 19, security.md 3)',
    '/\|\s*raw\b/' => '|raw (security.md 1)',
    '/font-size/i' => 'font-size (plan D6)',
    '/line-height/i' => 'line-height (plan D6)',
  ];

  /**
   * Patterns no module CSS may contain.
   */
  private const CSS_FORBIDDEN = [
    '/font-size\s*:/i' => 'font-size (plan D6)',
    '/line-height\s*:/i' => 'line-height (plan D6)',
  ];

  /**
   * Templates and components carry none of the forbidden patterns.
   */
  public function testTemplatesAreClean(): void {
    $files = $this->files(['components', 'templates'], '/\.twig$/');
    $this->assertNotEmpty($files, 'No template was scanned.');
    $this->assertSame([], $this->findings($files, self::TEMPLATE_FORBIDDEN));
  }

  /**
   * Every inline <svg> in a template carries the apex-icon class.
   */
  public function testEverySvgCarriesTheIconClass(): void {
    $bad = [];
    foreach ($this->files(['components', 'templates'], '/\.twig$/') as $file) {
      preg_match_all('/<svg\b[^>]*>/i', (string) file_get_contents($file), $m);
      foreach ($m[0] as $tag) {
        if (preg_match('/class="[^"]*\bapex-icon\b[^"]*"/', $tag) !== 1) {
          $bad[] = basename($file) . ': ' . $tag;
        }
      }
    }
    $this->assertSame([], $bad);
  }

  /**
   * Module CSS sets no font-size and no line-height.
   */
  public function testCssSetsNoTypeSize(): void {
    $files = $this->files(['css'], '/\.css$/');
    $this->assertNotEmpty($files, 'No CSS was scanned.');
    $this->assertSame([], $this->findings($files, self::CSS_FORBIDDEN));
  }

  /**
   * The detector catches each pattern it claims to (positive control).
   */
  public function testDetectorCatchesPlantedViolations(): void {
    $planted = [
      '<p style="color:red">x</p>',
      '{{ value|raw }}',
      '<p class="font-size-lg">',
      'line-height: 1.2;',
    ];
    foreach ($planted as $text) {
      $hit = FALSE;
      foreach (array_keys(self::TEMPLATE_FORBIDDEN) as $pattern) {
        $hit = $hit || preg_match($pattern, $text) === 1;
      }
      $this->assertTrue($hit, 'Not caught: ' . $text);
    }
  }

  /**
   * Files under module sub-directories whose names match a pattern.
   *
   * @param list<string> $dirs
   *   Directories relative to the module root.
   * @param string $pattern
   *   A file-name regex.
   *
   * @return list<string>
   *   Absolute paths.
   */
  private function files(array $dirs, string $pattern): array {
    $root = dirname(__DIR__, 3);
    $found = [];
    foreach ($dirs as $dir) {
      if (!is_dir($root . '/' . $dir)) {
        continue;
      }
      $iterator = new \RecursiveIteratorIterator(
        new \RecursiveDirectoryIterator($root . '/' . $dir, \FilesystemIterator::SKIP_DOTS),
      );
      foreach ($iterator as $file) {
        if ($file instanceof \SplFileInfo && preg_match($pattern, $file->getFilename()) === 1) {
          $found[] = $file->getPathname();
        }
      }
    }
    sort($found);
    return $found;
  }

  /**
   * The forbidden patterns each file contains.
   *
   * @param list<string> $files
   *   Absolute paths.
   * @param array<string, string> $forbidden
   *   Pattern => the rule it breaks.
   *
   * @return list<string>
   *   "file: rule" findings.
   */
  private function findings(array $files, array $forbidden): array {
    $found = [];
    foreach ($files as $file) {
      $text = (string) file_get_contents($file);
      // Comments state the rule ("no font-size here"); they are not markup.
      $text = (string) preg_replace(['/\{#.*?#\}/s', '#/\*.*?\*/#s'], '', $text);
      foreach ($forbidden as $pattern => $rule) {
        if (preg_match($pattern, $text) === 1) {
          $found[] = basename($file) . ': ' . $rule;
        }
      }
    }
    return $found;
  }

}
