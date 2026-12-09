<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * The camelCaps exemption stays a property, and the rest of the sniff bites.
 *
 * Test names are sentence-shaped (`testEveryReadmeStatesACoreVersion`), so
 * every method contains a run of two capitals and none contains an
 * underscore. The sniff calls `Common::isCamelCaps($name, FALSE, TRUE,
 * $this->strict)` (`ValidFunctionNameSniff.php:77`) and `$strict` defaults to
 * TRUE (`CamelCapsFunctionNameSniff.php:79`); strict mode rejects adjacent
 * capitals, an acronym rule rather than a camelCase rule.
 *
 * So the options are not "exempt the sniff or rename the methods": a blanket
 * `<exclude>` loses the half of the sniff that still earns its place, and
 * `strict=false` flags only `test_a_snake_case_method`. This test pins that
 * second line, since the property is cheap to simplify into an exclusion and
 * the two look identical from the gate's exit code.
 *
 * Still stricter than Drupal core, whose `core/phpcs.xml.dist` allowlist
 * names this sniff only inside a comment at `:110` (`ValidClassName` `:113`
 * and `ValidVariableName` `:116` are listed).
 */
#[Group('apex')]
final class ValidFunctionNameStrictnessDriftTest extends TestCase {

  /**
   * The exemption is a relaxed `strict` property, never an exclusion.
   */
  public function testTheRulesetRelaxesStrictnessRatherThanExcluding(): void {
    $ruleset = $this->ruleset();

    // Control: a file that dropped the rule block altogether would satisfy
    // the assertions below, which is the exclusion route.
    $this->assertMatchesRegularExpression(
      '/<rule\s+ref="Drupal\.NamingConventions\.ValidFunctionName"/',
      $ruleset,
      'modules/apex/phpcs.xml no longer configures ValidFunctionName. The '
      . 'suite-wide exemption for sentence-shaped test names has to be a '
      . 'declared property with its reason, not an absence.',
    );

    $this->assertMatchesRegularExpression(
      '/<property\s+name="strict"\s+value="false"\s*\/>/',
      $ruleset,
      'The `strict` property is gone from modules/apex/phpcs.xml. Restoring '
      . 'strict mode turns 379 sentence-shaped test names red; replacing it '
      . 'with an <exclude> silences the whole sniff, including genuine '
      . 'snake_case method names it still catches today.',
    );

    $this->assertDoesNotMatchRegularExpression(
      '/<exclude\s+name="Drupal\.NamingConventions\.ValidFunctionName/',
      $ruleset,
      'ValidFunctionName is being excluded rather than relaxed. The '
      . 'measurement behind the 2026-08-28 decision was that zero of the 379 '
      . 'reported names were actually snake_case, so an exclusion gives up '
      . 'real coverage to solve a problem it does not have.',
    );
  }

  /**
   * The surviving half of the sniff still has something to catch.
   *
   * A relaxed rule is defensible only while the rest holds: no method in the
   * suite carries a snake_case name.
   */
  public function testNoMethodInTheSuiteUsesASnakeCaseName(): void {
    $offenders = [];
    $scanned = 0;

    foreach ($this->classFiles() as $file) {
      $source = (string) file_get_contents($file);
      $matched = preg_match_all(
        '/^[ \t]+(?:(?:public|protected|private|static|final|abstract)\s+)*'
        . 'function\s+&?([A-Za-z0-9_]+)\s*\(/m',
        $source,
        $matches,
      );
      if ($matched === FALSE) {
        continue;
      }
      foreach ($matches[1] as $name) {
        // PHP's own magic methods are underscored by definition.
        if (str_starts_with($name, '__')) {
          continue;
        }
        $scanned++;
        if (str_contains($name, '_')) {
          $offenders[] = basename($file) . '::' . $name;
        }
      }
    }

    // Control first: a scan that reads nothing reports zero offenders (an
    // empty PHPCS queue also exits 0).
    $this->assertGreaterThan(4000, $scanned, sprintf(
      'Only %d methods were scanned, against 5,987 measured on 2026-08-28. '
      . 'The walk or the pattern is broken, so the zero below means nothing.',
      $scanned,
    ));

    $this->assertSame([], $offenders, sprintf(
      "Snake_case method names found, which the relaxed sniff still rejects:\n"
      . "  %s\n\n"
      . 'Either rename them, or the `strict=false` property in '
      . 'modules/apex/phpcs.xml is no longer the narrow exemption it was '
      . 'measured to be.',
      implode("\n  ", $offenders),
    ));
  }

  /**
   * The APEX ruleset's contents.
   *
   * @return string
   *   The raw XML.
   */
  private function ruleset(): string {
    $path = dirname(__DIR__, 3) . '/phpcs.xml';
    $this->assertFileExists($path);

    return (string) file_get_contents($path);
  }

  /**
   * Every PHP file in the suite that holds classes rather than hooks.
   *
   * Procedural `.module` hook implementations are snake_case by Drupal's own
   * standard, so they are deliberately out of scope here.
   *
   * @return list<string>
   *   Absolute file paths.
   */
  private function classFiles(): array {
    $root = dirname(__DIR__, 3);
    $found = [];

    $iterator = new \RecursiveIteratorIterator(
      new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS),
    );
    foreach ($iterator as $file) {
      $path = (string) $file->getPathname();
      if (!str_ends_with($path, '.php')) {
        continue;
      }
      if (!str_contains($path, '/src/') && !str_contains($path, '/tests/')) {
        continue;
      }
      $found[] = $path;
    }
    sort($found);

    return $found;
  }

}
