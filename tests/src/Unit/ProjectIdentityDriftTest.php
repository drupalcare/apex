<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * The project's identity is stated once, correctly, on every surface.
 *
 * Surfaces that state the project's Drupal floor besides the manifests:
 * `composer.json`, `package.json`, `phpcs/Apex/ruleset.xml`, `.ai-rules.md`,
 * the onboarding guide and the release-readiness checklist.
 * `ReadmeCoreVersionDriftTest` walks only READMEs and asks whether each
 * module's README agrees with its own manifest; this asks whether every
 * non-README surface stating the project's identity agrees with the project's
 * owner, `apex.info.yml`'s `core_version_requirement` (the copy Drupal
 * enforces at install). Prose cannot be generated from YAML, so the copies
 * are pinned.
 *
 * The count is the control: "every claim matches" is satisfied by a scan that
 * finds no claims, so a minimum fails in that case.
 */
#[Group('apex')]
final class ProjectIdentityDriftTest extends TestCase {

  /**
   * The non-README surfaces that state this project's identity.
   *
   * Paths relative to the module root. An explicit list rather than a walk: a
   * walk would sweep in every module README, pinned elsewhere against its own
   * manifest, and the two pins would disagree about any module deliberately
   * declaring a narrower core range.
   */
  private const IDENTITY_SURFACES = [
    'composer.json',
    'package.json',
    'phpcs/Apex/ruleset.xml',
    '.ai-rules.md',
    'docs/guides/onboarding.md',
    'docs/reference/release-readiness-checklist.md',
  ];

  /**
   * Prose that names a Drupal version WITHOUT claiming a support floor.
   *
   * Needle => why it is not a floor. Each entry states when a core API
   * arrived, which does not move with the floor. A readable list beats a
   * regex that silently widens; the staleness control below asserts each
   * needle is present.
   */
  private const NOT_A_SUPPORT_FLOOR = [
    'All module hooks use Drupal 11.1+' =>
      'core history: OOP hooks arrived in 11.1 and stay arrived in 11.3',
  ];

  /**
   * Every identity surface states the project's own floor.
   */
  public function testEveryIdentitySurfaceStatesTheProjectFloor(): void {
    $owner = $this->ownerFloor();
    $this->assertNotNull(
      $owner,
      'apex.info.yml declares no core_version_requirement. It is the owner of '
      . 'this fact, so without it there is nothing to compare against and '
      . 'every assertion below would be vacuous.',
    );

    $wrong = [];
    $claims = 0;

    foreach (self::IDENTITY_SURFACES as $relative) {
      if (!is_string($relative)) {
        continue;
      }
      foreach ($this->statedFloors($relative) as $stated) {
        $claims++;
        if ($stated !== $owner) {
          $wrong[] = sprintf(
            '%s says Drupal %s+, apex.info.yml floors at %s',
            $relative,
            $stated,
            $owner,
          );
        }
      }
    }

    $this->assertGreaterThanOrEqual(
      6,
      $claims,
      sprintf(
        'Expected at least 6 floor claims across the identity surfaces, '
        . 'found %d. Fewer means this scan stopped finding them, not that '
        . 'the project stopped stating them — and the assertion below would '
        . 'then pass on an empty result.',
        $claims,
      ),
    );

    $this->assertSame([], $wrong, sprintf(
      "%d identity surface(s) state a floor the project does not declare:\n"
      . "  %s\n\n`core_version_requirement` is what Drupal enforces at "
      . "install. composer.json in particular is read by packaging tools and "
      . "by anyone browsing the project, so a stale floor there is read far "
      . "more often than a stale one in a module README.",
      count($wrong),
      implode("\n  ", $wrong),
    ));
  }

