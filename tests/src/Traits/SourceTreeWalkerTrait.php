<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Traits;

/**
 * Builds the one directory walker every APEX source-tree scanner uses.
 *
 * In the APEX monorepo `modules/apex`, `modules/apex_builder` and `themes/*`
 * are symbolic links to their own checkouts. A RecursiveDirectoryIterator
 * built without FOLLOW_SYMLINKS reports a symlinked directory as a single
 * entry and never descends into it, so a scanner that walks the monorepo
 * quietly sees none of the linked code and passes. Measured: walking
 * `themes/` finds 19 files without the flag and 7118 with it.
 *
 * The rule is written here once, and nowhere else: this trait is the only
 * place under the module's tests allowed to construct the iterator.
 * `Drupal\Tests\apex\Unit\RawDirectoryIteratorDriftTest` fails on any other
 * construction. The flag is harmless on a tree that holds no symlink, so it
 * is applied everywhere and never decided per scanner.
 *
 * It also never enters a Drupal root or a Composer vendor directory found
 * inside the walked tree: drupal.org CI builds both inside the checkout.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
trait SourceTreeWalkerTrait {

  /**
   * Returns a recursive walker over a directory, following symlinks.
   *
   * @param string $directory
   *   Absolute path of the directory to walk.
   * @param (callable(\SplFileInfo, string, \RecursiveDirectoryIterator): bool)|null $filter
   *   Optional filter, called as a RecursiveCallbackFilterIterator callback:
   *   return FALSE to skip an entry, and so everything beneath a directory.
   *   NULL walks everything.
   * @param int $mode
   *   RecursiveIteratorIterator mode. The default lists leaves only, which is
   *   what a scanner that reads files wants; pass CHILD_FIRST for a scanner
   *   that also needs the directories.
   *
   * @return \RecursiveIteratorIterator<\RecursiveDirectoryIterator>
   *   The walker. Entries are SplFileInfo objects, dot entries are skipped.
   */
  protected static function sourceTreeWalker(string $directory, ?callable $filter = NULL, int $mode = \RecursiveIteratorIterator::LEAVES_ONLY): \RecursiveIteratorIterator {
    $directories = new \RecursiveDirectoryIterator(
      $directory,
      \FilesystemIterator::SKIP_DOTS | \FilesystemIterator::FOLLOW_SYMLINKS,
    );

    // drupal.org CI builds the site inside the project checkout: `web/`
    // (a Drupal root, holding a second copy of this project under
    // modules/custom) and `vendor/`. Neither is this project's source, so a
    // scanner never descends into them, whatever filter it passes.
    $own = static function (\SplFileInfo $file, string $key, \RecursiveDirectoryIterator $iterator) use ($filter): bool {
      if ($file->isDir() && (is_file($file->getPathname() . '/core/lib/Drupal.php') || is_file($file->getPathname() . '/autoload.php'))) {
        return FALSE;
      }
      return $filter === NULL || $filter($file, $key, $iterator);
    };

    return new \RecursiveIteratorIterator(
      new \RecursiveCallbackFilterIterator($directories, $own),
      $mode,
    );
  }

}
