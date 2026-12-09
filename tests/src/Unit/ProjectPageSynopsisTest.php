<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit;

use Drupal\Tests\apex\Traits\MonorepoRootTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * The drupal.org project-page synopsis fits its budget and states true facts.
 *
 * The synopsis is the Summary field on the d.o. project page and the string
 * Project Browser shows inside Drupal. Its 200-character limit truncates an
 * over-long value rather than rejecting it, in a listing nobody is watching.
 *
 * It also pins the two numbers it states ("38 optional sub-modules" and
 * "Drupal 11.3+"), whose owners are the module directories and every
 * `info.yml`'s `core_version_requirement`. A synopsis is hand-written prose so
 * it cannot be derived; the 39th sub-module turns this red.
 *
 * It checks for a handful of words drupal.org's own guidance names and does
 * not grade tone. See `docs/requirements/project-page.md` § 2.
 *
 * @see docs/requirements/project-page.md
 */
#[Group('apex')]
final class ProjectPageSynopsisTest extends TestCase {

  use MonorepoRootTrait;

  /**
   * The hard drupal.org limit on the Summary field, in characters.
   */
  private const BUDGET = 200;

  /**
   * Words drupal.org's guidance calls overselling, lowercased.
   *
   * Deliberately short. A long list would start rejecting honest words, and
   * the value here is catching the obvious slip, not policing vocabulary.
   */
  private const HYPERBOLE = [
    'best', 'ultimate', 'revolutionary', 'powerful', 'amazing',
    'blazing', 'seamless', 'cutting-edge', 'world-class', 'effortless',
  ];

  /**
   * The synopsis fits the field it is written for.
   */
  public function testTheSynopsisFitsTheProjectBrowserBudget(): void {
    $synopsis = $this->synopsis();

    $this->assertLessThanOrEqual(
      self::BUDGET,
      mb_strlen($synopsis),
      sprintf(
        'The project-page Summary is %d characters against a %d budget. '
        . 'drupal.org truncates rather than rejects, so this would be lost '
        . 'silently in Project Browser. Shorten it in '
        . 'docs/requirements/project-page.md.',
        mb_strlen($synopsis),
        self::BUDGET,
      ),
    );
  }

  /**
   * The synopsis exists and says something.
   *
   * The control for every other assertion in this class. An empty string is
   * under budget, contains no hyperbole and states no wrong number — it passes
   * everything here while being the worst possible synopsis. An absent block
   * and a good one must not produce the same green.
   */
  public function testTheSynopsisIsNotEmptyOrTrivial(): void {
    $synopsis = $this->synopsis();

    $this->assertGreaterThan(
      80,
      mb_strlen($synopsis),
      'The synopsis is shorter than 80 characters. Either the markers have '
      . 'moved and this class is measuring nothing, or the Summary no longer '
      . 'says what APEX is. Both are failures and they look identical.',
    );
  }

  /**
   * The sub-module count in the synopsis matches the suite on disk.
   */
  public function testTheStatedSubModuleCountIsTrue(): void {
    $synopsis = $this->synopsis();
    $actual = count($this->subModules());

    $this->assertGreaterThan(
      30,
      $actual,
      'Found ' . $actual . ' sub-module directories. The glob has stopped '
      . 'matching, so the assertion below would compare against a wrong '
      . 'number rather than catching one.',
    );

    $this->assertMatchesRegularExpression(
      '/\b' . $actual . '\b/',
      $synopsis,
      sprintf(
        'The synopsis does not state the real sub-module count (%d). It is '
        . 'the first number a stranger reads about APEX; update it in '
        . 'docs/requirements/project-page.md.',
        $actual,
      ),
    );
  }

  /**
   * The core version in the synopsis is the floor every module declares.
   */
  public function testTheStatedCoreVersionIsTheRealFloor(): void {
    $floors = [];

    foreach ($this->subModules() as $dir) {
      $info = $dir . '/' . basename($dir) . '.info.yml';
      if (!is_file($info)) {
        continue;
      }
      $body = (string) file_get_contents($info);
      if (preg_match('/^core_version_requirement:\s*(.+)$/m', $body, $m) === 1) {
        $floors[trim($m[1], " \t'\"")] = TRUE;
      }
    }

    $this->assertNotSame(
      [],
      $floors,
      'No core_version_requirement was parsed from any sub-module. The '
      . 'assertion below cannot fail, so it would prove nothing.',
    );

    foreach (array_keys($floors) as $floor) {
      $this->assertStringContainsString(
        '11.3',
        (string) $floor,
        'A sub-module declares "' . $floor . '", which is not the 11.3 floor '
        . 'the project-page synopsis promises. Either the module is wrong or '
        . 'the synopsis is.',
      );
    }

    $this->assertStringContainsString(
      '11.3',
      $this->synopsis(),
      'The synopsis no longer names the core version. It is the first thing a '
      . 'site builder checks before downloading anything.',
    );
  }

  /**
   * The synopsis avoids the words drupal.org names as overselling.
   */
  public function testTheSynopsisAvoidsHyperbole(): void {
    $lower = mb_strtolower($this->synopsis());
    $found = [];

    foreach (self::HYPERBOLE as $word) {
      if (preg_match('/\b' . preg_quote($word, '/') . '\b/', $lower) === 1) {
        $found[] = $word;
      }
    }

    $this->assertSame([], $found, sprintf(
      'The synopsis uses %s. drupal.org asks maintainers to avoid hyperbole '
      . 'and not oversell. State what it does instead.',
      implode(', ', $found),
    ));
  }

  /**
   * The synopsis text, whitespace normalized to one line.
   *
   * @return string
   *   The synopsis as drupal.org would store it.
   */
  private function synopsis(): string {
    $file = self::requireMonorepoRoot() . '/docs/requirements/project-page.md';
    $this->assertFileExists($file);

    $matched = preg_match(
      '/<!-- APEX-SYNOPSIS -->\n(.*?)\n<!-- \/APEX-SYNOPSIS -->/s',
      (string) file_get_contents($file),
      $m,
    );

    $this->assertSame(
      1,
      $matched,
      'No APEX-SYNOPSIS block in docs/requirements/project-page.md. Without '
      . 'it every test in this class measures an empty string and passes.',
    );

    return trim((string) preg_replace('/\s+/', ' ', $m[1]));
  }

  /**
   * Every APEX sub-module directory.
   *
   * @return list<string>
   *   Absolute directory paths.
   */
  private function subModules(): array {
    $found = glob(dirname(__DIR__, 3) . '/modules/apex_*', GLOB_ONLYDIR);

    return is_array($found) ? array_values($found) : [];
  }

}
