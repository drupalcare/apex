<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Dependency lines across the suite spell one project one way, and unversioned.
 *
 * Two manifest defects that work at runtime and so recur silently:
 *
 * The project namespace: a dependency such as
 * `apex_theme_settings:apex_theme_settings` names a d.o. project that does
 * not exist. Core parses the namespace in `Dependency::createFromString()`
 * (Extension/Dependency.php:126-128) and never reads it back for resolution;
 * every resolution path keys on `getName()` (`ModuleExtensionList.php:212`,
 * `ModuleHandler.php:249`, `install.inc:801`).
 *
 * A version constraint that restates the core range: `- drupal:system
 * (>=11.3)` duplicates `core_version_requirement: ^11.3 || ^12`, since
 * `system`'s version is core's version (`system.info.yml:5` is
 * `version: VERSION`, rewritten by `InfoParserDynamic.php:67-68`).
 *
 * Both assertions are preceded by a minimum count, since each is satisfiable
 * by a scan that parses nothing.
 */
#[Group('apex')]
final class ManifestHygieneDriftTest extends TestCase {

  /**
   * Every dependency on an APEX unit names the `apex` project.
   */
  public function testApexDependenciesUseTheProjectNamespace(): void {
    $wrong = [];
    $apexDeps = 0;

    foreach ($this->dependencyLines() as $file => $lines) {
      if (!is_string($file)) {
        continue;
      }
      foreach ($lines as $line => $dependency) {
        if (!str_contains($dependency, ':')) {
          continue;
        }
        [$project, $name] = explode(':', $dependency, 2);
        if (!str_starts_with($name, 'apex')) {
          continue;
        }
        $apexDeps++;
        if ($project !== 'apex') {
          $wrong[] = sprintf('%s:%d  %s', $file, $line, $dependency);
        }
      }
    }

    $this->assertGreaterThanOrEqual(
      30,
      $apexDeps,
      sprintf(
        'Expected at least 30 dependencies on APEX units, parsed %d. Fewer '
        . 'means this scan stopped reading manifests, not that the suite '
        . 'stopped depending on itself — and the assertion below would then '
        . 'pass on nothing.',
        $apexDeps,
      ),
    );

    $this->assertSame([], $wrong, sprintf(
      "%d dependency line(s) name a project that is not `apex`:\n  %s\n\n"
      . "The d.o. project is `apex` (composer.json: \"drupal/apex\"). Core "
      . "never reads the project half back, so a wrong one installs "
      . "perfectly and is invisible at runtime — which is why it is pinned "
      . "here instead of being left to review.",
      count($wrong),
      implode("\n  ", $wrong),
    ));
  }

  /**
   * No dependency on a core module carries a version constraint.
   *
   * `core_version_requirement` owns the supported core range. A constraint on
   * a `drupal:` dependency is a second copy of that fact, and a copy that can
   * disagree with it. Constraints on genuine third-party contrib would be
   * legitimate, which is why this is scoped to `drupal:` and not to all.
   */
  public function testNoCoreDependencyRestatesTheCoreRange(): void {
    $constrained = [];
    $coreDeps = 0;

    foreach ($this->dependencyLines() as $file => $lines) {
      if (!is_string($file)) {
        continue;
      }
      foreach ($lines as $line => $dependency) {
        if (!str_starts_with($dependency, 'drupal:')) {
          continue;
        }
        $coreDeps++;
        if (str_contains($dependency, '(')) {
          $constrained[] = sprintf('%s:%d  %s', $file, $line, $dependency);
        }
      }
    }

    $this->assertGreaterThanOrEqual(
      10,
      $coreDeps,
      sprintf(
        'Expected at least 10 dependencies on core modules, parsed %d. '
        . 'Fewer means this scan broke.',
        $coreDeps,
      ),
    );

    $this->assertSame([], $constrained, sprintf(
      "%d core dependency line(s) carry a version constraint:\n  %s\n\n"
      . "`core_version_requirement` already states the supported range and "
      . "is what Drupal enforces at install. A constraint here is a second "
      . "declaration of the same fact that can drift from it.",
      count($constrained),
      implode("\n  ", $constrained),
    ));
  }

