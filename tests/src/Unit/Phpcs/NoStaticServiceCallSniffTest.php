<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit\Phpcs;

use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * Pins what Apex.Objects.NoStaticServiceCall flags and what it exempts.
 *
 * DrupalPractice.Objects.GlobalDrupal covers none of the shapes that matter
 * here, so this sniff is the only guard against a static container fetch.
 *
 * A sniff that stops matching reports clean, which looks like no violations.
 * Every assertion therefore comes in pairs: a case that must be flagged next
 * to the case it must not flag.
 *
 * Fixtures are written to a temporary tree shaped like modules/apex/src/
 * because the sniff skips any path containing /tests/ and phpcs.xml.dist
 * excludes that directory globally.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex')]
final class NoStaticServiceCallSniffTest extends UnitTestCase {

  /**
   * Absolute path of the temporary fixture tree.
   */
  private string $fixtureRoot = '';

  /**
   * {@inheritdoc}
   */
  protected function tearDown(): void {
    if ($this->fixtureRoot !== '' && is_dir($this->fixtureRoot)) {
      $this->deleteTree($this->fixtureRoot);
    }
    parent::tearDown();
  }

  /**
   * A static container fetch in a plain class under src/ is an error.
   */
  public function testFlagsStaticContainerAccessInSrcClasses(): void {
    $flagged = $this->runSniff([
      'src/Service/Probe.php' => $this->classFixture(
        '    return \Drupal::service(\'renderer\');'
      ),
    ]);

    self::assertSame(['src/Service/Probe.php' => [19]], $flagged);
  }

  /**
   * Every \Drupal:: static is flagged, not only service().
   */
  public function testFlagsAnyDrupalStatic(): void {
    $flagged = $this->runSniff([
      'src/Service/Probe.php' => $this->classFixture(
        '    return \Drupal::time();'
      ),
    ]);

    self::assertSame(['src/Service/Probe.php' => [19]], $flagged);
  }

  /**
   * A create() factory body may pull from the container; build() may not.
   *
   * Asserting only that create() is clean would also pass against a sniff
   * that had stopped matching anything.
   */
  public function testExemptsFactoryBodiesAndOnlyFactoryBodies(): void {
    $exempt = $this->runSniff([
      'src/Service/Probe.php' => $this->classFixture(
        '    return \Drupal::service(\'renderer\');',
        'create'
      ),
    ]);
    self::assertSame([], $exempt, 'create() must be exempt.');

    $flagged = $this->runSniff([
      'src/Service/Probe.php' => $this->classFixture(
        '    return \Drupal::service(\'renderer\');',
        'build'
      ),
    ]);
    self::assertSame(
      ['src/Service/Probe.php' => [19]],
      $flagged,
      'Renaming create() to build() must make the same line an error, '
      . 'otherwise the exemption is not what silenced it.'
    );
  }

  /**
   * A procedural file is exempt; the identical class body under src/ is not.
   *
   * Isolates the file-extension exemption: both files hold a class, so only
   * the extension differs.
   */
  public function testExemptsProceduralFilesByExtension(): void {
    $body = $this->classFixture('    return \Drupal::service(\'renderer\');');

    self::assertSame(
      [],
      $this->runSniff(['probe.module' => $body]),
      'A class body in a .module file must be exempt.'
    );

    self::assertSame(
      ['src/Service/Probe.php' => [19]],
      $this->runSniff(['src/Service/Probe.php' => $body]),
      'The identical body as .php under src/ must be an error.'
    );
  }

  /**
   * A different class whose name merely ends in Drupal is not core's.
   */
  public function testIgnoresAnUnrelatedClassNamedDrupal(): void {
    $flagged = $this->runSniff([
      'src/Service/Probe.php' => $this->classFixture(
        '    return \Acme\Vendor\Drupal::service(\'renderer\');'
      ),
    ]);

    self::assertSame([], $flagged);
  }

