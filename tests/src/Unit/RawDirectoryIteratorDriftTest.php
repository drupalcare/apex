<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit;

use Drupal\Tests\apex\Traits\SourceTreeWalkerTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Only SourceTreeWalkerTrait may construct a RecursiveDirectoryIterator.
 *
 * In the monorepo `modules/apex`, `modules/apex_builder` and `themes/*` are
 * symlinks. An iterator built without FOLLOW_SYMLINKS does not descend into
 * them, so a scanner that walks the monorepo sees none of that code and
 * passes. The trait builds the walker once, with the flag; a test that builds
 * its own can forget it, and nothing would say so.
 *
 * Scans every PHP file under a `tests/` directory in this module (its own
 * tests and those of its sub-modules) and fails on any mention of the class
 * outside the trait file. This test is excluded by its real path, because its
 * own fixture strings name the class.
 *
 * Controls: the trait file is found and holds the flag; the scan reads enough
 * files to be real; the detection pattern matches a known-bad line and
 * ignores a known-good one.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex')]
final class RawDirectoryIteratorDriftTest extends TestCase {

  use SourceTreeWalkerTrait;

  /**
   * The class name as code uses it: constructed, imported, or named.
   */
  private const PATTERN = '/(?<![A-Za-z0-9_])RecursiveDirectoryIterator\b/';

  /**
   * Fewest test files the scan must read before it counts as a real scan.
   */
  private const MINIMUM_FILES_SCANNED = 60;

  /**
   * The apex module root.
   */
  private static function moduleRoot(): string {
    return dirname(__DIR__, 3);
  }

  /**
   * The one file allowed to name the iterator.
   */
  private static function traitFile(): string {
    return self::moduleRoot() . '/tests/src/Traits/SourceTreeWalkerTrait.php';
  }

  /**
   * Scans the module's test files.
   *
   * @return array{scanned: int, offenders: array<string, list<int>>}
   *   Count of test files read, and offending files with their line numbers.
   */
  private static function scan(): array {
    $self = realpath(__FILE__);
    $allowed = realpath(self::traitFile());
    $scanned = 0;
    $offenders = [];

    foreach (self::sourceTreeWalker(self::moduleRoot()) as $file) {
      $path = $file->getPathname();
      if ($file->getExtension() !== 'php' || !str_contains($path, '/tests/')) {
        continue;
      }
      $real = realpath($path);
      if ($real === $self || $real === $allowed) {
        continue;
      }
      $scanned++;
      foreach (file($path, FILE_IGNORE_NEW_LINES) ?: [] as $index => $line) {
        if (preg_match(self::PATTERN, $line) === 1) {
          $offenders[$path][] = $index + 1;
        }
      }
    }
    ksort($offenders);

    return ['scanned' => $scanned, 'offenders' => $offenders];
  }

  /**
   * No test builds its own RecursiveDirectoryIterator.
   */
  public function testOnlyTheTraitBuildsTheIterator(): void {
    $result = self::scan();
    $lines = [];
    foreach ($result['offenders'] as $path => $numbers) {
      $lines[] = sprintf('%s:%s', substr($path, strlen(self::moduleRoot()) + 1), implode(',', $numbers));
    }

    $this->assertSame([], $lines, sprintf(
      "%d test file(s) name RecursiveDirectoryIterator outside SourceTreeWalkerTrait. Call self::sourceTreeWalker() (use Drupal\\Tests\\apex\\Traits\\SourceTreeWalkerTrait) so the walk follows the monorepo's symlinks:\n%s",
      count($lines),
      implode("\n", $lines),
    ));
  }

  /**
   * The trait exists and carries the flag the rule depends on.
   */
  public function testTheTraitFollowsSymlinks(): void {
    $this->assertFileExists(self::traitFile());
    $source = (string) file_get_contents(self::traitFile());
    $this->assertMatchesRegularExpression(self::PATTERN, $source, 'The trait must be the place that builds the iterator.');
    $this->assertStringContainsString('FOLLOW_SYMLINKS', $source);
    $this->assertStringContainsString('SKIP_DOTS', $source);
  }

  /**
   * The scan reads a real number of files, so an empty walk cannot pass.
   */
  public function testTheScanReadsEnoughFiles(): void {
    $this->assertGreaterThanOrEqual(self::MINIMUM_FILES_SCANNED, self::scan()['scanned']);
  }

  /**
   * The detection pattern can go red: known-bad matches, known-good does not.
   */
  public function testThePatternMatchesBadLineAndIgnoresGoodOne(): void {
    $this->assertSame(1, preg_match(self::PATTERN, '    new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),'));
    $this->assertSame(1, preg_match(self::PATTERN, 'use RecursiveDirectoryIterator;'));
    $this->assertSame(0, preg_match(self::PATTERN, '    foreach (self::sourceTreeWalker($dir) as $file) {'));
    $this->assertSame(0, preg_match(self::PATTERN, '    // MyRecursiveDirectoryIteratorFactory is unrelated.'));
  }

}