  /**
   * A unit may declare a narrower core range only if nothing requires it.
   *
   * A suite's honest core range is the narrowest range any unit it requires
   * declares. One narrower unit that everything depends on silently reduces
   * the whole project's range; the same unit, optional, reduces nothing and is
   * a deliberate statement. Adding one `- apex:<narrower_module>` line
   * anywhere would narrow the real range with every gate green, so the
   * exception is allowed and its two conditions are asserted: it must be
   * optional, and it must say why in the file.
   *
   * The suite range is read from `apex.info.yml`, which owns it.
   */
  public function testNarrowerCoreRangeIsOptionalAndDocumented(): void {
    $ranges = $this->coreRanges();
    $suite = $ranges['modules/apex/apex.info.yml']['range'] ?? NULL;

    $this->assertGreaterThanOrEqual(
      35,
      count($ranges),
      sprintf(
        'Expected at least 35 manifests with a core range, parsed %d. Fewer '
        . 'means this scan stopped reading manifests, and the assertions '
        . 'below would then pass on an empty set.',
        count($ranges),
      ),
    );
    $this->assertIsString(
      $suite,
      'modules/apex/apex.info.yml declares no core_version_requirement. The '
      . 'parent manifest owns the suite range; without it there is nothing '
      . 'to compare the other units against.',
    );

    $required = $this->requiredUnits();
    $this->assertGreaterThanOrEqual(
      8,
      count($required),
      sprintf(
        'Expected at least 8 DISTINCT required APEX units, parsed %d. Fewer '
        . 'means the dependency scan broke, and every deviating unit below '
        . 'would then look optional when it is not. Measured 2026-08-30: 9 '
        . 'of the 39 units are depended on by something '
        . '(apex, apex_color, apex_font, apex_layout, apex_menu, '
        . 'apex_schemes, apex_social, apex_theme_settings, apex_width) — a '
        . 'count of distinct units, not of the ~100 dependency lines the '
        . 'sibling assertions above count.',
        count($required),
      ),
    );

    $problems = [];

    foreach ($ranges as $file => $info) {
      if ($info['range'] === $suite) {
        continue;
      }
      $unit = basename($file, '.info.yml');

      if (isset($required[$unit])) {
        $problems[] = sprintf(
          '%s:%d  declares `%s` while the suite declares `%s`, and it is '
          . 'REQUIRED by %s. The project\'s real range is now the narrower '
          . 'one.',
          $file,
          $info['line'],
          $info['range'],
          $suite,
          $required[$unit],
        );
        continue;
      }

      if (!$info['documented']) {
        $problems[] = sprintf(
          '%s:%d  declares `%s` while the suite declares `%s`. It is '
          . 'optional, so the range is legitimate — but no comment above the '
          . 'line says why, and an undocumented narrowing reads as a typo to '
          . 'the next person and gets "fixed".',
          $file,
          $info['line'],
          $info['range'],
          $suite,
        );
      }
    }

    $this->assertSame([], $problems, sprintf(
      "%d manifest(s) declare a core range that is not the suite's:\n  %s\n\n"
      . "Stage 4 S4-G. A narrower REQUIRED unit narrows the whole project "
      . "silently: Drupal enforces core_version_requirement per module at "
      . "install, so the tarball still builds and every gate stays green "
      . "while the range the project advertises becomes false.",
      count($problems),
      implode("\n  ", $problems),
    ));
  }

  /**
   * Every manifest's declared core range, keyed by repo-relative path.
   *
   * Read line by line rather than through a YAML parser: the line number is
   * half the report, and a parsed structure discards it and the comment above.
   *
   * @return array<string, array{range: string, line: int, documented: bool}>
   *   File => the declared range, its line, and whether a comment precedes it.
   */
  private function coreRanges(): array {
    $root = dirname(__DIR__, 3);
    $found = [];

    foreach ($this->manifests($root) as $file) {
      $lines = file($file, FILE_IGNORE_NEW_LINES);
      if ($lines === FALSE) {
        continue;
      }
      $relative = 'modules/apex' . substr($file, strlen($root));

      foreach ($lines as $index => $text) {
        if (preg_match('/^core_version_requirement:\s*(.+?)\s*$/', $text, $m) !== 1) {
          continue;
        }
        $previous = $index > 0 ? trim($lines[$index - 1]) : '';
        $found[$relative] = [
          'range' => trim($m[1], "'\""),
          'line' => $index + 1,
          'documented' => str_starts_with($previous, '#'),
        ];
        break;
      }
    }

    return $found;
  }

  /**
   * APEX units that at least one manifest lists as a dependency.
   *
   * @return array<string, string>
   *   Unit machine name => the `file:line` of the first manifest requiring it.
   */
  private function requiredUnits(): array {
    $required = [];

    foreach ($this->dependencyLines() as $file => $lines) {
      if (!is_string($file)) {
        continue;
      }
      foreach ($lines as $line => $dependency) {
        $name = str_contains($dependency, ':')
          ? explode(':', $dependency, 2)[1]
          : $dependency;
        $name = trim(preg_replace('/\s*\(.*\)$/', '', $name) ?? $name);
        if (!str_starts_with($name, 'apex')) {
          continue;
        }
        $required[$name] ??= sprintf('%s:%d', $file, $line);
      }
    }

    return $required;
  }

  /**
   * Every dependency line in the suite, keyed by file then line number.
   *
   * Parsed with a small reader rather than a YAML library: it must report the
   * literal string a human wrote, including a constraint in parentheses, and
   * the line, which a parsed structure discards.
   *
   * @return array<string, array<int, string>>
   *   Repo-relative file path => line number => dependency string.
   */
  private function dependencyLines(): array {
    $root = dirname(__DIR__, 3);
    $found = [];

    foreach ($this->manifests($root) as $file) {
      $lines = file($file, FILE_IGNORE_NEW_LINES);
      if ($lines === FALSE) {
        continue;
      }
      $inBlock = FALSE;
      $relative = 'modules/apex' . substr($file, strlen($root));

      foreach ($lines as $index => $text) {
        if (preg_match('/^dependencies:\s*$/', $text) === 1) {
          $inBlock = TRUE;
          continue;
        }
        if (!$inBlock) {
          continue;
        }
        // A new top-level key ends the block; blanks and comments do not.
        if (preg_match('/^[a-z_]+:/i', $text) === 1) {
          $inBlock = FALSE;
          continue;
        }
        if (preg_match('/^\s+-\s*(.+?)\s*$/', $text, $m) === 1) {
          $found[$relative][$index + 1] = $m[1];
        }
      }
    }

    return $found;
  }

  /**
   * Every info.yml in the suite, excluding vendored trees.
   *
   * @param string $root
   *   The module root.
   *
   * @return list<string>
   *   Absolute paths.
   */
  private function manifests(string $root): array {
    $iterator = new \RecursiveIteratorIterator(
      new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS),
    );
    $files = [];

    foreach ($iterator as $file) {
      if (!$file instanceof \SplFileInfo || !$file->isFile()) {
        continue;
      }
      $path = $file->getPathname();
      if (!str_ends_with($path, '.info.yml')) {
        continue;
      }
      if (str_contains($path, '/node_modules/') || str_contains($path, '/vendor/')) {
        continue;
      }
      $files[] = $path;
    }

    sort($files);

    return $files;
  }

}
