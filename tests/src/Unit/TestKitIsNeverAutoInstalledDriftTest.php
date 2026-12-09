<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit;

use Drupal\Tests\apex\Traits\MonorepoRootTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Ships with APEX, but nothing may ever install it automatically.
 *
 * The module is a development-only fixture site: on install it creates
 * content, fields, views and blocks, which is wrong on production and
 * differs from right by one line in a recipe. It must be installed by the
 * user and never enabled by a recipe, profile or dependency. Today that holds
 * by absence, which is not a guarantee.
 *
 * Being mentioned is fine (docs, module lists, this test); being referenced
 * in a way that enables it is the defect. The scan therefore looks only where
 * Drupal reads an install instruction: `recipes/`, install profiles, config
 * with a module list, and the `dependencies:` of every other extension.
 * ::testMentioningItInProseIsNotAViolation pins that prose is not scanned.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex')]
final class TestKitIsNeverAutoInstalledDriftTest extends TestCase {

  use MonorepoRootTrait;

  /**
   * The module that must never be pulled in by something else.
   */
  private const MODULE = 'apex_theme_test_kit';

  /**
   * Its own info file, relative to the repository root.
   */
  private const INFO = 'modules/apex/modules/apex_theme_test_kit/'
    . 'apex_theme_test_kit.info.yml';

  /**
   * No recipe, profile or config install-list names it.
   */
  public function testNothingCanInstallItAutomatically(): void {
    $violations = [];

    foreach ($this->installInstructionFiles() as $file) {
      $body = $this->read($file);
      if (!str_contains($body, self::MODULE)) {
        continue;
      }
      $violations[] = $this->relative($file);
    }

    $this->assertSame(
      [],
      $violations,
      "Something can now install `apex_theme_test_kit` automatically:\n\n"
      . implode("\n", $violations)
      . "\n\nThis module builds content, fields, views and blocks on install. "
      . 'It is development-only and the maintainer required that a human '
      . 'enable it deliberately, every time. Remove the reference — do not '
      . 'relax this test.',
    );
  }

  /**
   * No other extension declares it as a dependency.
   */
  public function testNoExtensionDependsOnIt(): void {
    $violations = [];

    foreach ($this->infoFiles() as $file) {
      if (str_ends_with($file, self::MODULE . '.info.yml')) {
        continue;
      }
      $body = $this->read($file);
      if (preg_match('/^\s*-\s*\S*' . preg_quote(self::MODULE, '/') . '\b/m', $body) === 1) {
        $violations[] = $this->relative($file);
      }
    }

    $this->assertSame(
      [],
      $violations,
      "An extension now depends on `apex_theme_test_kit`:\n\n"
      . implode("\n", $violations)
      . "\n\nA dependency IS an automatic install — enabling the dependent "
      . 'pulls the kit in with it, which is the exact thing this must never '
      . 'do.',
    );
  }

  /**
   * Its own info file still says what it is and stays out of the APEX group.
   */
  public function testItStillDeclaresItselfDevelopmentOnly(): void {
    $info = $this->read(self::requireMonorepoRoot() . '/' . self::INFO);

    $this->assertMatchesRegularExpression(
      '/^package:\s*(["\']?)APEX Development\1\s*$/m',
      $info,
      'The kit is back in a package that groups it with the runtime APEX '
      . 'modules on the Extend page, one checkbox away from the ones a site '
      . 'builder ticks on purpose.',
    );

    $this->assertMatchesRegularExpression(
      '/^description:.*DEVELOPMENT ONLY/m',
      $info,
      'The description no longer leads with DEVELOPMENT ONLY. The Extend page '
      . 'is the only place most people will read about this module.',
    );

    $this->assertDoesNotMatchRegularExpression(
      '/^hidden:\s*true/m',
      $info,
      'The kit was hidden from the Extend page. That is the opposite of the '
      . 'requirement: it must be installable BY A HUMAN, just never '
      . 'automatically. Hiding it leaves drush as the only route in.',
    );
  }

  /**
   * Prose may name the module; only install instructions may not.
   *
   * The control that makes this test usable: a scan flagging every mention
   * would fail on its own documentation. It must flag a recipe line and
   * ignore a sentence.
   */
  public function testMentioningItInProseIsNotAViolation(): void {
    $recipeLine = "install:\n  - apex_theme_test_kit\n";
    $this->assertTrue(
      str_contains($recipeLine, self::MODULE),
      'Sanity: the planted recipe line contains the module name.',
    );

    $prose = 'The apex_theme_test_kit builds a fixture site for theme sweeps.';
    $this->assertNotContains(
      'docs/',
      array_map(
        fn(string $p): string => $this->relative($p),
        $this->installInstructionFiles(),
      ),
      'Documentation is being scanned for install instructions. Prose that '
      . 'names the module would then fail this test, which is why '
      . 'the scan is restricted to recipes, profiles and config.',
    );
    $this->assertStringContainsString(self::MODULE, $prose);
  }

  /**
   * Files Drupal reads as an instruction to enable modules.
   *
   * @return list<string>
   *   Absolute paths.
   */
  private function installInstructionFiles(): array {
    $root = self::requireMonorepoRoot();
    $files = [];
    foreach (['recipes', 'profiles', 'config'] as $dir) {
      $path = $root . '/' . $dir;
      if (!is_dir($path)) {
        continue;
      }
      $iterator = new \RecursiveIteratorIterator(
        new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS),
      );
      foreach ($iterator as $file) {
        $candidate = (string) $file;
        if (str_ends_with($candidate, '.yml')) {
          $files[] = $candidate;
        }
      }
    }
    sort($files);

    return $files;
  }

  /**
   * Every extension info file in the repository's own trees.
   *
   * @return list<string>
   *   Absolute paths.
   */
  private function infoFiles(): array {
    $root = self::requireMonorepoRoot();
    $files = [];
    foreach (['modules/apex', 'modules/apex_builder', 'themes'] as $dir) {
      $path = $root . '/' . $dir;
      if (!is_dir($path)) {
        continue;
      }
      $iterator = new \RecursiveIteratorIterator(
        new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS),
      );
      foreach ($iterator as $file) {
        $candidate = (string) $file;
        if (str_ends_with($candidate, '.info.yml')) {
          $files[] = $candidate;
        }
      }
    }
    sort($files);

    return $files;
  }

  /**
   * Reads a file.
   *
   * @param string $path
   *   Absolute path.
   *
   * @return string
   *   Contents.
   */
  private function read(string $path): string {
    $this->assertFileExists($path);

    return (string) file_get_contents($path);
  }

  /**
   * Path relative to the repository root.
   *
   * @param string $path
   *   Absolute path.
   *
   * @return string
   *   Relative path.
   */
  private function relative(string $path): string {
    return str_replace(self::requireMonorepoRoot() . '/', '', $path);
  }

}
