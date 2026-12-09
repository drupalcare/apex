<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit\Service\FluidScale;

use Drupal\apex\Service\Breakpoint\SiteBreakpointServiceInterface;
use Drupal\apex\Service\FluidScale\FluidScaleCalculatorInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Px-per-rem is declared once, in PHP, and everything else derives it.
 *
 * `ROOT_FONT_SIZE = 16` is the owner; any other PHP `= 16` that emits rem
 * lengths or rem media queries would silently keep the old value if the owner
 * changed, since each copy agrees with it by coincidence rather than by
 * construction. `apex_typography` already derives it.
 *
 * Distinct from `DimensionMechanismOwnershipTest`, which forbids JS from
 * re-implementing the unit mechanism; this covers PHP declarations of the
 * value, and the shared admin JS is exempted below by name.
 *
 * @group apex
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex')]
#[CoversClass(FluidScaleCalculatorInterface::class)]
final class PxPerRemHasOneOwnerTest extends TestCase {

  /**
   * Constant names that mean "this is px-per-rem".
   *
   * @var array<int, string>
   */
  private const PX_PER_REM_NAMES = [
    'ROOT_FONT_SIZE',
    'BASE_FONT_SIZE',
    'DEFAULT_ROOT_PX',
  ];

  /**
   * The one PHP file allowed to declare the literal.
   */
  private const OWNER = 'src/Service/FluidScale/FluidScaleCalculatorInterface.php';

  /**
   * Tests that the value is what everything derives from.
   *
   * Asserts the owner's value too: "everyone matches the owner" would pass if
   * the owner itself were changed to 8.
   */
  public function testTheOwnerDeclaresSixteen(): void {
    self::assertSame(
      16,
      FluidScaleCalculatorInterface::ROOT_FONT_SIZE,
      'A CSS rem is 16px by default; the owner must say so.',
    );
  }

  /**
   * Tests that the parent's breakpoint interface derives rather than restates.
   *
   * `SiteBreakpointService` divides by it to build rem media queries.
   */
  public function testTheBreakpointInterfaceDerives(): void {
    self::assertSame(
      FluidScaleCalculatorInterface::ROOT_FONT_SIZE,
      SiteBreakpointServiceInterface::BASE_FONT_SIZE,
      'SiteBreakpointServiceInterface must derive px-per-rem, not restate it.',
    );
  }

  /**
   * Tests that no PHP file but the owner declares the literal.
   *
   * Source-level, not reflection-based: a `private const` is unreadable by
   * any consumer, so only the declaration's text can prove it derives.
   */
  public function testNoOtherPhpFileDeclaresTheLiteral(): void {
    $root = $this->apexRoot();
    $owner = $root . '/' . self::OWNER;

    self::assertFileExists(
      $owner,
      'The owner moved; this test would otherwise find nothing and pass.',
    );

    $names = implode('|', self::PX_PER_REM_NAMES);
    $pattern = '/const\s+(' . $names . ')\s*=\s*\d/';

    $offenders = [];
    $scanned = 0;
    foreach ($this->phpFiles($root) as $path) {
      $scanned++;
      if ($path === $owner) {
        continue;
      }
      $src = (string) file_get_contents($path);
      if (preg_match($pattern, $src) === 1) {
        $offenders[] = substr($path, strlen($root) + 1);
      }
    }

    self::assertGreaterThan(
      400,
      $scanned,
      'Far too few PHP files scanned -- the walk is wrong, not the tree.',
    );

    self::assertSame(
      [],
      $offenders,
      'These declare px-per-rem instead of deriving it from '
      . 'FluidScaleCalculatorInterface::ROOT_FONT_SIZE: '
      . implode(', ', $offenders),
    );
  }

  /**
   * Tests that the scanner can still see the owner's own literal.
   *
   * The positive control: a pattern that matched nothing would make the test
   * above pass while checking nothing.
   */
  public function testTheScannerCanFindAKnownDeclaration(): void {
    $names = implode('|', self::PX_PER_REM_NAMES);
    $src = (string) file_get_contents($this->apexRoot() . '/' . self::OWNER);

    self::assertSame(
      1,
      preg_match('/const\s+(' . $names . ')\s*=\s*\d/', $src),
      'The scanner cannot match the owner, so it can match nothing.',
    );
  }

  /**
   * The apex module root.
   *
   * @return string
   *   Absolute path to modules/apex.
   */
  private function apexRoot(): string {
    return dirname(__DIR__, 5);
  }

  /**
   * Walks every shipped PHP file under the apex tree.
   *
   * Tests are excluded: a fixture may hard-code 16 to prove a conversion.
   *
   * @param string $root
   *   The apex module root.
   *
   * @return array<int, string>
   *   Absolute file paths.
   */
  private function phpFiles(string $root): array {
    $found = [];
    $iterator = new \RecursiveIteratorIterator(
      new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS),
    );

    foreach ($iterator as $file) {
      $path = (string) $file;
      if (!str_ends_with($path, '.php')) {
        continue;
      }
      if (str_contains($path, '/tests/')) {
        continue;
      }
      $found[] = $path;
    }

    return $found;
  }

}
