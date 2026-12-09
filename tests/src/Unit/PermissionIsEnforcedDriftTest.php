<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit;

use Drupal\Tests\apex\Traits\MonorepoRootTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Every permission the suite declares is checked by something that ships.
 *
 * A permission appears on `/admin/people/permissions` and a site owner
 * grants it believing it restricts something. One that nothing checks
 * promises a restriction that does not exist.
 *
 * It searches for the permission string, not for a way of checking it: the
 * suite enforces permissions through routing `_permission:`, `admin_permission`
 * in a config entity attribute, `hasPermission()`, `allowedIfHasPermission()`,
 * a `private const PERMISSION` (`apex_injector` ThemeSettingsSubscriber) and
 * `apex_ai_bridge` `AiFunctionCall` plugins. A list of spellings goes stale;
 * a false pass costs a missed pin, a false fail costs the gate's credibility.
 *
 * It does not judge whether the check is in the right place or whether the
 * description matches the grant. `apex_color.permissions.yml` legitimately
 * declares nothing (a tombstone), so an empty file is not a finding.
 *
 * The red-proof is ::testTheScannerCanSeeAKnownPositiveAndNegative(): it
 * plants an unchecked permission and requires exactly that one be reported.
 * See `docs/planning/SECURITY-ADVISORY-WATCH.md`.
 */
#[Group('apex')]
final class PermissionIsEnforcedDriftTest extends TestCase {

  use MonorepoRootTrait;

  /**
   * Trees graded. `themes/**` declares no permissions, so it is not scanned.
   *
   * @var list<string>
   */
  private const TREES = ['modules/apex', 'modules/apex_builder'];

  /**
   * File extensions that can hold an enforcement site.
   *
   * @var list<string>
   */
  private const CODE_EXTENSIONS = [
    'php',
    'yml',
    'module',
    'install',
    'twig',
  ];

  /**
   * Every declared permission is named by something other than its own file.
   */
  public function testEveryDeclaredPermissionIsEnforcedSomewhere(): void {
    $declared = $this->declaredPermissions();
    $unenforced = [];

    foreach ($declared as $permission => $declaringFile) {
      if ($this->enforcementSite($permission, $declaringFile) === NULL) {
        $unenforced[] = $permission . '  (declared in '
          . $this->relative($declaringFile) . ')';
      }
    }

    // Floor: catches a traversal that drops a tree while tolerating normal
    // churn in the permission count.
    self::assertGreaterThanOrEqual(
      15,
      count($declared),
      'Only ' . count($declared) . ' declared permission(s) were found across '
      . 'the module trees, against 18 at the time this test was written. A '
      . 'materially smaller number means the traversal or the key pattern is '
      . 'broken, not that the suite shed its permissions.'
    );

    self::assertSame(
      [],
      $unenforced,
      sprintf(
        "%d declared permission(s) are checked by nothing that ships.\n\n"
        . "A permission appears on /admin/people/permissions with a title and "
        . "a description. A site owner grants it and believes they have "
        . "changed who can do something. If nothing checks the key, the UI "
        . "promises a restriction that does not exist.\n\n"
        . "Fix it by checking the permission where the capability lives -- a "
        . "route requirement, an access handler, an entity type's "
        . "admin_permission, or a plugin -- or by deleting the declaration if "
        . "the capability went away.\n\n  %s",
        count($unenforced),
        implode("\n  ", $unenforced)
      )
    );
  }

