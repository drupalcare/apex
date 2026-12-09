<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit;

use Drupal\Tests\apex\Traits\MonorepoRootTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * A local eslint run resolves the same rules drupal.org resolves.
 *
 * Core's `.eslintrc.passing.json` turns off `no-continue`, `no-shadow` and
 * `default-case`, and drupal.org's eslint job uses that config; a local run
 * using core's strict `.eslintrc.json` would enforce rules the release
 * pipeline never applies.
 *
 * drupal.org's job symlinks core's `.eslintrc.passing.json`
 * one directory ABOVE the project, and `modules/apex/.eslintrc.json`
 * deliberately does not set `root`, so that config cascades in
 * (`.gitlab-ci.yml:152-158` states the design). Locally there was nothing
 * above `modules/apex`, so eslint fell through to the repo root's
 * `.eslintrc.json`, which extends core's strict config.
 * `modules/.eslintrc.json` now reproduces the placement.
 *
 * The failure is silent and delayed in both directions:
 *
 * - Delete `modules/.eslintrc.json` and nothing goes red; JS is judged by
 *   stricter rules than ship, surfacing weeks later as a rejected commit.
 * - Add `"root": true` to `modules/apex/.eslintrc.json` and CI's cascade
 *   stops reaching the module, changing the pipeline's rules unnoticed.
 *
 * It asserts the mechanism, not a copy of the rule list: the rules checked
 * are read back out of core's own passing config.
 *
 * Do not fix a failure by pointing `modules/apex/.eslintrc.json` at core with
 * a relative path: the module is `modules/apex` here and
 * `web/modules/custom/apex` in CI, so one relative path cannot be right in
 * both. Placement above the project is the mechanism.
 */
#[Group('apex')]
final class EslintResolvesDrupalOrgRulesDriftTest extends TestCase {

  use MonorepoRootTrait;

  /**
   * The harness config, one directory above the project, as CI places it.
   */
  private const HARNESS = 'modules/.eslintrc.json';

  /**
   * The project config whose cascade CI depends on.
   */
  private const PROJECT = 'modules/apex/.eslintrc.json';

  /**
   * The config drupal.org's eslint job actually applies.
   */
  private const PASSING = 'core/.eslintrc.passing.json';

  /**
   * The harness config exists and extends core's passing config.
   */
  public function testTheHarnessConfigExtendsCoresPassingConfig(): void {
    $path = $this->root() . '/' . self::HARNESS;

    self::assertFileExists(
      $path,
      self::HARNESS . " is missing.\n"
      . "Without it a local eslint run falls through to the repo root's\n"
      . "config, which extends core's STRICT ruleset, and the pre-commit hook\n"
      . 'then rejects commits drupal.org accepts.'
    );

    $extends = $this->readJsonWithComments($path)['extends'] ?? NULL;
    self::assertIsString(
      $extends,
      self::HARNESS . ' must declare a single "extends" string.'
    );
    self::assertStringEndsWith(
      '.eslintrc.passing.json',
      $extends,
      self::HARNESS . ' must extend core\'s PASSING config, not its strict '
      . 'one. Found: ' . $extends
    );

    // The path has to resolve from the file's own directory, which is the
    // half that broke when this was attempted inside the project instead.
    $resolved = realpath(dirname($path) . '/' . $extends);
    self::assertIsString(
      $resolved,
      'The extends path "' . $extends . '" does not resolve from '
      . dirname(self::HARNESS) . '. ESLint fails with exit 2 when it cannot '
      . 'find a config to extend from.'
    );
  }

  /**
   * The project config must not set `root`, or CI's cascade cannot reach it.
   */
  public function testTheProjectConfigLeavesTheCascadeOpen(): void {
    $config = $this->readJsonWithComments(
      $this->root() . '/' . self::PROJECT
    );

    self::assertArrayNotHasKey(
      'root',
      $config,
      self::PROJECT . " must not set \"root\".\n"
      . "drupal.org's eslint job places core's passing config one directory\n"
      . "ABOVE the project and relies on the cascade reaching this file.\n"
      . '`"root": true` severs that, silently changing which rules CI applies.'
    );
  }

  /**
   * Every rule core's passing config disables is disabled for us too.
   *
   * Read back from core rather than restated here, so this follows core
   * instead of pinning a list that can drift away from it.
   */
  public function testTheRulesDrupalOrgDisablesAreDisabledLocally(): void {
    $passing = $this->readJsonWithComments(
      $this->root() . '/' . self::PASSING
    );
    $disabled = [];
    foreach (($passing['rules'] ?? []) as $rule => $setting) {
      if ($setting === 'off' || $setting === 0) {
        $disabled[] = (string) $rule;
      }
    }

    // An empty read and a config that disables nothing look identical.
    self::assertGreaterThan(
      5,
      count($disabled),
      'Core\'s passing config appears to disable ' . count($disabled)
      . ' rules, too few to be the real file. Fix the reader before '
      . 'trusting a PASS.'
    );

    // The harness only has to chain to that file; the chain is what carries
    // every one of these, now and when core edits the list.
    $extends = $this->readJsonWithComments(
      $this->root() . '/' . self::HARNESS
    )['extends'] ?? '';
    self::assertStringEndsWith(
      '.eslintrc.passing.json',
      (string) $extends,
      'The harness no longer chains to the config that disables: '
      . implode(', ', array_slice($disabled, 0, 6)) . ' …'
    );

    // The three that actually bit, named so a failure says why it matters.
    foreach (['no-continue', 'no-shadow', 'default-case'] as $rule) {
      self::assertContains(
        $rule,
        $disabled,
        'Core stopped disabling "' . $rule . '". This test assumed it did, '
        . 'because 29 local errors in 9 files were that rule set. Re-measure '
        . 'before changing anything.'
      );
    }
  }

  /**
   * Reads a JSON config that may carry whole-line `//` comments.
   *
   * ESLint's eslintrc parser accepts those; `json_decode` does not. It also
   * rejects unknown top-level keys, which is why the rationale in
   * `modules/.eslintrc.json` is comments rather than a `_comment` property.
   *
   * @param string $path
   *   Absolute path to the config.
   *
   * @return array<string, mixed>
   *   The decoded config.
   */
  private function readJsonWithComments(string $path): array {
    $raw = (string) file_get_contents($path);
    $stripped = (string) preg_replace('#^\s*//.*$#m', '', $raw);
    $decoded = json_decode($stripped, TRUE);
    self::assertIsArray(
      $decoded,
      $path . ' is not valid JSON once whole-line comments are removed: '
      . json_last_error_msg()
    );

    return $decoded;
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
