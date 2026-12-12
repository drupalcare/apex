<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Traits;

/**
 * Finds every update-path hook a project ships, for the pre-release guard.
 *
 * No APEX project has been released and every site installs from scratch, so
 * the suite ships no update path: no `hook_update_N()`, no
 * `hook_post_update_NAME()`, no deploy hook. A fresh install marks every
 * post-update as already run, so such a hook only converts data stored under
 * an older version that nobody outside the repository has.
 *
 * Retire this guard at the first tagged release: from then on changing stored
 * data needs an update hook, and these tests would forbid the right fix.
 */
trait NoUpdateHooksBeforeReleaseTrait {

  use MonorepoRootTrait;
  use SourceTreeWalkerTrait;

  /**
   * Lists every update-path hook under a directory.
   *
   * @param string $root
   *   The directory to scan.
   *
   * @return list<string>
   *   One "relative/path:line what" entry per finding.
   */
  protected function findUpdateHooks(string $root): array {
    $functionPattern = '/^\s*function\s+(\w+_update_(?:\d+|last_removed|dependencies)'
      . '|\w+_removed_post_updates|\w+_post_update_\w+)\s*\(/m';
    $found = [];

    // On drupal.org CI the site is built inside the project directory
    // (<project>/web, with core and contrib), so that tree is skipped too.
    $site = $root . DIRECTORY_SEPARATOR . 'web';
    $iterator = self::sourceTreeWalker(
      $root,
      static fn (\SplFileInfo $file): bool => $file->getPathname() !== $site && !in_array(
        $file->getFilename(),
        ['node_modules', 'vendor', '.git'],
        TRUE,
      ),
    );

    foreach ($iterator as $file) {
      if (!$file instanceof \SplFileInfo || !$file->isFile()) {
        continue;
      }
      $name = $file->getFilename();
      $relative = substr($file->getPathname(), strlen($root) + 1);

      if (str_ends_with($name, '.post_update.php')
        || str_ends_with($name, '.deploy.php')) {
        $found[] = $relative . ' (update-path file)';
      }
      if (!preg_match('/\.(install|module|php|inc|theme)$/', $name)) {
        continue;
      }

      $source = (string) file_get_contents($file->getPathname());
      if (preg_match_all($functionPattern, $source, $matches, PREG_OFFSET_CAPTURE) > 0) {
        foreach ($matches[1] as [$function, $offset]) {
          $line = substr_count($source, "\n", 0, $offset) + 1;
          $found[] = $relative . ':' . $line . ' ' . $function . '()';
        }
      }
    }

    sort($found);
    return $found;
  }

  /**
   * Asserts a project ships no update path, with both controls.
   *
   * @param string $root
   *   The project root to grade.
   * @param int $minimumFiles
   *   A floor on PHP-ish files scanned, so an empty scan cannot pass.
   * @param array<string, string> $exemptFiles
   *   Update-path files the owner approved, keyed by path relative to $root,
   *   each with its reason. Every exempt file must still exist and still be
   *   found, so the list cannot rot into a blanket exemption.
   */
  protected function assertShipsNoUpdateHooks(string $root, int $minimumFiles, array $exemptFiles = []): void {
    // Positive control: the same scan must find core's own update hooks, or a
    // clean result below is a broken instrument rather than a clean project.
    // Core sits beside modules/ only in the monorepo; elsewhere the control
    // is not run, as before, and the scan below still is.
    $monorepo = self::monorepoRoot();
    $coreSystem = $monorepo === NULL ? NULL : $monorepo . '/core/modules/system';
    if ($coreSystem !== NULL && is_dir($coreSystem)) {
      $this->assertNotEmpty(
        $this->findUpdateHooks($coreSystem),
        'The scan found no update hooks in core/modules/system, which ships '
        . 'dozens. The instrument is broken; its clean result means nothing.',
      );
    }

    $scanned = 0;
    $files = self::sourceTreeWalker($root);
    foreach ($files as $file) {
      if ($file instanceof \SplFileInfo
        && preg_match('/\.(install|module|php)$/', $file->getFilename())) {
        $scanned++;
      }
    }
    $this->assertGreaterThanOrEqual($minimumFiles, $scanned, sprintf(
      'Scanned only %d PHP files under %s; an empty scan cannot vouch for '
      . 'anything.',
      $scanned,
      $root,
    ));

    $found = $this->findUpdateHooks($root);
    $remaining = [];
    $matched = [];
    foreach ($found as $entry) {
      $path = preg_split('/[: ]/', $entry, 2)[0];
      if (isset($exemptFiles[$path])) {
        $matched[$path] = TRUE;
        continue;
      }
      $remaining[] = $entry;
    }

    $this->assertSame([], array_diff(array_keys($exemptFiles), array_keys($matched)), sprintf(
      "These exempt update-path files are no longer found; remove them from "
      . "the exemption list:\n  %s",
      implode("\n  ", array_diff(array_keys($exemptFiles), array_keys($matched))),
    ));

    $this->assertSame([], $remaining, sprintf(
      "This project has never been released and every site installs from "
      . "scratch (maintainer's ruling, 2026-09-24), so it ships no update "
      . "path. Change config/install or the code instead:\n  %s",
      implode("\n  ", $remaining),
    ));
  }

}
