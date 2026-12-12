<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Every README's stated core requirement equals its own module's info.yml.
 *
 * `core_version_requirement` in the `.info.yml` is what Drupal enforces at
 * install and the owner of the fact; the README's copy exists for a human and
 * is pinned instead of derived. A README that understates the floor tells a
 * site owner they are supported when the install will refuse them.
 *
 * The minimum counts are the control: "every claim matches" is satisfiable by
 * a scan that finds no claims. Every README carries `## Requirements`
 * with the constraint, so `testEveryReadmeStatesACoreVersion` requires it.
 *
 * A pin proves only the form it matches, so the backtick form
 * (``Drupal core `^11.3` ``) and the prose form ("Drupal 11.3+ design
 * system") are pinned separately;
 * `testEveryProseFloorMatchesItsOwnModule` is the second.
 */
#[Group('apex')]
final class ReadmeCoreVersionDriftTest extends TestCase {

  /**
   * Prose that names a Drupal version WITHOUT claiming a support floor.
   *
   * Needle => why it is not a floor. Each entry states when a core API
   * arrived, not what the module runs on, so it does not move with the floor.
   * An explicit list beats a regex that silently widens; the control below
   * asserts each needle is still present.
   */
  private const NOT_A_SUPPORT_FLOOR = [
    'Hooks are object-oriented (Drupal 11.1+)' =>
      'core history: OOP hooks arrived in 11.1 and stay arrived in 11.3',
  ];

  /**
   * Every README that states a core version states its own module's.
   */
  public function testEveryReadmeStatesItsOwnModulesCoreRequirement(): void {
    $mismatched = [];
    $claiming = 0;

    foreach ($this->modules() as $name => $dir) {
      $declared = $this->declaredCoreVersion($dir . '/' . $name . '.info.yml');
      $stated = $this->statedCoreVersion($dir . '/README.md');

      if ($declared === NULL || $stated === NULL) {
        continue;
      }
      $claiming++;

      if ($declared !== $stated) {
        $mismatched[] = sprintf(
          '%s: README says "%s", info.yml says "%s"',
          $name,
          $stated,
          $declared,
        );
      }
    }

    // Control: the assertion below passes on a scan that matched nothing.
    $this->assertGreaterThanOrEqual(
      30,
      $claiming,
      'Expected at least 30 READMEs to state a core version. A smaller number '
      . 'means this scan stopped finding them, not that the suite stopped '
      . 'stating them — and the assertion below would then be vacuous.',
    );

    $this->assertSame([], $mismatched, sprintf(
      "%d README(s) state a core requirement their own module does not "
      . "declare:\n  %s\n\n`core_version_requirement` is what Drupal enforces "
      . "at install, so a README that understates it tells a site owner they "
      . "are supported when the install will refuse them.",
      count($mismatched),
      implode("\n  ", $mismatched),
    ));
  }

  /**
   * Every README states the core version.
   *
   * Also the only assertion covering the NULL branch of
   * `statedCoreVersion()`. A README that loses its Requirements section
   * fails here.
   */
  public function testEveryReadmeStatesACoreVersion(): void {
    $silent = [];
    foreach ($this->modules() as $name => $dir) {
      if (!is_file($dir . '/README.md')) {
        continue;
      }
      if ($this->statedCoreVersion($dir . '/README.md') === NULL) {
        $silent[] = $name;
      }
    }

    $this->assertSame([], $silent, sprintf(
      "%d README(s) state no core version:\n  %s\n\nSince the template "
      . "sweep every README carries `## Requirements` with the constraint. A "
      . "silent one has lost that section.",
      count($silent),
      implode("\n  ", $silent),
    ));
  }

  /**
   * Every PROSE floor claim states its own module's floor.
   *
   * The first sentence of the Overview is what a reader reads first; the
   * backtick form above is what a careful reader checks. Both are pinned.
   */
  public function testEveryProseFloorMatchesItsOwnModule(): void {
    $wrong = [];
    $claims = 0;

    foreach ($this->modules() as $name => $dir) {
      $declared = $this->declaredFloor($dir . '/' . $name . '.info.yml');
      if ($declared === NULL) {
        continue;
      }

      foreach ($this->proseFloors($dir . '/README.md') as $stated) {
        $claims++;
        if ($stated !== $declared) {
          $wrong[] = sprintf(
            '%s: README prose says %s+, info.yml floor is %s',
            $name,
            $stated,
            $declared,
          );
        }
      }
    }

    // Control: a scan that stopped matching would satisfy the assertion
    // below. The floor is well under the real count.
    $this->assertGreaterThanOrEqual(
      30,
      $claims,
      'Expected at least 30 READMEs to state the floor in prose. Fewer means '
      . 'this scan stopped finding them, not that the suite stopped saying it.',
    );

    $this->assertSame([], $wrong, sprintf(
      "%d README(s) state a floor in prose that their own module does not "
      . "declare:\n  %s\n\nThis is the sentence a reader reads FIRST, so a "
      . "wrong one here is read more often than a wrong backtick constraint.",
      count($wrong),
      implode("\n  ", $wrong),
    ));
  }

  /**
   * Every declared non-floor exclusion is really present in the suite.
   *
   * An entry that matches nothing removes nothing yet looks load-bearing; if
   * a needle disappears this fails so the entry gets re-decided.
   */
  public function testEveryDeclaredNonFloorStillExists(): void {
    $corpus = '';
    foreach ($this->modules() as $dir) {
      $readme = $dir . '/README.md';
      if (is_file($readme)) {
        $corpus .= (string) file_get_contents($readme);
      }
    }
    $parent = dirname(__DIR__, 3) . '/README.md';
    if (is_file($parent)) {
      $corpus .= (string) file_get_contents($parent);
    }

    foreach (self::NOT_A_SUPPORT_FLOOR as $needle => $why) {
      // Required by the recursive-domain-guard sniff on any keyed foreach;
      // the keys here are constant strings.
      if (!is_string($needle)) {
        continue;
      }
      $this->assertStringContainsString($needle, $corpus, sprintf(
        'Excluded as "%s", but that text is nowhere in the suite. An '
        . 'exclusion that matches nothing narrows this scan for no reason.',
        $why,
      ));
    }
  }

  /**
   * The minimum core version an info.yml's constraint admits.
   *
   * `^11.3 || ^12` floors at 11.3: reading only the first alternative is
   * correct here but would not be for a constraint written in the other order.
   *
   * @param string $file
   *   The info.yml path.
   *
   * @return string|null
   *   The floor as `major.minor`, or NULL when none is declared.
   */
  private function declaredFloor(string $file): ?string {
    $declared = $this->declaredCoreVersion($file);
    if ($declared === NULL) {
      return NULL;
    }

    return preg_match('/\^(\d+\.\d+)/', $declared, $m) === 1 ? $m[1] : NULL;
  }

  /**
   * Every `Drupal X.Y+` a README states as a support floor.
   *
   * @param string $file
   *   The README path.
   *
   * @return list<string>
   *   Each floor as `major.minor`, in the order stated.
   */
  private function proseFloors(string $file): array {
    if (!is_file($file)) {
      return [];
    }
    $text = (string) file_get_contents($file);

    foreach (array_keys(self::NOT_A_SUPPORT_FLOOR) as $needle) {
      $text = str_replace($needle, '', $text);
    }

    preg_match_all('/Drupal (\d+\.\d+)\+/', $text, $m);

    return $m[1];
  }

  /**
   * Every APEX sub-module directory, keyed by machine name.
   *
   * @return array<string, string>
   *   Machine name => absolute directory path.
   */
  private function modules(): array {
    $root = dirname(__DIR__, 3) . '/modules';
    $found = glob($root . '/apex_*', GLOB_ONLYDIR);
    $modules = [];

    foreach (is_array($found) ? $found : [] as $dir) {
      $modules[basename($dir)] = $dir;
    }

    return $modules;
  }

  /**
   * The core_version_requirement an info.yml declares.
   *
   * Read with a regex, not a YAML parser, to report the literal string a
   * human reads.
   *
   * @param string $file
   *   The info.yml path.
   *
   * @return string|null
   *   The declared constraint, or NULL when the file declares none.
   */
  private function declaredCoreVersion(string $file): ?string {
    if (!is_file($file)) {
      return NULL;
    }
    $matched = preg_match(
      '/^core_version_requirement:\s*(.+)$/m',
      (string) file_get_contents($file),
      $m,
    );

    return $matched === 1 ? trim($m[1], " \t'\"") : NULL;
  }

  /**
   * The core version a README states, if it states one.
   *
   * @param string $file
   *   The README path.
   *
   * @return string|null
   *   The stated constraint, or NULL when the README makes no such claim.
   */
  private function statedCoreVersion(string $file): ?string {
    if (!is_file($file)) {
      return NULL;
    }
    $matched = preg_match(
      '/Drupal core `([^`]+)`/',
      (string) file_get_contents($file),
      $m,
    );

    return $matched === 1 ? trim($m[1]) : NULL;
  }

}
