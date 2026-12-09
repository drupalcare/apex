<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit;

use Drupal\Tests\apex\Traits\MonorepoRootTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * The rule-enforcement register names gates that exist, and only four statuses.
 *
 * `docs/architecture/RULE-ENFORCEMENT-REGISTER.md` maps each numbered rule in
 * `CLAUDE.md` to the gate that enforces it: a document making claims about
 * other files, so a renamed, deleted or misremembered test name leaves it
 * asserting enforcement that does not exist.
 *
 * It does not check that a named test enforces the rule it is filed under.
 * It checks the two things a machine can decide:
 *
 *   1. every `*Test` the register names exists as a file on disk;
 *   2. every status is one of the four the register's own header promises.
 *
 * A floor makes an empty parse fail: a register whose table shape changed
 * would otherwise pass every assertion.
 *
 * @see docs/architecture/RULE-ENFORCEMENT-REGISTER.md
 * @see docs/planning/apex-tasks-to-html.py
 */
#[Group('apex')]
final class RuleRegisterNamesRealTestsDriftTest extends TestCase {

  use MonorepoRootTrait;

  /**
   * The register, relative to the repository root.
   */
  private const REGISTER = 'docs/architecture/RULE-ENFORCEMENT-REGISTER.md';

  /**
   * Where a named test may live.
   *
   * All three owned trees, because the register maps rules that span them
   * (`NonAsciiInCodeDriftTest` grades `themes/**`, `MediaFeatureValueDriftTest`
   * does not).
   */
  private const TREES = ['modules/apex', 'modules/apex_builder', 'themes'];

  /**
   * The only statuses the register may use.
   *
   * The same four are declared in the register's header and in
   * `apex-tasks-to-html.py`'s `REGISTER_STATUSES`; this asserts the document
   * side.
   */
  private const STATUSES = ['ENFORCED', 'PARTIAL', 'NEEDS CHECKING', 'NO GATE'];

  /**
   * Every `*Test` name the register cites exists as a file.
   */
  public function testEveryNamedGateExists(): void {
    $doc = $this->register();
    $named = $this->namedTests($doc);

    $missing = [];
    foreach ($named as $name) {
      if ($this->findTestFile($name) === NULL) {
        $missing[] = $name;
      }
    }

    self::assertSame([], $missing, sprintf(
      "%s names %d test(s) that do not exist in %s:\n  %s\n\n"
      . "A register naming a missing gate is worse than a register with a "
      . "blank: it reads as verified. Either the test was renamed (fix the "
      . "register) or it was deleted (the rule is no longer enforced, and the "
      . "status must change to say so).",
      self::REGISTER,
      count($missing),
      implode(', ', self::TREES),
      implode("\n  ", $missing)
    ));

    // Floor: a register that named no gate would pass the assertion above.
    self::assertGreaterThanOrEqual(15, count($named), sprintf(
      '%s names only %d test(s). It named 23 when this gate was written, so '
      . 'either many rules lost their gate or the citation format changed and '
      . 'this scan can no longer see it.',
      self::REGISTER,
      count($named)
    ));
  }

  /**
   * Every row's status is one of the four the register promises.
   */
  public function testEveryStatusIsOneOfTheFour(): void {
    $rows = $this->rows($this->register());

    $wrong = [];
    foreach ($rows as $id => $status) {
      if (!in_array($status, self::STATUSES, TRUE)) {
        $wrong[] = "{$id} => '{$status}'";
      }
    }

    self::assertSame([], $wrong, sprintf(
      "%s uses status values it does not define:\n  %s\n\nAllowed: %s.\n\n"
      . "The four are not decoration. PARTIAL means real coverage over part of "
      . "the population; NEEDS CHECKING means nobody has established whether a "
      . "gate exists; NO GATE means somebody looked. A hedge like "
      . "'ENFORCED for attachments' collapses two of those into a word that "
      . "reads as the first one -- the register's first draft did exactly that "
      . "on rule 13.",
      self::REGISTER,
      implode("\n  ", $wrong),
      implode(', ', self::STATUSES)
    ));

    self::assertGreaterThanOrEqual(20, count($rows), sprintf(
      '%s parsed only %d row(s). The table shape changed, and an unparsed '
      . 'register renders as "no rule is enforced" -- a far more convincing '
      . 'lie than an empty section.',
      self::REGISTER,
      count($rows)
    ));
  }

