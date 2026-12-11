<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit;

use Drupal\Tests\apex\Traits\MonorepoRootTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * A CHANGELOG may not name a file that does not exist.
 *
 * A path inside a CHANGELOG is a claim that the thing shipped, so a past-tense
 * mention of a file that exists neither in the working tree nor anywhere in
 * `git log --all --diff-filter=A` describes a superseded plan, not the
 * release.
 *
 * Deliberately not asserted:
 *
 *   - a token starting with `.`: a bare extension fragment, as in "ships a
 *     `.component.yml`".
 *   - a token containing `*`, `<`, `>` or `?`: a glob or a placeholder
 *     (`block.block.apex_studio_*.yml`, `<sub_theme>_default.yml`).
 *   - a token followed by the correction marker below: a claim about
 *     something deliberately removed before release is honest once it says so,
 *     and the marker makes "corrected" machine-readable.
 *
 * The controls below narrow the scan against known positives.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex')]
final class ChangelogPathClaimDriftTest extends TestCase {

  use MonorepoRootTrait;

  /**
   * The marker that records a claim as deliberately-removed work.
   */
  private const CORRECTED = '*(removed before release';

  /**
   * File extensions a path-shaped token may carry.
   */
  private const EXTENSIONS = [
    'php', 'module', 'inc', 'install', 'theme', 'yml', 'twig', 'css', 'js',
    'json', 'neon', 'xml', 'md', 'mjs', 'txt',
  ];

  /**
   * The repository root.
   */
  private static function repoRoot(): string {
    return self::requireMonorepoRoot();
  }

  /**
   * Every project that ships a CHANGELOG as a release note.
   *
   * @return array<string, string>
   *   Project directory, relative to the repo root, keyed by project name.
   */
  private static function projects(): array {
    $root = self::repoRoot();
    $found = [];

    foreach (['modules/apex', 'modules/apex_builder'] as $dir) {
      if (is_file("$root/$dir/CHANGELOG.md")) {
        $found[basename($dir)] = $dir;
      }
    }
    $themes = glob("$root/themes/apex_*", GLOB_ONLYDIR) ?: [];
    foreach ($themes as $dir) {
      if (is_file("$dir/CHANGELOG.md")) {
        $found[basename($dir)] = 'themes/' . basename($dir);
      }
    }

    return $found;
  }

  /**
   * Every tracked path in the repository, and an index of their basenames.
   *
   * @return array{0: array<string, true>, 1: array<string, true>}
   *   The full path set, then the basename set.
   */
  private static function trackedPaths(): array {
    static $cache = NULL;
    if ($cache !== NULL) {
      return $cache;
    }

    $root = escapeshellarg(self::repoRoot());
    $out = (string) shell_exec("git -C $root ls-files 2>/dev/null");
    $paths = array_filter(explode("\n", $out));

    $full = $bases = [];
    foreach ($paths as $path) {
      $full[$path] = TRUE;
      $bases[basename($path)] = TRUE;
    }

    $cache = [$full, $bases];

    return $cache;
  }

  /**
   * Basenames of every file ever ADDED on any branch.
   *
   * A file that was renamed or deliberately deleted is not a false claim about
   * having existed, so history counts as existing.
   *
   * @return array<string, true>
   *   Basenames.
   */
  private static function historicBasenames(): array {
    static $cache = NULL;
    if ($cache !== NULL) {
      return $cache;
    }

    $root = escapeshellarg(self::repoRoot());
    $out = (string) shell_exec(
      "git -C $root log --all --pretty=format: --name-only "
      . '--diff-filter=A 2>/dev/null'
    );

    $cache = [];
    foreach (array_filter(explode("\n", $out)) as $path) {
      $cache[basename($path)] = TRUE;
    }

    return $cache;
  }

  /**
   * Path-shaped tokens in one CHANGELOG, with their line numbers.
   *
   * @param string $file
   *   The CHANGELOG path.
   *
   * @return list<array{token: string, line: int}>
   *   The tokens that are genuinely path-shaped.
   */
  private static function claims(string $file): array {
    $exts = implode('|', self::EXTENSIONS);
    // A backticked token ending in one of the extensions, optionally followed
    // by `:12` or `:12-34`, which this project uses for a file:line citation.
    $pattern = '/`([^`\s]+\.(?:' . $exts . '))(?::\d+(?:-\d+)?)?`(.{0,40})/';

    $out = [];
    foreach (file($file) ?: [] as $index => $line) {
      if (preg_match_all($pattern, $line, $matches, PREG_SET_ORDER) < 1) {
        continue;
      }
      foreach ($matches as $match) {
        $token = $match[1];
        $tail = $match[2] ?? '';
        if (str_starts_with($token, '.')) {
          continue;
        }
        if (preg_match('/[*<>?]/', $token) === 1) {
          continue;
        }
        if (str_contains($tail, self::CORRECTED)) {
          continue;
        }
        $out[] = ['token' => $token, 'line' => $index + 1];
      }
    }

    return $out;
  }

