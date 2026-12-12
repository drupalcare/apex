<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit;

use Drupal\Tests\apex\Traits\MonorepoRootTrait;
use Drupal\Tests\apex\Traits\SourceTreeWalkerTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * No code in the three owned trees touches core Search or the retired module.
 *
 * Core is moving the Search module to a contributed project (policy
 * #3476883). APEX styles Search API through Views rather than core Search, so
 * any live reference to core Search's API is a dependency on a module that is
 * leaving core.
 *
 * It scans code, not prose: surviving mentions of core Search are deliberate
 * history in comments, so comments are stripped before matching (PHP via
 * `token_get_all()`, which decides what a comment is).
 *
 * `apex_search` is a prefix of the legitimate `apex_search_route_test`, which
 * routes `/search` for the verticals' finder tests, so the pattern refuses a
 * trailing name character.
 *
 * @see themes/apex_theme/tests/modules/apex_search_route_test
 * @see docs/planning/APEX-SEARCH-V2-DESIGN.md
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex')]
final class CoreSearchDecouplingDriftTest extends TestCase {

  use MonorepoRootTrait;
  use SourceTreeWalkerTrait;

  /**
   * The trees this lane owns, relative to the repository root.
   */
  private const TREES = [
    'modules/apex',
    'modules/apex_builder',
    'themes',
  ];

  /**
   * Extensions worth scanning, grouped by how their comments are stripped.
   */
  private const PHP_EXTENSIONS = ['php', 'module', 'theme', 'inc', 'install'];

  /**
   * Non-PHP extensions and the comment syntax each uses.
   */
  private const OTHER_EXTENSIONS = ['yml', 'twig', 'js', 'css'];

  /**
   * Patterns that must not appear in code, with what each one means.
   *
   * @var array<string, string>
   */
  private const FORBIDDEN = [
    // The service that answers "which search page is the default"; asking
    // for it assumes core Search is installed. Except the optional form
    // `@?search.search_page_repository`: apex_search falls back to core
    // Search when Search API is unusable, and the optional service resolves
    // to NULL when core Search is absent. A hard `@search.…` argument or a
    // `\Drupal::service()` call is still caught.
    '/(?<!@\?)search\.search_page_repository/' => 'the core Search page repository',
    '/SearchPageRepositoryInterface/' => "core Search's page repository API",
    // Route names generated per search page.
    '/search\.view_/' => "a core Search page route name",
    // The submodules core is moving out.
    '/\bsearch_node\b/' => "core's search_node submodule",
    '/\bsearch_help\b/' => "core's search_help submodule",
    // `apex_search` is not on this list: the machine name is reused by the
    // Search API module, so banning the name would condemn the replacement.
    // See testApexSearchDoesNotHardDependOnSearchApi() below.
  ];

  /**
   * The repository root.
   */
  private static function root(): string {
    return self::requireMonorepoRoot();
  }

  /**
   * Strips comments from a file's contents so only code is matched.
   *
   * @param string $path
   *   Absolute path, used only to pick the stripping strategy.
   * @param string $source
   *   The file contents.
   *
   * @return string
   *   The contents with comments removed.
   */
  private static function stripComments(string $path, string $source): string {
    $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));

    if (in_array($ext, self::PHP_EXTENSIONS, TRUE)) {
      // The tokenizer is not fooled by '#' or '//' inside a string literal.
      $out = '';
      foreach (token_get_all($source) as $token) {
        if (is_array($token)) {
          if ($token[0] === T_COMMENT || $token[0] === T_DOC_COMMENT) {
            continue;
          }
          $out .= $token[1];
          continue;
        }
        $out .= $token;
      }
      return $out;
    }

    if ($ext === 'twig') {
      return (string) preg_replace('/\{#.*?#\}/s', '', $source);
    }

    if ($ext === 'css') {
      return (string) preg_replace('#/\*.*?\*/#s', '', $source);
    }

    if ($ext === 'js') {
      $source = (string) preg_replace('#/\*.*?\*/#s', '', $source);
      // Only whole-line '//' comments, so a protocol-relative URL survives.
      return (string) preg_replace('#^\s*//.*$#m', '', $source);
    }

    // YAML: only whole-line '#' comments. An inline '#' is left in place so
    // an error is loud rather than hiding an occurrence inside a quoted
    // string.
    return (string) preg_replace('/^\s*#.*$/m', '', $source);
  }

  /**
   * Every scannable file in the owned trees.
   *
   * @return list<string>
   *   Absolute paths.
   */
  private static function files(): array {
    $wanted = array_merge(self::PHP_EXTENSIONS, self::OTHER_EXTENSIONS);
    $paths = [];

    foreach (self::TREES as $tree) {
      $dir = self::root() . '/' . $tree;
      if (!is_dir($dir)) {
        continue;
      }
      $iterator = self::sourceTreeWalker($dir);
      foreach ($iterator as $file) {
        if (!$file instanceof \SplFileInfo || !$file->isFile()) {
          continue;
        }
        $path = $file->getPathname();
        if (str_contains($path, '/node_modules/')) {
          continue;
        }
        // The scanner must not scan itself: its FORBIDDEN table and synthetic
        // controls contain every token it hunts for, in code.
        if (realpath($path) === realpath(__FILE__)) {
          continue;
        }
        if (in_array(strtolower($file->getExtension()), $wanted, TRUE)) {
          $paths[] = $path;
        }
      }
    }

    sort($paths);
    return $paths;
  }

  /**
   * The scan finds nothing, and the count proves it looked.
   *
   * The count assertion matters: a scan that reads zero files also reports
   * zero findings. The floor is far below the real number so legitimate
   * deletions do not turn it red.
   */
  public function testNoCodeInTheOwnedTreesTouchesCoreSearch(): void {
    $files = self::files();

    $this->assertGreaterThan(
      500,
      count($files),
      'Control: the scan must actually reach the owned trees. A near-zero '
      . 'count means the root or the extension filter is wrong, not that the '
      . 'codebase is clean.',
    );

    $findings = [];
    foreach ($files as $path) {
      $code = self::stripComments(
        $path,
        (string) file_get_contents($path),
      );
      foreach (self::FORBIDDEN as $pattern => $meaning) {
        if (preg_match($pattern, $code, $m) === 1) {
          $rel = substr($path, strlen(self::root()) + 1);
          $findings[] = sprintf('%s: %s (%s)', $rel, $m[0], $meaning);
        }
      }
    }

    $this->assertSame(
      [],
      $findings,
      "Core Search is leaving core (policy #3476883) and apex_search was "
      . "retired on 2026-09-08. These are live code references, not comments "
      . "-- comments are stripped before matching, so each one below is a real "
      . "dependency:\n  " . implode("\n  ", $findings),
    );
  }

  /**
   * The apex_search module must DETECT Search API, never require it.
   *
   * A hard contrib dependency drags the module's core range down to the
   * dependency's and drops it out of the apex-full recipe (Drupal validates
   * the entire install list before installing anything). Search API declares
   * no `^12` today; runtime detection costs nothing.
   *
   * The Search API config apex_search ships lives in `config/optional/`, which
   * core skips when dependencies are unmet
   * (`ConfigInstaller::installOptionalConfig()`, ConfigInstaller.php:281).
   */
  public function testApexSearchDoesNotHardDependOnSearchApi(): void {
    $info = self::root()
      . '/modules/apex/modules/apex_search/apex_search.info.yml';

    if (!file_exists($info)) {
      $this->markTestSkipped('apex_search is not present in this tree.');
    }

    $raw = (string) file_get_contents($info);

    // Control: without a dependencies block, "no search_api dependency" would
    // be true of a file this test cannot really read.
    $this->assertMatchesRegularExpression(
      '/^dependencies:/m',
      $raw,
      'Control: apex_search.info.yml declares a dependencies block.',
    );

    $this->assertDoesNotMatchRegularExpression(
      '/^\s*-\s*search_api:/m',
      $raw,
      'apex_search must detect Search API, never require it.',
    );

    $this->assertStringContainsString(
      'core_version_requirement: ^11.3 || ^12',
      $raw,
      'apex_search must keep the suite range. Narrowing it is what excluded '
      . 'the v1 module from the apex-full recipe.',
    );
  }

  /**
   * The scanner can see a positive, and prose does not trip it.
   *
   * Both directions on synthetic input: code containing the tokens must be
   * caught, and a docblock containing the same tokens must not be.
   */
  public function testTheScannerDetectsPositiveAndIgnoresProse(): void {
    $code = <<<'PHP_SNIPPET'
    <?php
    $repo = \Drupal::service('search.search_page_repository');
    $page = Url::fromRoute('search.view_node');
    PHP_SNIPPET;

    $prose = <<<'PHP_SNIPPET'
    <?php
    /**
     * This used to ask search.search_page_repository for the default page,
     * and apex_search styled the result. Both are retired.
     */
    // apex_search is gone; see search.view_node in the history.
    $x = 1;
    PHP_SNIPPET;

    // Optional-service exception: a soft `@?` argument passes, a hard `@`
    // argument does not.
    $pattern = array_key_first(self::FORBIDDEN);
    $this->assertSame(0, preg_match($pattern, "      - '@?search.search_page_repository'"));
    $this->assertSame(1, preg_match($pattern, "      - '@search.search_page_repository'"));

    $hits = static fn(string $s): array => array_values(array_filter(
      array_keys(self::FORBIDDEN),
      static fn(string $p): bool
        => preg_match($p, self::stripComments('x.php', $s)) === 1,
    ));

    $this->assertNotEmpty(
      $hits($code),
      'Positive control: the scanner must catch a real reference. If this is '
      . 'empty the patterns are wrong and the main test is vacuous.',
    );

    $this->assertSame(
      [],
      $hits($prose),
      'Negative control: comments carrying the same words must NOT be caught, '
      . 'or the fix becomes deleting the reasons rather than the code.',
    );

    // The reused module name must not be caught.
    $this->assertSame(
      [],
      $hits('<?php $m = ["apex_search", "apex_search_route_test"];'),
      'The module name is legal again; only core Search API is forbidden.',
    );
  }

}
