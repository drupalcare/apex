<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit;

use Drupal\Tests\apex\Traits\SourceTreeWalkerTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * A README never points a stranger at a file the release tarball leaves out.
 *
 * The drupal.org packager builds the tarball with `git archive`, which honors
 * the `export-ignore` lines in modules/apex/.gitattributes. A relative link to
 * `docs/` or `scripts/` works in the git repository and is dead on a site. Two
 * checks: every relative Markdown link resolves to a file that exists and is
 * not export-ignored, and every README that names the repo-root
 * `docs/architecture/` says in the same paragraph that it is not shipped.
 */
#[Group('apex')]
final class ReadmeLinksSurviveTheTarballDriftTest extends TestCase {
  use SourceTreeWalkerTrait;

  /**
   * Every relative README link resolves and is shipped.
   */
  public function testRelativeLinksResolveAndAreShipped(): void {
    $root = dirname(__DIR__, 3);
    $ignores = $this->exportIgnores((string) file_get_contents($root . '/.gitattributes'));
    $readmes = $this->readmes($root);
    $links = 0;
    $bad = [];

    foreach ($readmes as $readme) {
      foreach ($this->relativeLinks((string) file_get_contents($readme)) as $target) {
        $links++;
        $resolved = $this->normalize(dirname($readme) . '/' . $target);
        $relative = ltrim(substr($resolved, strlen($root)), '/');
        if (!str_starts_with($resolved, $root . '/') || !file_exists($resolved)) {
          $bad[] = sprintf('%s links to %s, which does not exist', substr($readme, strlen($root) + 1), $target);
        }
        elseif ($this->isIgnored($relative, $ignores)) {
          $bad[] = sprintf('%s links to %s, which the tarball leaves out', substr($readme, strlen($root) + 1), $target);
        }
      }
    }

    // Control: the scan must find READMEs and links, or "no bad link" is
    // vacuous.
    $this->assertGreaterThanOrEqual(30, count($readmes));
    $this->assertGreaterThanOrEqual(30, $links);
    $this->assertSame([], $bad);
  }

  /**
   * A README that names repo-root docs says they are not in the package.
   */
  public function testRepoRootDocsMentionsSayNotShipped(): void {
    $root = dirname(__DIR__, 3);
    $mentions = 0;
    $bad = [];

    foreach ($this->readmes($root) as $readme) {
      foreach ($this->unshippedMentions((string) file_get_contents($readme)) as $paragraph) {
        $bad[] = sprintf('%s: %s', substr($readme, strlen($root) + 1), substr(trim($paragraph), 0, 60));
      }
      $mentions += preg_match_all('/docs\/architecture\//', (string) file_get_contents($readme)) ?: 0;
    }

    // Control: the READMEs name repo-root docs today (7 mentions measured).
    $this->assertGreaterThanOrEqual(5, $mentions);
    $this->assertSame([], $bad);
  }

  /**
   * Positive controls for the three helpers, on synthetic input.
   */
  public function testHelpersCatchWhatTheyAreMeantTo(): void {
    $md = "See [a](./CHANGELOG.md), [b](docs/x.md#top), [c](https://example.com), [d](#frag), [e](mailto:x@y.z).";
    $this->assertSame(['./CHANGELOG.md', 'docs/x.md'], $this->relativeLinks($md));

    $ignores = $this->exportIgnores("/docs export-ignore\n/modules/m/scripts export-ignore\n*.php text\n# /x export-ignore\n");
    $this->assertSame(['docs', 'modules/m/scripts'], $ignores);
    $this->assertTrue($this->isIgnored('docs/x.md', $ignores));
    $this->assertTrue($this->isIgnored('modules/m/scripts', $ignores));
    $this->assertFalse($this->isIgnored('modules/m/README.md', $ignores));
    // cspell:ignore docsx
    $this->assertFalse($this->isIgnored('docsx/y.md', $ignores));

    $this->assertCount(1, $this->unshippedMentions("Use `docs/architecture/a.md` for details.\n\nOther text."));
    $this->assertCount(0, $this->unshippedMentions("Use `docs/architecture/a.md`, not in the release package."));
    $this->assertCount(0, $this->unshippedMentions("Use `docs/architecture/a.md` in the APEX git repository."));
    $this->assertCount(0, $this->unshippedMentions("<!-- Previously `docs/architecture/a.md`. -->"));
    $this->assertSame('/a/c', $this->normalize('a/b/../c'));
  }