  /**
   * The shipped modules/apex tree is clean under this rule.
   *
   * Guards against a new static fetch; the paired tests above prove the zero
   * is real.
   */
  public function testTheShippedSuiteHasNoUnjustifiedStaticContainerAccess(): void {
    $csv = $this->phpcs($this->moduleRoot());

    self::assertSame([], $csv, implode("\n", array_map(
      static fn (array $row): string => $row['file'] . ':' . $row['line'],
      $csv
    )));
  }

  /**
   * Builds a one-method class fixture whose call sits on line 19.
   *
   * @param string $statement
   *   The method body statement, already indented.
   * @param string $method
   *   The method name. 'create' and 'createInstance' are the exempt ones.
   *
   * @return string
   *   PHP source.
   */
  private function classFixture(string $statement, string $method = 'run'): string {
    $static = ($method === 'run') ? '' : 'static ';

    return <<<PHP
    <?php

    declare(strict_types=1);

    namespace Drupal\\probe;

    /**
     * Fixture.
     */
    final class Probe {

      /**
       * Does it.
       *
       * @return mixed
       *   Anything.
       */
      public {$static}function {$method}(): mixed {
    {$statement}
      }

    }

    PHP;
  }

  /**
   * Writes fixtures to a temporary tree and returns the flagged lines.
   *
   * @param array<string, string> $files
   *   Relative path within the fake module, keyed to file contents.
   *
   * @return array<string, list<int>>
   *   Relative path keyed to the line numbers flagged in it.
   */
  private function runSniff(array $files): array {
    $this->fixtureRoot = sys_get_temp_dir() . '/apex-sniff-' . uniqid();
    $module = $this->fixtureRoot . '/modules/apex';

    foreach ($files as $relative => $contents) {
      $target = $module . '/' . $relative;
      $directory = dirname($target);
      if (!is_dir($directory)) {
        mkdir($directory, 0777, TRUE);
      }
      file_put_contents($target, $contents);
    }

    // PHPCS reports the resolved path, and on macOS sys_get_temp_dir() is
    // a symlink (/var -> /private/var), so the prefix has to be realpath()ed
    // before it can be stripped.
    $resolved = realpath($module);
    $prefix = ($resolved === FALSE ? $module : $resolved) . '/';

    $flagged = [];
    foreach ($this->phpcs($module) as $row) {
      $relative = str_starts_with($row['file'], $prefix)
        ? substr($row['file'], strlen($prefix))
        : $row['file'];
      $flagged[$relative][] = $row['line'];
    }
    ksort($flagged);

    return $flagged;
  }

  /**
   * Runs phpcs with only this sniff enabled and parses its CSV report.
   *
   * Locates the runner and ruleset instead of counting directories: on
   * drupal.org the module sits at `web/modules/custom/apex`, where a fixed
   * hop count reaches neither a vendor directory nor a ruleset, and an unrun
   * scan returns an empty report that reads as clean.
   *
   * The ruleset is the module's own `phpcs.xml`, which is self-contained,
   * ships in the tarball, and is the only one a drupal.org checkout has.
   *
   * @param string $target
   *   Path to scan.
   *
   * @return list<array{file: string, line: int}>
   *   One entry per reported error.
   */
  private function phpcs(string $target): array {
    $runner = $this->locatePhpcs();
    $ruleset = $this->moduleRoot() . '/phpcs.xml';

    if ($runner === NULL || !is_file($ruleset)) {
      $this->markTestSkipped(sprintf(
        'Cannot run phpcs: binary %s, ruleset %s. This test executes the '
        . 'sniff rather than reasoning about it, so without a runner there is '
        . 'nothing to measure. Skipped rather than failed, because a missing '
        . 'phpcs is a property of the CHECKOUT, not of the sniff under test — '
        . 'and an unrun scan returns an empty report, which would otherwise '
        . 'read as a clean one.',
        $runner === NULL ? 'NOT FOUND' : $runner['binary'],
        is_file($ruleset) ? $ruleset : 'NOT FOUND',
      ));
    }

    // Run from the directory that owns the vendor tree: PHPCS reads
    // installed_paths from `vendor/squizlabs/php_codesniffer/CodeSniffer.conf`,
    // which here stores them cwd-relative. From the module root the command
    // fails with `Referenced sniff "Drupal" does not exist` and an empty
    // report.
    $command = sprintf(
      'cd %s && %s --standard=%s '
      . '--sniffs=Apex.Objects.NoStaticServiceCall --report=csv --no-colors '
      // drupal.org CI builds web/ and vendor/ inside the checkout; neither is
      // this project's code.
      . '--ignore=*/web/*,*/vendor/*,*/node_modules/* %s',
      escapeshellarg($runner['cwd']),
      escapeshellarg($runner['binary']),
      escapeshellarg($ruleset),
      escapeshellarg($target)
    );

    $output = [];
    exec($command . ' 2>/dev/null', $output);

    $rows = [];
    foreach ($output as $line) {
      $fields = str_getcsv($line, ',', '"', '\\');
      if (($fields[0] ?? '') === 'File' || ($fields[0] ?? '') === '') {
        continue;
      }
      if (!isset($fields[1]) || !is_numeric($fields[1])) {
        continue;
      }
      $rows[] = ['file' => $fields[0], 'line' => (int) $fields[1]];
    }

    return $rows;
  }

