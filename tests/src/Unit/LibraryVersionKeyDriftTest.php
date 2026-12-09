<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit;

use Drupal\Tests\apex\Traits\MonorepoRootTrait;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * No APEX library declares a `version`, in YAML or in PHP.
 *
 * See docs/requirements/drupal.md § "No `version` in custom libraries": APEX
 * libraries carry no `version` key, because `VERSION` is core's version
 * string and a hand-written one breaks under drupal.org packaging. Libraries
 * built in PHP (ApexSchemesHooks) are checked too, which a YAML-only check
 * would not see.
 *
 * A library with a `remote:` key (an external dependency) may keep its
 * version, as the requirement allows.
 */
#[Group('apex')]
final class LibraryVersionKeyDriftTest extends UnitTestCase {

  use MonorepoRootTrait;

  /**
   * Trees graded.
   *
   * @var list<string>
   */
  private const TREES = ['modules/apex', 'modules/apex_builder', 'themes'];

  /**
   * No `version:` line in any libraries.yml, except under a remote library.
   */
  public function testNoLibraryYamlDeclaresAVersion(): void {
    $files = 0;
    $bad = [];
    foreach ($this->files('.libraries.yml') as $path => $relative) {
      $files++;
      $library = '';
      $remote = [];
      $versions = [];
      foreach (file($path) ?: [] as $number => $line) {
        if (preg_match('/^([A-Za-z0-9_.-]+):\s*$/', $line, $m) === 1) {
          $library = $m[1];
        }
        elseif (preg_match('/^\s+remote\s*:/', $line) === 1) {
          $remote[$library] = TRUE;
        }
        elseif (preg_match('/^\s+version\s*:/', $line) === 1) {
          $versions[] = [$library, $relative . ':' . ($number + 1)];
        }
      }
      foreach ($versions as [$owner, $where]) {
        if (!isset($remote[$owner])) {
          $bad[] = $where;
        }
      }
    }

    // Control: a scan that read nothing would pass the assertion below.
    $this->assertGreaterThan(40, $files, 'Too few libraries.yml files found.');
    $this->assertSame([], $bad, "Libraries declaring a version:\n  " . implode("\n  ", $bad));
  }

  /**
   * No library built in PHP carries a 'version' => 'VERSION' entry.
   */
  public function testNoPhpBuiltLibraryDeclaresCoreVersion(): void {
    $bad = [];
    $checked = 0;
    foreach (['.php', '.module', '.theme', '.install'] as $suffix) {
      foreach ($this->files($suffix) as $path => $relative) {
        if (str_contains($relative, '/tests/')) {
          continue;
        }
        $checked++;
        $source = (string) file_get_contents($path);
        if (preg_match("/'version'\\s*=>\\s*('VERSION'|\\\\Drupal::VERSION)/", $source) === 1) {
          $bad[] = $relative;
        }
      }
    }

    $this->assertGreaterThan(300, $checked, 'Too few PHP files scanned.');
    $this->assertSame([], $bad, "PHP-built libraries declaring core's VERSION:\n  " . implode("\n  ", $bad));
  }

  /**
   * Lists files with a suffix across the graded trees.
   *
   * @param string $suffix
   *   The filename suffix.
   *
   * @return array<string, string>
   *   Absolute path => path relative to the repository root.
   */
  private function files(string $suffix): array {
    $root = self::requireMonorepoRoot();
    $found = [];
    foreach (self::TREES as $tree) {
      $iterator = new \RecursiveIteratorIterator(
        new \RecursiveCallbackFilterIterator(
          new \RecursiveDirectoryIterator($root . '/' . $tree, \FilesystemIterator::SKIP_DOTS),
          static fn (\SplFileInfo $file): bool => $file->getFilename() !== 'node_modules',
        ),
      );
      foreach ($iterator as $file) {
        if (str_ends_with($file->getFilename(), $suffix)) {
          $found[$file->getPathname()] = substr($file->getPathname(), strlen($root) + 1);
        }
      }
    }
    return $found;
  }

}