  /**
   * Paragraphs that mention docs/architecture/ without saying it is unshipped.
   *
   * @return list<string>
   *   The offending paragraphs.
   */
  private function unshippedMentions(string $markdown): array {
    $out = [];
    // A comment is not rendered, so a stranger never reads it.
    $markdown = preg_replace('/<!--.*?-->/s', '', $markdown) ?? $markdown;
    foreach (preg_split('/\R\s*\R/', $markdown) ?: [] as $paragraph) {
      if (!str_contains($paragraph, 'docs/architecture/')) {
        continue;
      }
      $flat = preg_replace('/\s+/', ' ', $paragraph) ?? $paragraph;
      if (!preg_match('/not in the release package|APEX git repository/', $flat)) {
        $out[] = $paragraph;
      }
    }
    return $out;
  }

  /**
   * Relative link targets in Markdown, without anchors.
   *
   * @return list<string>
   *   Link paths.
   */
  private function relativeLinks(string $markdown): array {
    $out = [];
    preg_match_all('/\]\(([^)\s]+)\)/', $markdown, $m);
    foreach ($m[1] as $target) {
      if (preg_match('#^([a-z][a-z0-9+.-]*:|\#|/)#i', $target)) {
        continue;
      }
      $out[] = explode('#', $target)[0];
    }
    return $out;
  }

  /**
   * Paths marked export-ignore, relative to the module root.
   *
   * @return list<string>
   *   Paths without a leading slash.
   */
  private function exportIgnores(string $gitattributes): array {
    $out = [];
    foreach (preg_split('/\R/', $gitattributes) ?: [] as $line) {
      if (preg_match('#^/(\S+)\s+export-ignore\s*$#', $line, $m)) {
        $out[] = $m[1];
      }
    }
    return $out;
  }

  /**
   * Whether a module-relative path is at or under an export-ignored path.
   *
   * @param string $relative
   *   Path relative to the module root.
   * @param list<string> $ignores
   *   Output of exportIgnores().
   */
  private function isIgnored(string $relative, array $ignores): bool {
    foreach ($ignores as $ignore) {
      if ($relative === $ignore || str_starts_with($relative, $ignore . '/')) {
        return TRUE;
      }
    }
    return FALSE;
  }

  /**
   * Collapses `.` and `..` segments without touching the filesystem.
   */
  private function normalize(string $path): string {
    $parts = [];
    foreach (explode('/', $path) as $segment) {
      if ($segment === '..') {
        array_pop($parts);
      }
      elseif ($segment !== '.' && $segment !== '') {
        $parts[] = $segment;
      }
    }
    return '/' . implode('/', $parts);
  }

  /**
   * Every README.md under the module that the tarball includes.
   *
   * @return list<string>
   *   Absolute paths.
   */
  private function readmes(string $root): array {
    $out = [];
    $ignores = $this->exportIgnores((string) file_get_contents($root . '/.gitattributes'));
    $it = self::sourceTreeWalker($root);
    foreach ($it as $file) {
      $path = $file->getPathname();
      if ($file->getFilename() !== 'README.md' || str_contains($path, '/node_modules/')) {
        continue;
      }
      if (!$this->isIgnored(substr($path, strlen($root) + 1), $ignores)) {
        $out[] = $path;
      }
    }
    sort($out);
    return $out;
  }

}