  /**
   * Whether a claimed path can be resolved anywhere it might legitimately be.
   *
   * @param string $token
   *   The claimed path.
   * @param string $project
   *   The project directory, relative to the repo root.
   *
   * @return bool
   *   TRUE when the claim stands.
   */
  private static function resolves(string $token, string $project): bool {
    [$full, $bases] = self::trackedPaths();

    if (isset($full[$token]) || isset($full["$project/$token"])) {
      return TRUE;
    }
    if (is_file(self::repoRoot() . "/$project/$token")) {
      return TRUE;
    }
    // A CHANGELOG reasonably names just the file: a component lives at
    // components/<name>/<name>.twig, a template under templates/.
    $base = basename($token);

    return isset($bases[$base]) || isset(self::historicBasenames()[$base]);
  }

  /**
   * No CHANGELOG names a path that cannot be resolved.
   */
  public function testNoChangelogClaimsFileThatDoesNotExist(): void {
    $projects = self::projects();
    $this->assertNotEmpty($projects, 'No projects with a CHANGELOG were found.');

    $bad = [];
    $seen = 0;

    foreach ($projects as $project) {
      $file = self::repoRoot() . "/$project/CHANGELOG.md";
      foreach (self::claims($file) as $claim) {
        $seen++;
        if (!self::resolves($claim['token'], $project)) {
          $bad[] = sprintf(
            '%s/CHANGELOG.md:%d names `%s`',
            $project,
            $claim['line'],
            $claim['token'],
          );
        }
      }
    }

    // Control: a broken regex yields an empty token set, which makes the
    // assertion below pass vacuously. The floor is 20 because, measured on
    // 2026-12-10, 32 tokens parse from the three CHANGELOGs that still name
    // paths (apex 7, apex_builder 7, apex_theme 21). It was 50 when the twelve
    // sub-theme CHANGELOGs held about a hundred; they were cut to one-line
    // stubs on 2026-12-06..08 and now name no path. A matcher that is broken
    // yields 0, so 20 still fails it.
    $this->assertGreaterThan(
      20,
      $seen,
      sprintf(
        'Only %d path-shaped tokens were parsed from %d CHANGELOGs. The '
        . 'matcher is broken, and an empty scan reads exactly like a clean '
        . 'one.',
        $seen,
        count($projects),
      ),
    );

    $this->assertSame([], $bad, sprintf(
      "%d CHANGELOG claim(s) name a file that is in neither the working tree "
      . "nor git history. A CHANGELOG is a release note, so each of these "
      . "tells a stranger that something shipped which did not. Either fix "
      . "the path, or mark the claim '%s …)' if the work was deliberately "
      . "removed before release:\n  %s",
      count($bad),
      self::CORRECTED,
      implode("\n  ", $bad),
    ));
  }

  /**
   * CONTROL: the three skip rules skip, and nothing else does.
   *
   * Each is a known false positive; a happy-path-only test would miss it.
   */
  public function testTheSkipRulesAreNarrowerThanTheyLook(): void {
    $root = self::repoRoot();
    $file = tempnam(sys_get_temp_dir(), 'apex-changelog-claims');
    $this->assertNotFalse($file);

    file_put_contents($file, implode("\n", [
      '- ships a `.component.yml` per component',
      '- the glob `block.block.apex_studio_*.yml`',
      '- the placeholder `apex_schemes.scheme.<sub_theme>_default.yml`',
      '- `definitely-absent-file.twig` *(removed before release — see Corrected)*',
      '- `also-definitely-absent.twig` with no marker at all',
    ]));

    $tokens = array_column(self::claims($file), 'token');
    unlink($file);

    $this->assertSame(
      ['also-definitely-absent.twig'],
      $tokens,
      'The skip rules must drop the bare fragment, the glob, the placeholder '
      . 'and the corrected claim — and must keep the unmarked one. Anything '
      . 'else means this test either flags noise or sees nothing.',
    );

    // The survivor must genuinely fail to resolve, or the assertion above
    // tests the matcher while the real check passes everything.
    $this->assertFalse(
      self::resolves('also-definitely-absent.twig', 'themes/apex_studio'),
      'A file that does not exist must not resolve.',
    );
    $this->assertTrue(
      self::resolves('apex_studio.theme', 'themes/apex_studio'),
      'A file that does exist must resolve — without this, the check above '
      . 'would pass even if resolution were broken for everything.',
    );
    $this->assertDirectoryExists($root);
  }

}
