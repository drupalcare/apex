<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_schemes\Unit;

use Drupal\Tests\apex\Traits\SourceTreeWalkerTrait;
use Drupal\apex_schemes\SchemeMode;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Guards SchemeMode's ownership of the page-mode vocabulary.
 *
 * Structural, in the shape of DimensionMechanismOwnershipTest: it checks that
 * a second copy of the fact cannot exist, not that two values agree. The
 * failure is silent: a stray `['light', 'dark', 'mixed']` copy would keep
 * rejecting a fourth mode at its own layer, rendering wrong rather than
 * erroring. Copies that agree separately still pass an equality assertion.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(SchemeMode::class)]
#[Group('apex_schemes')]
final class SchemeModeOwnershipTest extends TestCase {

  use SourceTreeWalkerTrait;

  /**
   * Source trees that must not re-declare the vocabulary.
   *
   * @var list<string>
   */
  private const GUARDED_TREES = [
    'apex_schemes/src',
    'apex_ai_gateway/src',
  ];

  /**
   * The enum is the only place the mode list is written out.
   */
  public function testNoFileRedeclaresTheModeList(): void {
    $offenders = [];

    foreach (self::GUARDED_TREES as $tree) {
      $root = dirname(__DIR__, 4) . '/' . $tree;
      if (!is_dir($root)) {
        continue;
      }

      $files = self::sourceTreeWalker($root);

      foreach ($files as $file) {
        if (!$file instanceof \SplFileInfo || $file->getExtension() !== 'php') {
          continue;
        }
        if ($file->getFilename() === 'SchemeMode.php') {
          continue;
        }

        $source = (string) file_get_contents($file->getPathname());
        // Matches the list however it is spaced or quoted, so a copy cannot
        // slip back in by reformatting.
        if (preg_match(
          '/[\'"]light[\'"]\s*,\s*[\'"]dark[\'"]\s*,\s*[\'"]mixed[\'"]/',
          $source,
        ) === 1) {
          $offenders[] = str_replace($root . '/', '', $file->getPathname());
        }
      }
    }

    self::assertSame(
      [],
      $offenders,
      'These files re-declare the scheme-mode list instead of deriving it '
      . 'from SchemeMode: ' . implode(', ', $offenders),
    );
  }

  /**
   * The vocabulary itself, pinned.
   */
  public function testTheVocabulary(): void {
    self::assertSame(['light', 'dark', 'mixed'], SchemeMode::values());
  }

  /**
   * Declaration order is display order — the mode pills render in it.
   */
  public function testDeclarationOrderIsStable(): void {
    self::assertSame(SchemeMode::Light, SchemeMode::cases()[0]);
    self::assertSame(SchemeMode::Mixed, SchemeMode::cases()[2]);
  }

  /**
   * Coerce honors the caller's fallback rather than imposing one.
   *
   * The three layers legitimately disagree, so a shared default would
   * silently move two of them.
   */
  public function testCoerceKeepsEachLayersOwnFallback(): void {
    self::assertSame(
      SchemeMode::Mixed,
      SchemeMode::coerce('nonsense'),
      'The engine default is mixed.',
    );
    self::assertSame(
      SchemeMode::Light,
      SchemeMode::coerce('nonsense', SchemeMode::Light),
      'A CSS-file caller must be able to keep light.',
    );
    self::assertSame(
      SchemeMode::Light,
      SchemeMode::coerce(NULL, SchemeMode::Light),
      'Non-strings take the fallback too.',
    );
  }

  /**
   * Untrusted input is normalized before matching, not after.
   */
  public function testCoerceNormalizesCasingAndWhitespace(): void {
    self::assertSame(SchemeMode::Dark, SchemeMode::coerce('  DARK '));
    self::assertTrue(SchemeMode::isValid('mixed'));
    self::assertFalse(SchemeMode::isValid('Mixed'));
    self::assertFalse(SchemeMode::isValid(''));
    self::assertFalse(SchemeMode::isValid(NULL));
  }

}
