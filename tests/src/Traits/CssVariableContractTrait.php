<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Traits;

/**
 * Shared machinery for pinning a module's CSS custom-property NAME contract.
 *
 * The fact and its owner are recorded in `docs/architecture/SOURCE-OF-TRUTH.md`
 * ("The NAME of a custom property a module emits"): `--apex-<module>-*` is
 * written in PHP by the emitting module and again in CSS by every stylesheet
 * that reads it, in two trees (the module's own `css/**` and
 * `apex_theme/css/**`). CSS cannot read a PHP constant, so the name is the
 * interface and the only guard is a test comparing the two sides.
 *
 * Shared rather than copied per module: the owner and stylesheet roots are
 * supplied by the consuming class, and the scanning lives here once. The
 * roster of emitting modules is not restated; it is owned by the registry row
 * and pinned by `Drupal\Tests\apex\Unit\CssVariableEmitterRosterDriftTest`.
 *
 * No lint can replace it: an unmatched `var()` is not a CSS error, it
 * computes to nothing and the page still renders.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
trait CssVariableContractTrait {

  use MonorepoRootTrait;

  /**
   * Absolute path to the repository root.
   *
   * Resolved by MonorepoRootTrait rather than by counting `dirname()` levels,
   * which differ for a parent-module test, a sub-module test and a trait.
   * Outside the monorepo (a drupal.org checkout) the test skips: the
   * stylesheet roots it compares live in `themes/`.
   */
  private function repositoryRoot(): string {
    return self::requireMonorepoRoot();
  }

  /**
   * Concatenates every stylesheet under the given repo-relative roots.
   *
   * Fails loudly on a missing root: a moved path would otherwise make every
   * assertion pass by examining an empty string.
   *
   * @param list<string> $roots
   *   Repo-relative directories to scan.
   *
   * @return string
   *   The concatenated CSS.
   */
  private function readStylesheets(array $roots): string {
    $out = '';
    foreach ($roots as $relative) {
      $dir = $this->repositoryRoot() . '/' . $relative;
      if (!is_dir($dir)) {
        self::fail(sprintf(
          'Stylesheet root %s does not exist. The path moved, and this test '
          . 'would otherwise pass by scanning nothing.',
          $relative,
        ));
      }
      $iterator = new \RecursiveIteratorIterator(
        new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
      );
      foreach ($iterator as $file) {
        if ($file instanceof \SplFileInfo && $file->getExtension() === 'css') {
          $out .= (string) file_get_contents($file->getPathname()) . "\n";
        }
      }
    }
    return $out;
  }

  /**
   * Property names READ via var() in the given CSS.
   *
   * @param string $css
   *   Concatenated stylesheet text.
   * @param string $prefix
   *   The property prefix to match, e.g. `--apex-table-`.
   *
   * @return list<string>
   *   Sorted unique names.
   */
  private function consumedProperties(string $css, string $prefix): array {
    return $this->matchAll(
      '/var\(\s*(' . preg_quote($prefix, '/') . '[a-z0-9-]+)/',
      $css,
    );
  }

  /**
   * Property names DECLARED (assigned) in the given CSS.
   *
   * A declaration is an assignment, never a `var()` fallback: a fallback is a
   * second copy of a default, so counting it as an owner would defeat the
   * point.
   *
   * @param string $css
   *   Concatenated stylesheet text.
   * @param string $prefix
   *   The property prefix to match.
   *
   * @return list<string>
   *   Sorted unique names.
   */
  private function declaredProperties(string $css, string $prefix): array {
    return $this->matchAll(
      '/(?:^|[;{])\s*(' . preg_quote($prefix, '/') . '[a-z0-9-]+)\s*:/m',
      $css,
    );
  }

  /**
   * Returns sorted unique capture group 1 of every match.
   *
   * @param string $pattern
   *   The regex to run.
   * @param string $subject
   *   The text to scan.
   *
   * @return list<string>
   *   Sorted unique matches.
   */
  private function matchAll(string $pattern, string $subject): array {
    preg_match_all($pattern, $subject, $matches);
    $found = array_values(array_unique($matches[1]));
    sort($found);
    return $found;
  }

  /**
   * Asserts the scan works, then that the contract holds in both directions.
   *
   * The control runs first: both contract assertions are negatives, which a
   * scanner that read nothing also satisfies.
   *
   * @param list<string> $produced
   *   Property names the module emits, read from its owning constant.
   * @param list<string> $consumed
   *   Property names read via var().
   * @param list<string> $declared
   *   Property names assigned in CSS.
   * @param string $knownConsumed
   *   A name known to be both emitted and read — the scanner's control.
   */
  private function assertPropertyContract(
    array $produced,
    array $consumed,
    array $declared,
    string $knownConsumed,
  ): void {
    self::assertNotEmpty(
      $produced,
      'The owning constant resolved to an empty list, so the assertions '
      . 'below compare nothing against nothing.',
    );
    self::assertContains($knownConsumed, $consumed, sprintf(
      'The stylesheet scan did not find %s, which is known to be both emitted '
      . 'and read. The scan is broken, so the results below are meaningless '
      . 'rather than green.',
      $knownConsumed,
    ));

    $orphans = array_values(array_diff($produced, $consumed));
    self::assertSame([], $orphans, sprintf(
      'These properties are emitted but no stylesheet reads them: %s. The '
      . 'matching setting paints nothing.',
      implode(', ', $orphans),
    ));

    $owned = array_unique(array_merge($produced, $declared));
    $unowned = array_values(array_diff($consumed, $owned));
    self::assertSame([], $unowned, sprintf(
      'These properties are read by CSS but neither emitted nor declared '
      . 'anywhere: %s. An unmatched var() is invalid at computed-value time; '
      . 'it does not fall through to a lower layer.',
      implode(', ', $unowned),
    ));
  }

}
