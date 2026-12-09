<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit;

use Drupal\Tests\apex\Traits\MonorepoRootTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * The two rulesets agree on which files are PHP.
 *
 * A ruleset without the `extensions` argument makes PHPCS fall back to its
 * defaults (`.js`, `.css`, `.inc` included) and lint JavaScript and CSS with
 * PHP sniffs.
 *
 * The duplication cannot be derived away: PHPCS honors `<arg>` only from the
 * ruleset it was invoked with, never from an included one. The root file is
 * invoked for harness runs and the module file for packaged runs, so each
 * needs its own copy, and the copy you cannot delete is pinned.
 */
#[Group('apex')]
final class PhpcsExtensionParityDriftTest extends TestCase {

  use MonorepoRootTrait;

  /**
   * Both rulesets declare the same file extensions.
   */
  public function testBothRulesetsDeclareTheSameExtensions(): void {
    $module = $this->extensions(dirname(__DIR__, 3) . '/phpcs.xml');
    $root = $this->extensions(self::requireMonorepoRoot() . '/phpcs.xml.dist');

    // Control: the comparison below is satisfied by two files that both
    // declare nothing.
    $this->assertNotNull(
      $module,
      'modules/apex/phpcs.xml declares no `extensions` argument. Without it '
      . 'PHPCS lints .js and .css files with PHP sniffs.',
    );
    $this->assertNotNull(
      $root,
      'The repo-root phpcs.xml.dist declares no `extensions` argument.',
    );

    $this->assertSame($root, $module, sprintf(
      "The two PHPCS rulesets disagree about which files are PHP:\n"
      . "  root   phpcs.xml.dist    : %s\n"
      . "  module phpcs.xml (ships) : %s\n\n"
      . "PHPCS reads `<arg>` only from the ruleset it was invoked with, so "
      . "each file needs its own copy and the copies must match. A packaged "
      . "run that sees a different file set from the harness run is a gate "
      . "measuring something the maintainer never measures.",
      $root ?? '(none)',
      $module ?? '(none)',
    ));
  }

  /**
   * The declared extension list still contains what PHP actually is here.
   *
   * Parity alone is satisfied by two files agreeing on a list missing
   * `module`, which would silently stop linting every `*.module` file.
   */
  public function testTheExtensionListCoversDrupalPhpFiles(): void {
    $declared = $this->extensions(dirname(__DIR__, 3) . '/phpcs.xml');
    $this->assertNotNull($declared);

    foreach (['php', 'module', 'install', 'inc', 'theme'] as $needed) {
      $this->assertStringContainsString($needed, (string) $declared, sprintf(
        'The ruleset no longer lists `%s`, so those files stop being linted '
        . 'and the run still exits 0.',
        $needed,
      ));
    }
  }

  /**
   * The `extensions` argument a ruleset declares.
   *
   * @param string $file
   *   The ruleset path.
   *
   * @return string|null
   *   The declared value, or NULL when the file declares none.
   */
  private function extensions(string $file): ?string {
    if (!is_file($file)) {
      return NULL;
    }
    $matched = preg_match(
      '/<arg\s+name="extensions"\s+value="([^"]*)"/',
      (string) file_get_contents($file),
      $m,
    );

    return $matched === 1 ? $m[1] : NULL;
  }

}
