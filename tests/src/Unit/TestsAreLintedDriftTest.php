<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit;

use Drupal\Tests\apex\Traits\MonorepoRootTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * The shipped ruleset lints test code, and cannot quietly stop.
 *
 * A blanket `<exclude-pattern>*&#47;tests/*</exclude-pattern>` in
 * `modules/apex/phpcs.xml` reads as housekeeping, but the repo-root
 * `phpcs.xml.dist` includes that ruleset and the pre-commit hook resolves
 * through the root, so no test file anywhere would ever be linted. The gate
 * aimed at does not have the exclusion: Drupal core lints its own tests
 * (`core/phpcs.xml.dist` has only per-sniff carve-outs, :93 excluding tests
 * from `Drupal.Files.LineLength` alone and :274 including them for
 * `DeclareStrictTypes`), and `cloudflare_purge` ships no `phpcs.xml` at all,
 * so its green d.o. job linted its tests under the stock Drupal standard.
 *
 * It reads the ruleset, not the tree, so it proves the exclusion has not come
 * back, not that the tree is clean; that is the pre-commit hook's job.
 *
 * @see https://www.drupal.org/project/apex
 */
#[Group('apex')]
final class TestsAreLintedDriftTest extends TestCase {

  use MonorepoRootTrait;

  /**
   * The shipped ruleset carries no blanket tests exclusion.
   */
  public function testTheShippedRulesetDoesNotExcludeTestCode(): void {
    $patterns = $this->rulesetExcludePatterns();

    // Control: a parse that found nothing and a ruleset that excludes
    // nothing are indistinguishable, so assert on an exclusion that must stay.
    $this->assertContains(
      '*/vendor/*',
      $patterns,
      'The parser found no vendor exclusion, so it is reading the wrong '
      . 'file or the wrong element. Fix the parser before trusting the '
      . 'assertion below, which an empty list would satisfy for free.',
    );

    $this->assertNotContains(
      '*/tests/*',
      $patterns,
      "modules/apex/phpcs.xml excludes every path under tests/ again.\n\n"
      . 'The repo-root phpcs.xml.dist includes this ruleset, so that one '
      . "line switches test linting off for the WHOLE repository, and the\n"
      . "pre-commit hook goes on reporting success on files it never read.\n"
      . 'Drupal core carves out per SNIFF, not per path '
      . '(core/phpcs.xml.dist:93 and :274) -- do the same.',
    );
  }

  /**
   * The recursive-domain-guard carve-out survives, with its reason.
   */
  public function testTheDomainGuardCarveOutIsScopedToOneSniff(): void {
    $xml = $this->ruleset();

    $rules = $xml->xpath('//rule[@ref="Apex.Arrays.RecursiveDomainGuard"]');
    $this->assertNotEmpty(
      $rules,
      'The Apex.Arrays.RecursiveDomainGuard rule element is gone. It is the '
      . 'one sniff carved out for test code, and it is carved out because '
      . 'its premise is absent there: the guard protects RUNTIME traversal '
      . 'of arrays whose keys APEX did not write, while a test loops over a '
      . 'literal fixture it declared itself. 19 of the 270 hidden errors '
      . 'were this sniff, every one of them such a loop.',
    );

    $excluded = [];
    foreach ($rules[0]->{'exclude-pattern'} as $pattern) {
      $excluded[] = (string) $pattern;
    }

    $this->assertSame(
      ['*/tests/*'],
      $excluded,
      'The domain-guard carve-out no longer names exactly the test tree. '
      . 'Widening it would switch the sniff off for shipped code, which is '
      . 'the only place it does any work.',
    );
  }

  /**
   * The harness ruleset still delegates to the shipped one.
   */
  public function testTheHarnessRulesetStillIncludesTheModuleRuleset(): void {
    $root = self::requireMonorepoRoot() . '/phpcs.xml.dist';
    $xml = simplexml_load_file($root);
    $this->assertNotFalse($xml, "Could not parse {$root}.");

    $refs = [];
    foreach ($xml->rule as $rule) {
      $refs[] = (string) $rule['ref'];
    }

    $this->assertContains(
      './modules/apex/phpcs.xml',
      $refs,
      'The harness ruleset no longer includes the module ruleset, so the '
      . 'two gates can now disagree about the same code and the '
      . 'test-linting decision above stops reaching the pre-commit hook.',
    );
  }

  /**
   * Reads the ruleset-level exclude patterns from the shipped ruleset.
   *
   * @return list<string>
   *   The patterns, in document order.
   */
  private function rulesetExcludePatterns(): array {
    $patterns = [];
    foreach ($this->ruleset()->{'exclude-pattern'} as $pattern) {
      $patterns[] = (string) $pattern;
    }
    return $patterns;
  }

  /**
   * Parses the shipped ruleset.
   *
   * @return \SimpleXMLElement
   *   The parsed modules/apex/phpcs.xml.
   */
  private function ruleset(): \SimpleXMLElement {
    $path = dirname(__DIR__, 3) . '/phpcs.xml';
    $xml = simplexml_load_file($path);
    $this->assertNotFalse($xml, "Could not parse {$path}.");
    return $xml;
  }

}
