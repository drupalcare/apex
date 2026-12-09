<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Traits;

/**
 * Finds the APEX monorepo root, for tests that read files outside the module.
 *
 * The monorepo holds `modules/apex` beside the repository-level trees the
 * governance tests read: `docs/`, `tools/`, `themes/`, the root lint configs
 * and the sibling `modules/apex_builder`. A drupal.org checkout holds only the
 * module, at whatever depth the site puts it (`web/modules/custom/apex`,
 * `web/modules/contrib/apex`), so counting `dirname(__DIR__, n)` levels above
 * the module resolves to an unrelated directory there and every such test
 * fails or, worse, scans nothing and passes.
 *
 * This is the ONE place a test may look above `modules/apex`.
 * `Drupal\Tests\apex\Unit\TestPathsStayInsideModuleDriftTest` fails on any
 * other `dirname(__DIR__, n)` under `modules/apex` that climbs out of it.
 *
 * A test that needs the root calls ::requireMonorepoRoot(). It tells two
 * cases apart that must never be confused:
 * - this module is not checked out inside the monorepo (the drupal.org
 *   package): the test skips with a reason, so a drupal.org run reports the
 *   governance tests as skipped rather than failed;
 * - it IS the monorepo, but a repository-level tree is missing or renamed:
 *   the test FAILS and names the path. A skip there would quietly switch off
 *   every governance test while the suite stays green.
 * Where the root is complete it returns the same directory the counted
 * `dirname()` calls did, so no assertion changes there.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
trait MonorepoRootTrait {

  /**
   * Returns the APEX monorepo root, or NULL outside the monorepo.
   *
   * The candidate is two levels above the module (`<root>/modules/apex`). It
   * counts as the monorepo only when its `modules/apex` IS this module and
   * its `composer.json` is the monorepo's own manifest (package name
   * `drupalcare/apex`), so a Drupal root that merely has a `modules/`
   * directory, or even a `docs/` or `themes/apex_theme` of its own, is not
   * mistaken for it.
   *
   * This answers "is this the monorepo?" only. It does not check that the
   * repository-level trees are there; ::requireMonorepoRoot() does, and fails
   * when one is missing. A data provider may call this method, because it
   * never skips or fails.
   *
   * @return string|null
   *   Absolute path with no trailing slash, or NULL when this module is not
   *   checked out inside the APEX monorepo.
   */
  protected static function monorepoRoot(): ?string {
    // The answer cannot change during a run, so it is worked out once per
    // class that uses this trait (each gets its own copy of the static).
    // FALSE means "not computed yet", because NULL is a real answer.
    static $cached = FALSE;
    if ($cached !== FALSE) {
      return $cached;
    }

    // tests/src/Traits -> tests/src -> tests -> the apex module.
    $module = dirname(__DIR__, 3);
    $root = dirname($module, 2);
    $cached = NULL;

    if (realpath($root . '/modules/apex') !== realpath($module)) {
      return NULL;
    }
    $manifest = $root . '/composer.json';
    if (!is_file($manifest)) {
      return NULL;
    }
    $package = json_decode((string) file_get_contents($manifest), TRUE);
    if (!is_array($package) || ($package['name'] ?? NULL) !== 'drupalcare/apex') {
      return NULL;
    }

    $cached = $root;
    return $root;
  }

  /**
   * Returns the APEX monorepo root; skips outside it, fails if it is broken.
   *
   * Outside the monorepo the test is skipped with a reason. Inside it, every
   * repository-level tree the governance tests read must exist: a missing or
   * renamed one fails the test and names the path, rather than skipping.
   *
   * Call it from a test method or setUp(), never from a data provider: a
   * skip or failure thrown there is reported as an invalid provider. A
   * provider uses ::monorepoRoot() and lets the test body call this.
   *
   * @return string
   *   Absolute path with no trailing slash.
   */
  protected static function requireMonorepoRoot(): string {
    $root = self::monorepoRoot();
    if ($root === NULL) {
      self::markTestSkipped('Needs the APEX monorepo: this module is not checked out at <root>/modules/apex beside the drupalcare/apex composer.json.');
    }
    foreach (['docs', 'tools', 'themes/apex_theme'] as $tree) {
      if (!is_dir($root . '/' . $tree)) {
        self::fail(sprintf('This is the APEX monorepo (%s), but %s/%s is missing. A renamed or deleted repository-level tree must not silently skip the tests that read it.', $root, $root, $tree));
      }
    }

    return $root;
  }

}