  /**
   * The root of the shipped `apex` module, found by its own manifest.
   *
   * `apex.info.yml` sits at the module root in every layout there is, so
   * walking up to it is stable where a hop count is not.
   *
   * @return string
   *   Absolute path.
   */
  private function moduleRoot(): string {
    $dir = __DIR__;
    while ($dir !== '/' && $dir !== '') {
      if (is_file($dir . '/apex.info.yml')) {
        return $dir;
      }
      $dir = dirname($dir);
    }

    self::fail(
      'No apex.info.yml above ' . __DIR__ . '. This test is inside the apex '
      . 'module, so its own manifest must be an ancestor; not finding one '
      . 'means the tree is not what it claims to be. Failed rather than '
      . 'skipped, because this one IS a property of the code under test.'
    );
  }

  /**
   * A phpcs binary and the directory it must be run from, or NULL if neither.
   *
   * Tries, in order: a `vendor/bin/phpcs` in any ancestor of the module; the
   * site root the test runner bootstrapped from; then `$PATH`.
   *
   * The `cwd` is the directory holding that `vendor/`, because PHPCS resolves
   * a relative `installed_paths` against it (see phpcs()). For a binary on
   * `$PATH` the module root is used and the standard comes from the
   * ruleset's own relative reference.
   *
   * @return array{binary: string, cwd: string}|null
   *   The runner, or NULL when this checkout has no phpcs at all.
   */
  private function locatePhpcs(): ?array {
    $dir = $this->moduleRoot();
    while ($dir !== '/' && $dir !== '') {
      if (is_executable($dir . '/vendor/bin/phpcs')) {
        return ['binary' => $dir . '/vendor/bin/phpcs', 'cwd' => $dir];
      }
      $dir = dirname($dir);
    }

    if (defined('DRUPAL_ROOT')) {
      $candidates = [
        DRUPAL_ROOT . '/..' => DRUPAL_ROOT . '/../vendor/bin/phpcs',
        DRUPAL_ROOT => DRUPAL_ROOT . '/vendor/bin/phpcs',
      ];
      foreach ($candidates as $cwd => $binary) {
        if (is_executable($binary)) {
          return ['binary' => $binary, 'cwd' => $cwd];
        }
      }
    }

    $found = trim((string) shell_exec('command -v phpcs 2>/dev/null'));

    return $found === '' ? NULL : ['binary' => $found, 'cwd' => $this->moduleRoot()];
  }

  /**
   * Removes a directory tree.
   *
   * @param string $path
   *   Absolute path to remove.
   */
  private function deleteTree(string $path): void {
    $entries = scandir($path);
    if ($entries === FALSE) {
      return;
    }

    foreach ($entries as $entry) {
      if ($entry === '.' || $entry === '..') {
        continue;
      }
      $child = $path . '/' . $entry;
      is_dir($child) ? $this->deleteTree($child) : unlink($child);
    }

    rmdir($path);
  }

}
