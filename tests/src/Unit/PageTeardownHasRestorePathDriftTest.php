<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * No page-teardown listener without a back/forward cache restore path.
 *
 * `pagehide` fires both when a document is discarded and when it goes into
 * the back/forward cache (`event.persisted === TRUE`). A teardown that runs on
 * `pagehide` and never rebuilds leaves a restored page without its handlers,
 * because Drupal behaviors do not re-attach on a bfcache restore.
 * `beforeunload` is worse: it also fires for a navigation the visitor then
 * cancels, and it makes a page ineligible for the bfcache in some browsers.
 * This is the bug class C6 of docs/planning/plans/PLAN-SWEEP-B.md, found in
 * apex_menu/js/menu/apex-menu-state-manager.js and fixed by deleting its
 * teardown.
 *
 * The rule: shipped JS adds no `beforeunload` listener, and a file that adds
 * a `pagehide` listener also adds a `pageshow` listener that reads
 * `persisted`. The positive control is `apex-menu-side.js`, whose `pageshow`
 * handler resets on `event.persisted`.
 *
 * ALLOWED names a file that breaks the rule on purpose, with the reason. It
 * only shrinks: an entry whose file no longer breaks the rule fails, so it
 * cannot outlive its reason.
 *
 * The scan reads `addEventListener('<type>'` across line breaks and the
 * `window.on<type> =` property form. Known gaps, not detected: an event type
 * held in a variable, `addEventListener` called through an alias, and a
 * `persisted` check that lives in another file.
 */
#[Group('apex')]
final class PageTeardownHasRestorePathDriftTest extends TestCase {

  /**
   * Directory names never walked: vendored code and the other lane's module.
   *
   * @var list<string>
   */
  private const EXCLUDED_DIRS = ['node_modules', 'apex_widgets'];

  /**
   * Measured 2026-10-17: 6 files add a `pageshow` listener.
   *
   * Apex-menu-side.js, apex-menu-mobile.js, overlay-search.js,
   * overlay-login.js, apex-off-canvas.js and the preloader overlay.js. The
   * floor proves the walk and the multi-line pattern both work.
   */
  private const MINIMUM_PAGESHOW_FILES = 6;

  /**
   * Files that break the rule on purpose, keyed by suite-relative path.
   *
   * @var array<string, string>
   */
  private const ALLOWED = [
    'modules/apex_menu/js/components/apex-menu-utils.js' => 'Its once() pagehide listener clears one transient animation-queue entry; an empty queue is the correct state after a restore.',
    'modules/apex_menu/js/debug/apex-menu-debugger.js' => 'Debug library only; its beforeunload listener logs and validates and tears nothing down.',
  ];

  /**
   * Every rule break is on ALLOWED, and every ALLOWED entry still breaks it.
   */
  public function testTeardownListenersHaveARestorePath(): void {
    $root = dirname(__DIR__, 3);
    $found = [];
    $pageshowFiles = 0;

    foreach ($this->jsFiles($root) as $path) {
      $relative = substr($path, strlen($root) + 1);
      $result = $this->scan((string) file_get_contents($path));
      if ($result['pageshow']) {
        $pageshowFiles++;
      }
      if ($result['violations'] !== []) {
        $found[$relative] = $result['violations'];
      }
    }

    self::assertGreaterThanOrEqual(
      self::MINIMUM_PAGESHOW_FILES,
      $pageshowFiles,
      'Only ' . $pageshowFiles . ' files with a pageshow listener were found; '
      . '6 were measured on 2026-10-17. Fix the walk before trusting a PASS.'
    );

    $unlisted = array_diff_key($found, self::ALLOWED);
    self::assertSame(
      [],
      $unlisted,
      "A file tears down on beforeunload, or on pagehide with no pageshow\n"
      . "handler that reads event.persisted. A page restored from the\n"
      . "back/forward cache then runs without what was torn down, because\n"
      . "behaviors do not re-attach. Delete the teardown (a discarded\n"
      . "document frees its own listeners) or restore on persisted pageshow.\n"
    );

    self::assertSame(
      [],
      array_keys(array_diff_key(self::ALLOWED, $found)),
      "ALLOWED names a file that no longer breaks the rule (fixed, moved or\n"
      . "deleted). Remove the entry in the same commit.\n"
    );
  }

