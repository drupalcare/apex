<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit;

use Drupal\Tests\apex\Traits\MonorepoRootTrait;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * Pins the one copy of this tree's PHPStan suppressions, and its delivery.
 *
 * Two PHPStan configs analyze the same code: `modules/apex/phpstan.neon`
 * (ships in the tarball, runs on drupal.org's GitLab CI) and the harness
 * root's `phpstan.neon` (`composer phpstan`). A fact with two owners has no
 * answer, so both include `phpstan-ignores.neon` and neither restates it.
 *
 * The second assertion has the teeth: if a future `export-ignore` line
 * reaches that sibling file, every local run stays green and the packaged
 * config fatals on a missing include when a contributor runs it from an
 * unpacked tarball.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex')]
final class PhpstanSuppressionSharingDriftTest extends UnitTestCase {

  use MonorepoRootTrait;

  /**
   * Identifiers the shared file must suppress, with why each is load-bearing.
   *
   * Listing them stops this test passing against an emptied file: a "the
   * include exists" assertion is satisfied by an include of nothing.
   */
  private const REQUIRED_IDENTIFIERS = [
    'dependencySerializationTraitProperty.unsupportedReadOnlyProperty',
    'dependencySerializationTraitProperty.unsupportedPrivateProperty',
    'drupal.entityStorageDirectInjection',
    'varTag.nativeType',
  ];

  /**
   * Both configs derive their suppressions; neither declares its own.
   */
  public function testBothConfigsIncludeTheSharedSuppressionsAndNeitherRestatesThem(): void {
    $repoRoot = self::requireMonorepoRoot();
    $shared = $repoRoot . '/modules/apex/phpstan-ignores.neon';

    $this->assertFileExists(
      $shared,
      'The single copy of this tree\'s PHPStan suppressions is missing. Both '
      . 'configs include it, so neither can analyze anything without it.',
    );

    $sharedText = (string) file_get_contents($shared);

    // Only declaration lines count: a substring search passes on a deleted
    // suppression because every identifier is also named in the comment
    // explaining it.
    preg_match_all(
      '/^\s*identifier:\s*(\S+)\s*$/m',
      $sharedText,
      $matches,
    );
    $declared = $matches[1];

    // Control: without it the test passes on an emptied file.
    foreach (self::REQUIRED_IDENTIFIERS as $identifier) {
      $this->assertContains(
        $identifier,
        $declared,
        sprintf(
          'phpstan-ignores.neon no longer DECLARES a suppression for %s. If '
          . 'that rule was genuinely fixed in code, delete this row from the '
          . 'test in the same commit; if not, 63 findings have just come '
          . "back. Declared identifiers found: %s",
          $identifier,
          $declared === [] ? '(none)' : implode(', ', $declared),
        ),
      );
    }

    foreach (['phpstan.neon', 'modules/apex/phpstan.neon'] as $relative) {
      $path = $repoRoot . '/' . $relative;
      $this->assertFileExists($path);
      $text = (string) file_get_contents($path);

      $this->assertStringContainsString(
        'phpstan-ignores.neon',
        $text,
        $relative . ' no longer includes the shared suppressions. The two '
        . 'configs are then free to disagree again, which is what made the '
        . 'error count depend on which one you happened to run.',
      );

      $this->assertDoesNotMatchRegularExpression(
        '/^\s*ignoreErrors:/m',
        $text,
        $relative . ' declares its own ignoreErrors block. That is the second '
        . 'owner of a fact that already has one (Decision Principle 1) — put '
        . 'the entry in modules/apex/phpstan-ignores.neon instead.',
      );
    }
  }

  /**
   * The shared file reaches the tarball, so the packaged gate can resolve it.
   */
  public function testTheSharedFileIsNotExportIgnoredOutOfTheTarball(): void {
    $repoRoot = self::requireMonorepoRoot();
    $attributes = $repoRoot . '/modules/apex/.gitattributes';
    $this->assertFileExists($attributes);

    $lines = preg_split('/\R/', (string) file_get_contents($attributes)) ?: [];
    $offenders = [];
    foreach ($lines as $number => $line) {
      $trimmed = trim($line);
      if ($trimmed === '' || str_starts_with($trimmed, '#')) {
        continue;
      }
      if (!str_contains($trimmed, 'export-ignore')) {
        continue;
      }
      $pattern = (string) strtok($trimmed, " \t");
      if ($this->patternWouldExclude($pattern, 'phpstan-ignores.neon')) {
        $offenders[] = sprintf('line %d: %s', $number + 1, $trimmed);
      }
    }

    $this->assertSame(
      [],
      $offenders,
      "modules/apex/.gitattributes now export-ignores the shared PHPStan\n"
      . "suppressions. Every local run stays green and the packaged config\n"
      . "fatals on a missing include the first time anyone analyzes an\n"
      . "unpacked tarball. Offending rule(s):\n" . implode("\n", $offenders),
    );

    // Control: a scanner that matches nothing and a file that excludes
    // nothing produce the identical empty result.
    $this->assertTrue(
      $this->patternWouldExclude('/phpstan-ignores.neon', 'phpstan-ignores.neon'),
      'The exclusion matcher cannot recognize a rule that plainly names the '
      . 'file, so its empty result above proved nothing.',
    );
    $this->assertFalse(
      $this->patternWouldExclude('/docs', 'phpstan-ignores.neon'),
      'The exclusion matcher reports a match for an unrelated rule, so it '
      . 'would fail this test on any .gitattributes at all.',
    );
  }

  /**
   * Whether a gitattributes pattern would cover a module-root file.
   *
   * Deliberately narrow: it answers only for a file at the module root, where
   * phpstan-ignores.neon lives; anything broader would re-implement
   * gitattributes matching.
   *
   * @param string $pattern
   *   The pattern from the .gitattributes line.
   * @param string $file
   *   The module-root-relative filename to test.
   *
   * @return bool
   *   TRUE when the pattern would cover that file.
   */
  private function patternWouldExclude(string $pattern, string $file): bool {
    $normalized = ltrim($pattern, '/');
    if ($normalized === $file) {
      return TRUE;
    }
    // phpcs:ignore Drupal.Functions.DiscouragedFunctions.Discouraged -- Test-only glob match; core has no equivalent.
    return fnmatch($normalized, $file) || fnmatch($normalized, '/' . $file);
  }

}
