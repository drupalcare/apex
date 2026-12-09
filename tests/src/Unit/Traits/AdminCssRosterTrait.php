<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit\Traits;

/**
 * The one owner of "which stylesheets are admin CSS".
 *
 * "Is this file admin CSS?" is answered by path in one place so the classes
 * that grade admin CSS cannot drift: three shapes, a `css/admin/` directory,
 * an `admin-*.css` name and a `*-admin.css` name (for example
 * `apex_menu_badge/css/badge-admin.css`, which styles
 * `details#edit-*-settings` under Gin). A count control cannot see two
 * rosters that disagree but hold the same number of files; one owner can.
 *
 * `isAdminContext()` is deliberately not shared: it widens the path rule with
 * selectors that can only match inside the admin UI, which is right for the
 * dark-signal question (a file painting Layout Builder chrome needs the admin
 * dark signal wherever it lives) and wrong for the attachment question (an
 * SDC component stylesheet has no `.libraries.yml` entry by design). Each
 * test picks the predicate that answers its own question; only the path rule
 * is one fact.
 */
trait AdminCssRosterTrait {

  /**
   * Selectors that can only ever match inside the admin UI.
   *
   * A stylesheet containing one of these paints something an editor sees
   * under Gin or Claro, whatever directory the file lives in.
   */
  private const ADMIN_ONLY_SELECTORS = [
    'layout-builder__',
    'gin--dark-mode',
    '.claro',
  ];

  /**
   * Whether a stylesheet is admin CSS by where it lives.
   *
   * The three shapes the suite uses: a `css/admin/` directory, an
   * `admin-*.css` name, and a `*-admin.css` name.
   *
   * @param string $file
   *   Absolute or relative path.
   *
   * @return bool
   *   TRUE when the file is admin CSS by path.
   */
  private function isAdminPath(string $file): bool {
    $base = basename($file, '.css');

    return str_contains($file, '/css/admin/')
      || str_starts_with($base, 'admin-')
      || str_ends_with($base, '-admin');
  }

  /**
   * Whether a stylesheet paints something rendered by the admin theme.
   *
   * @param string $file
   *   Absolute path.
   * @param string $css
   *   The file contents, comments already stripped.
   *
   * @return bool
   *   TRUE when the file is admin CSS by path or by selector.
   */
  private function isAdminContext(string $file, string $css): bool {
    if ($this->isAdminPath($file)) {
      return TRUE;
    }
    foreach (self::ADMIN_ONLY_SELECTORS as $selector) {
      if (str_contains($css, $selector)) {
        return TRUE;
      }
    }
    return FALSE;
  }

  /**
   * Every admin-context stylesheet, keyed by path, comments already stripped.
   *
   * @return array<string, string>
   *   Absolute path => stripped CSS.
   */
  private function adminContextRoster(): array {
    $roster = [];
    foreach ($this->cssSourceFiles() as $file) {
      $css = $this->stripCssComments((string) file_get_contents($file));
      if ($this->isAdminContext($file, $css)) {
        $roster[$file] = $css;
      }
    }

    return $roster;
  }

  /**
   * Every stylesheet the suite ships.
   *
   * Excludes `tests/`, where a fixture may hold a deliberately wrong signal,
   * and `node_modules/`, which is not ours.
   *
   * @return list<string>
   *   Absolute paths, sorted so failure messages are stable.
   */
  private function cssSourceFiles(): array {
    $found = $this->scanSuite(
      static fn (string $path): bool => str_ends_with($path, '.css'),
    );
    sort($found);

    return $found;
  }

  /**
   * Every file under the suite root a predicate accepts.
   *
   * @param callable(string): bool $accept
   *   Predicate applied to each absolute path.
   *
   * @return list<string>
   *   Absolute paths.
   */
  private function scanSuite(callable $accept): array {
    $found = [];
    $iterator = new \RecursiveIteratorIterator(
      new \RecursiveDirectoryIterator(
        $this->suiteRoot(),
        \FilesystemIterator::SKIP_DOTS,
      ),
    );

    foreach ($iterator as $file) {
      if (!$file instanceof \SplFileInfo || !$file->isFile()) {
        continue;
      }
      $path = $file->getPathname();
      if (str_contains($path, '/tests/')) {
        continue;
      }
      if (str_contains($path, '/node_modules/')) {
        continue;
      }
      if ($accept($path)) {
        $found[] = $path;
      }
    }

    return $found;
  }

  /**
   * CSS with its comments removed, so prose is never graded as a rule.
   *
   * @param string $css
   *   The file contents.
   *
   * @return string
   *   The same string with every comment replaced by newline-preserving
   *   whitespace, so reported line numbers stay true.
   */
  private function stripCssComments(string $css): string {
    return (string) preg_replace_callback(
      '#/\*.*?\*/#s',
      static fn (array $m): string
        => str_repeat("\n", substr_count($m[0], "\n")),
      $css,
    );
  }

  /**
   * The `modules/apex` root these tests grade.
   *
   * @return string
   *   Absolute path.
   */
  private function suiteRoot(): string {
    return dirname(__DIR__, 4);
  }

  /**
   * A path relative to the suite root, for readable failure messages.
   *
   * @param string $file
   *   The absolute path.
   *
   * @return string
   *   The relative path.
   */
  private function relativeToSuite(string $file): string {
    return str_replace($this->suiteRoot() . '/', '', $file);
  }

}