  /**
   * The detector catches planted breaks and passes the correct forms.
   */
  public function testDetectorSeparatesTeardownFromRestorePath(): void {
    $planted = [
      'beforeunload' => "window.addEventListener('beforeunload', () => { s.cleanup(); });",
      'beforeunload, multi-line' => "window.addEventListener(\n  'beforeunload',\n  cleanup,\n);",
      'beforeunload property' => 'window.onbeforeunload = cleanup;',
      'pagehide alone' => "window.addEventListener('pagehide', () => { s.cleanup(); });",
      'pagehide, pageshow without persisted' => "window.addEventListener('pagehide', a);\nwindow.addEventListener('pageshow', b);",
      'the C6 code as it was' => "if (window.addEventListener) {\n"
      . "  window.addEventListener('beforeunload', () => {\n"
      . "    Drupal.apexMenu.menuState.cleanup();\n  });\n"
      . "  window.addEventListener('pagehide', () => {\n"
      . "    Drupal.apexMenu.menuState.cleanup();\n  });\n}",
    ];
    foreach ($planted as $label => $source) {
      self::assertNotSame(
        [],
        $this->scan($source)['violations'],
        'The planted break was not caught: ' . $label
      );
    }

    $correct = [
      'pagehide with persisted pageshow' => "window.addEventListener('pagehide', a);\n"
      . "window.addEventListener(\n  'pageshow',\n  (event) => { if (event.persisted) { reset(); } },\n);",
      'pageshow only' => "window.addEventListener('pageshow', (event) => { if (event.persisted) { r(); } });",
      'commented out' => "// window.addEventListener('beforeunload', cleanup);",
      'docblock' => " * Calls window.addEventListener('pagehide', cleanup) on unload.",
      'other events' => "window.addEventListener('resize', r);\ndocument.addEventListener('click', c);",
    ];
    foreach ($correct as $label => $source) {
      self::assertSame(
        [],
        $this->scan($source)['violations'],
        'A correct or commented form was flagged: ' . $label
      );
    }

    self::assertTrue(
      $this->scan("window.addEventListener(\n  'pageshow',\n  h,\n);")['pageshow'],
      'A multi-line pageshow listener was not counted.'
    );
  }

  /**
   * Find the rule breaks in one source.
   *
   * Comment lines (`//`, `/*`, ` *`) are blanked first, so a docblock that
   * names an event never counts.
   *
   * @param string $source
   *   The JS source.
   *
   * @return array{pageshow: bool, violations: list<string>}
   *   Whether the file adds a pageshow listener, and the breaks found.
   */
  private function scan(string $source): array {
    $code = [];
    foreach (explode("\n", $source) as $line) {
      $trimmed = ltrim($line);
      $code[] = (str_starts_with($trimmed, '//') || str_starts_with($trimmed, '*')
        || str_starts_with($trimmed, '/*')) ? '' : $line;
    }
    $code = implode("\n", $code);

    $adds = static fn (string $type): bool => (bool) preg_match(
      '/addEventListener\s*\(\s*([\'"`])' . $type . '\1|\bon' . $type . '\s*=(?!=)/',
      $code
    );

    $pageshow = $adds('pageshow');
    $violations = [];
    if ($adds('beforeunload')) {
      $violations[] = 'beforeunload';
    }
    if ($adds('pagehide') && !($pageshow && preg_match('/\.persisted\b/', $code))) {
      $violations[] = 'pagehide without a persisted pageshow';
    }

    return ['pageshow' => $pageshow, 'violations' => $violations];
  }

  /**
   * Every JS file under the suite, minus excluded and minified files.
   *
   * @param string $root
   *   The suite root.
   *
   * @return list<string>
   *   Absolute paths, sorted.
   */
  private function jsFiles(string $root): array {
    $files = [];
    $iterator = new \RecursiveIteratorIterator(
      new \RecursiveCallbackFilterIterator(
        new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS),
        static fn (\SplFileInfo $file): bool => !($file->isDir()
          && in_array($file->getFilename(), self::EXCLUDED_DIRS, TRUE))
      )
    );
    foreach ($iterator as $file) {
      $name = $file->getFilename();
      if (str_ends_with($name, '.js') && !str_ends_with($name, '.min.js')) {
        $files[] = $file->getPathname();
      }
    }
    sort($files);

    return $files;
  }

}