  /**
   * The scanner reports a permission nothing checks, and accepts a real one.
   *
   * Both directions: a scanner that never reports would pass the test above
   * forever, and one that fails everything would be useless.
   */
  public function testTheScannerCanSeeAKnownPositiveAndNegative(): void {
    // Weak half: the search can return NULL.
    self::assertNull(
      $this->enforcementSite('administer a permission nobody checks', ''),
      'The scanner found an enforcement site for a permission that does not '
      . 'exist, so it would never report a real one.'
    );

    // Strong half: a declared permission checked by nothing must be
    // reported, not merely absent from a lookup.
    $planted = 'administer apex nonexistent capability';
    $population = $this->declaredPermissions() + [$planted => ''];
    $reported = [];
    foreach ($population as $permission => $declaringFile) {
      if ($this->enforcementSite($permission, $declaringFile) === NULL) {
        $reported[] = $permission;
      }
    }
    self::assertSame(
      [$planted],
      $reported,
      'With one unenforced permission added to the real population, this test '
      . 'must report exactly that one. Reporting nothing means it cannot fail; '
      . 'reporting more means it would fail honest modules.'
    );

    $declared = $this->declaredPermissions();
    self::assertNotSame([], $declared, 'No permissions were discovered at all.');

    // A really declared permission must be found as enforced.
    $known = 'administer apex ai';
    self::assertArrayHasKey(
      $known,
      $declared,
      "Expected '{$known}' to still be declared. If it was renamed, point this "
      . 'control at another real permission rather than deleting it.'
    );
    self::assertNotNull(
      $this->enforcementSite($known, $declared[$known]),
      "The scanner could not find where '{$known}' is enforced, although it is "
      . 'required by a route. The traversal is wrong.'
    );
  }

  /**
   * Declared permissions, mapped to the file that declares each one.
   *
   * @return array<string, string>
   *   Permission name => absolute path of its `*.permissions.yml`.
   */
  private function declaredPermissions(): array {
    $declared = [];

    foreach ($this->files(self::CODE_EXTENSIONS) as $path) {
      if (!str_ends_with($path, '.permissions.yml')) {
        continue;
      }
      $body = (string) file_get_contents($path);
      // A top-level key with no indentation is a permission name. Names
      // contain spaces ('administer apex ai') and may be quoted
      // (`'use apex builder ai compose':`).
      preg_match_all(
        '/^[\'"]?([a-z][a-z0-9 _\-]*)[\'"]?:[ \t]*$/m',
        $body,
        $matches
      );
      foreach ($matches[1] as $name) {
        $declared[$name] = $path;
      }
    }

    ksort($declared);

    return $declared;
  }

  /**
   * The first shipped file naming this permission, other than its declaration.
   *
   * @param string $permission
   *   The permission machine name.
   * @param string $declaringFile
   *   Absolute path to skip, being where it is declared.
   *
   * @return string|null
   *   An enforcement site, or NULL when nothing names it.
   */
  private function enforcementSite(
    string $permission,
    string $declaringFile,
  ): ?string {
    foreach ($this->files(self::CODE_EXTENSIONS) as $path) {
      // Every `*.permissions.yml` is skipped: one module declaring another's
      // key would otherwise read as enforcement.
      if ($path === $declaringFile || str_ends_with($path, '.permissions.yml')) {
        continue;
      }
      if (str_contains((string) file_get_contents($path), $permission)) {
        return $path;
      }
    }

    return NULL;
  }

  /**
   * Every shipped file in the graded trees with one of the given extensions.
   *
   * Excludes `tests/`: a fixture may name a permission that does not exist,
   * and counting one would make this test grade its own inputs.
   *
   * @param list<string> $extensions
   *   Extensions to include.
   *
   * @return list<string>
   *   Absolute paths, sorted.
   */
  private function files(array $extensions): array {
    static $cache = [];
    $key = implode(',', $extensions);
    if (isset($cache[$key])) {
      return $cache[$key];
    }

    $found = [];
    foreach (self::TREES as $tree) {
      $dir = $this->root() . '/' . $tree;
      if (!is_dir($dir)) {
        continue;
      }

      $iterator = new \RecursiveIteratorIterator(
        new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)
      );
      foreach ($iterator as $file) {
        if (!$file instanceof \SplFileInfo || !$file->isFile()) {
          continue;
        }
        $path = $file->getPathname();
        if (str_contains($path, '/tests/')
          || str_contains($path, '/node_modules/')
          || str_contains($path, '/vendor/')) {
          continue;
        }
        if (in_array($file->getExtension(), $extensions, TRUE)) {
          $found[] = $path;
        }
      }
    }

    sort($found);
    $cache[$key] = $found;

    return $found;
  }

  /**
   * A repository-relative path, for readable failure messages.
   *
   * @param string $file
   *   Absolute path.
   *
   * @return string
   *   The path with the repository root removed.
   */
  private function relative(string $file): string {
    return str_replace($this->root() . '/', '', $file);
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
