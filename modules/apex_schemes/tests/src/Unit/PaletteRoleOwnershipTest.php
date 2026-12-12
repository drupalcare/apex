<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_schemes\Unit;

use Drupal\Tests\apex\Traits\SourceTreeWalkerTrait;
use Drupal\apex_schemes\PaletteRole;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Guards PaletteRole's ownership of the five-color seed contract.
 *
 * Structural, as in SchemeModeOwnershipTest: copies of this list that all
 * agree are still free to stop agreeing silently, and a producer handing the
 * engine four colors builds a scheme with a role missing from every ramp.
 *
 * The count assertion is load-bearing: the engine expands exactly five ramps,
 * so changing COUNT changes the contract and should be argued in a diff, not
 * reached by editing one array.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(PaletteRole::class)]
#[Group('apex_schemes')]
final class PaletteRoleOwnershipTest extends TestCase {

  use SourceTreeWalkerTrait;

  /**
   * Source trees that must not re-declare the role list.
   *
   * @var list<string>
   */
  private const GUARDED_TREES = [
    'apex_schemes/src',
    'apex_ai_gateway/src',
  ];

  /**
   * Every method seeds a scheme with exactly five colors.
   */
  public function testTheContractIsFiveColors(): void {
    self::assertSame(5, PaletteRole::COUNT);
    self::assertCount(PaletteRole::COUNT, PaletteRole::cases());
    self::assertCount(PaletteRole::COUNT, PaletteRole::keys());
    self::assertCount(PaletteRole::COUNT, PaletteRole::NEUTRAL_FALLBACK);
  }

  /**
   * The roles, and their order — the create form renders them in it.
   */
  public function testTheRolesAndTheirOrder(): void {
    self::assertSame(
      ['primary', 'secondary', 'accent', 'ink_light', 'ink_dark'],
      PaletteRole::keys(),
    );
  }

  /**
   * The neutral fallback covers every role and nothing else.
   *
   * A fallback missing a role would leave the engine building a ramp from
   * NULL at exactly the moment everything else has already gone wrong.
   */
  public function testTheNeutralFallbackIsItselfComplete(): void {
    self::assertTrue(
      PaletteRole::isCompletePalette(PaletteRole::NEUTRAL_FALLBACK),
    );
  }

  /**
   * A palette is complete only with exactly the five roles.
   */
  public function testCompletenessRejectsBothShortAndLongPalettes(): void {
    $full = PaletteRole::NEUTRAL_FALLBACK;

    $short = $full;
    unset($short['accent']);
    self::assertFalse(
      PaletteRole::isCompletePalette($short),
      'Four colors is not a scheme the engine can build.',
    );

    $long = $full + ['tertiary' => '#123456'];
    self::assertFalse(
      PaletteRole::isCompletePalette($long),
      'A sixth role would be silently ignored, so it must be rejected.',
    );

    self::assertFalse(PaletteRole::isCompletePalette('not an array'));
    self::assertTrue(PaletteRole::isCompletePalette($full));
  }

  /**
   * No file re-declares the role list as an array literal.
   */
  public function testNoFileRedeclaresTheRoleList(): void {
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
        if ($file->getFilename() === 'PaletteRole.php') {
          continue;
        }

        $source = (string) file_get_contents($file->getPathname());
        // A re-declared list of the roles (`'primary', 'secondary', …`).
        // Keyed construction (`'primary' => $hex, …`) is not matched: naming a
        // key to assign it is how a palette is built, and its guard is
        // PaletteRole::isCompletePalette() at the point of use.
        if (preg_match(
          "/'primary'\s*,\s*'secondary'/",
          $source,
        ) === 1) {
          $offenders[] = str_replace($root . '/', '', $file->getPathname());
        }
      }
    }

    self::assertSame(
      [],
      $offenders,
      'These files re-declare the five palette roles instead of deriving '
      . 'them from PaletteRole: ' . implode(', ', $offenders),
    );
  }

}