  /**
   * The scan can tell a real test name from an invented one, both directions.
   *
   * A resolver that always finds a file, or never extracts a name, passes
   * `testEveryNamedGateExists`. The positive half plants a citation-shaped
   * name and requires it to be reported; the negative half requires a genuine
   * test not to be.
   */
  public function testTheScan(): void {
    $real = 'InlineSvgIconClassTest';
    $fake = 'IconContractDriftTest';

    // The negative control is a real class.
    self::assertNotNull(
      $this->findTestFile($real),
      "Control failed: {$real} exists in this repo and the resolver cannot "
      . 'find it, so every "missing" verdict this test produces is suspect.'
    );

    // The positive control is a name that has never existed; if the resolver
    // "finds" it, it is matching something other than a file.
    self::assertNull(
      $this->findTestFile($fake),
      "Control failed: {$fake} has never existed in this project, so a "
      . 'resolver that finds it would pass this gate on any name at all.'
    );

    // The extractor must pick names out of register prose: citations appear
    // inside backticks, with `::method` suffixes, and inside bold runs.
    $names = $this->namedTests(
      "| R1 | x | y | **ENFORCED** -- `SomeThingDriftTest`, and\n"
      . "`OtherThingTest::testAMethodName()` too | **ENFORCED** |\n"
    );
    self::assertContains('SomeThingDriftTest', $names);
    self::assertContains('OtherThingTest', $names,
      'A citation written as ClassName::method() must yield the CLASS name; '
      . 'the register cites specific methods for several rules.');
  }

  /**
   * Reads the register.
   *
   * @return string
   *   Its contents.
   */
  private function register(): string {
    $path = $this->root() . '/' . self::REGISTER;
    self::assertFileExists($path, sprintf(
      'The rule-enforcement register is missing. It is the source of the '
      . 'board\'s "Rule checks" tab, so its absence silently empties a '
      . 'published page -- if it moved, fix %s and the RULE_REGISTER constant '
      . 'in docs/planning/apex-tasks-to-html.py.',
      basename(__FILE__)
    ));
    return (string) file_get_contents($path);
  }

  /**
   * Every distinct PHPUnit class name cited in the given text.
   *
   * @param string $doc
   *   Register markdown.
   *
   * @return list<string>
   *   Class names, sorted, without duplicates.
   */
  private function namedTests(string $doc): array {
    preg_match_all('/\b([A-Z][A-Za-z0-9]*Test)\b/', $doc, $matches);
    $names = array_values(array_unique($matches[1]));
    sort($names);
    return $names;
  }

  /**
   * Each register row's id mapped to its status word.
   *
   * @param string $doc
   *   Register markdown.
   *
   * @return array<string, string>
   *   Row id => status.
   */
  private function rows(string $doc): array {
    $rows = [];
    foreach (explode("\n", $doc) as $line) {
      $line = trim($line);
      if ($line === '' || $line[0] !== '|') {
        continue;
      }
      // Escaped pipes are cell content, not separators.
      $cells = explode('|', trim(str_replace('\\|', "\0", $line), '|'));
      if (count($cells) !== 5) {
        continue;
      }
      $id = trim($cells[0]);
      // Uppercase-initial ids keep the header row and the |---| separator out.
      if (preg_match('/^[A-Z][A-Za-z0-9-]*$/', $id) !== 1) {
        continue;
      }
      if (preg_match('/\*\*([A-Z][A-Z ]*[A-Z])\*\*/', trim($cells[4]), $found) === 1) {
        $rows[$id] = $found[1];
      }
      else {
        $rows[$id] = trim($cells[4]);
      }
    }
    return $rows;
  }

  /**
   * Locates a test class file by name across the owned trees.
   *
   * @param string $class
   *   Unqualified class name.
   *
   * @return string|null
   *   Absolute path, or NULL when nothing ships it.
   */
  private function findTestFile(string $class): ?string {
    foreach (self::TREES as $tree) {
      $base = $this->root() . '/' . $tree;
      if (!is_dir($base)) {
        continue;
      }
      $walker = new \RecursiveIteratorIterator(
        new \RecursiveDirectoryIterator($base, \FilesystemIterator::SKIP_DOTS)
      );
      foreach ($walker as $file) {
        if ($file->getFilename() === $class . '.php') {
          return $file->getPathname();
        }
      }
    }
    return NULL;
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