  /**
   * The stated sub-module count equals the number of directories on disk.
   *
   * A second identity fact whose owner is the filesystem; a count in prose is
   * never re-checked once written.
   */
  public function testStatedSubModuleCountMatchesTheFilesystem(): void {
    $root = dirname(__DIR__, 3);
    $found = glob($root . '/modules/apex_*', GLOB_ONLYDIR);
    $actual = count(is_array($found) ? $found : []);

    $this->assertGreaterThanOrEqual(
      30,
      $actual,
      'Found fewer than 30 sub-module directories. That is this scan '
      . 'breaking, not the suite shrinking, and it would make the '
      . 'comparison below meaningless.',
    );

    $guide = $root . '/docs/guides/onboarding.md';
    $this->assertFileExists($guide);
    $text = (string) file_get_contents($guide);

    $matched = preg_match('/(\d+) sub-modules/', $text, $m);
    $this->assertSame(
      1,
      $matched,
      'The onboarding guide no longer states a sub-module count. If the '
      . 'sentence was removed on purpose, remove this test with it; do not '
      . 'let it pass silently on a surface it can no longer read.',
    );

    $this->assertSame((string) $actual, $m[1], sprintf(
      'The onboarding guide says %s sub-modules; %d directories exist. The '
      . 'filesystem owns this fact.',
      $m[1],
      $actual,
    ));
  }

  /**
   * Every declared non-floor exclusion is really present.
   *
   * An entry that matches nothing removes nothing yet looks load-bearing; if
   * a needle disappears this fails so the entry gets re-decided.
   */
  public function testEveryDeclaredNonFloorStillExists(): void {
    $corpus = '';
    foreach (self::IDENTITY_SURFACES as $relative) {
      if (!is_string($relative)) {
        continue;
      }
      $file = dirname(__DIR__, 3) . '/' . $relative;
      if (is_file($file)) {
        $corpus .= (string) file_get_contents($file);
      }
    }

    foreach (self::NOT_A_SUPPORT_FLOOR as $needle => $why) {
      if (!is_string($needle)) {
        continue;
      }
      $this->assertStringContainsString($needle, $corpus, sprintf(
        'Excluded as "%s", but that text is nowhere in the identity '
        . 'surfaces. An exclusion that matches nothing narrows this scan '
        . 'for no reason.',
        $why,
      ));
    }
  }

  /**
   * Every identity surface this test claims to walk actually exists.
   *
   * Otherwise deleting or renaming one turns its pin off silently.
   */
  public function testEveryIdentitySurfaceExists(): void {
    $missing = [];
    foreach (self::IDENTITY_SURFACES as $relative) {
      if (!is_string($relative)) {
        continue;
      }
      if (!is_file(dirname(__DIR__, 3) . '/' . $relative)) {
        $missing[] = $relative;
      }
    }

    $this->assertSame([], $missing, sprintf(
      "%d identity surface(s) named by this test do not exist:\n  %s\n\n"
      . "A surface that is gone is a pin that silently stopped running.",
      count($missing),
      implode("\n  ", $missing),
    ));
  }

  /**
   * The floor the project's own manifest declares.
   *
   * `^11.3 || ^12` floors at 11.3: the first `^X.Y` is the lowest admitted
   * release.
   *
   * @return string|null
   *   The floor as `major.minor`, or NULL when none is declared.
   */
  private function ownerFloor(): ?string {
    $file = dirname(__DIR__, 3) . '/apex.info.yml';
    if (!is_file($file)) {
      return NULL;
    }
    $matched = preg_match(
      '/^core_version_requirement:\s*(.+)$/m',
      (string) file_get_contents($file),
      $m,
    );
    if ($matched !== 1) {
      return NULL;
    }

    return preg_match('/\^(\d+\.\d+)/', $m[1], $v) === 1 ? $v[1] : NULL;
  }

  /**
   * Every `Drupal X.Y+` a surface states as a support floor.
   *
   * @param string $relative
   *   Path relative to the module root.
   *
   * @return list<string>
   *   Each floor as `major.minor`, in the order stated.
   */
  private function statedFloors(string $relative): array {
    $file = dirname(__DIR__, 3) . '/' . $relative;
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

}
