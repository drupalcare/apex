<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Every APEX README follows the template in docs/requirements/readme.md.
 *
 * The clause that cannot be reviewed by eye is
 * `testNoLinkEscapesTheShippedPackage`: a relative link resolving outside
 * `modules/apex/` works in the monorepo, but the module ships as
 * `apex/modules/<name>/`, so `../../../../` lands outside the tarball and is
 * a 404 on drupal.org.
 *
 * Line width is not asserted: Drupal's own `_readme/readme.twig` ships a
 * ~180-character Installation line carrying a URL.
 *
 * @see docs/requirements/readme.md
 */
#[Group('apex')]
final class ReadmeTemplateConformanceTest extends TestCase {

  /**
   * The `##` headings every README carries, in the order they must appear.
   *
   * Extra headings between these are fine; a missing one, or two out of
   * order, is not, because the table of contents follows this order.
   */
  private const REQUIRED_HEADINGS = [
    'Overview',
    'Requirements',
    'Installation',
    'Configuration',
    'Usage',
    'Troubleshooting',
    'Changelog',
    'Maintainers',
    'License',
  ];

  /**
   * Text that means the README was never finished.
   *
   * The first two are Drupal's own generator placeholders
   * (`_readme/readme.twig`, `_module/README.md.twig`); the rest are ours.
   */
  private const UNFINISHED = [
    '@todo',
    'DESCRIBE_',
    'YOUR_NICKNAME',
    'Pending Phase 5 docs polish',
  ];

  /**
   * The section name d.o. does not use, kept out by name.
   *
   * Keeps the rename from landing as an addition that answers the same
   * question twice.
   */
  private const RETIRED_HEADING = 'Dependencies';

  /**
   * Every README opens with an H1 naming the module.
   */
  public function testEveryReadmeOpensWithAnApexH1(): void {
    $wrong = [];

    foreach ($this->readmes() as $name => $file) {
      $first = strtok((string) file_get_contents($file), "\n");
      $first = $first === FALSE ? '' : trim($first);

      if (!str_starts_with($first, '# APEX ')) {
        $wrong[] = sprintf('%s: line 1 is "%s"', $name, $first);
      }
    }

    $this->assertNotEmpty($this->readmes(), 'No READMEs found to check.');
    $this->assertSame([], $wrong, sprintf(
      "%d README(s) do not open with an `# APEX <name>` H1:\n  %s",
      count($wrong),
      implode("\n  ", $wrong),
    ));
  }

  /**
   * Every required heading is present, and they run in the template's order.
   */
  public function testRequiredHeadingsArePresentAndInOrder(): void {
    $missing = [];
    $disordered = [];

    foreach ($this->readmes() as $name => $file) {
      $headings = $this->headings($file);

      $absent = array_values(array_diff(self::REQUIRED_HEADINGS, $headings));
      if ($absent !== []) {
        $missing[] = $name . ': ' . implode(', ', $absent);
        // Order is meaningless when pieces are missing; one finding per file.
        continue;
      }

      // Only the required ones, in the order this README puts them.
      $present = array_values(
        array_intersect($headings, self::REQUIRED_HEADINGS)
      );
      if ($present !== self::REQUIRED_HEADINGS) {
        $disordered[] = sprintf(
          '%s: %s',
          $name,
          implode(' > ', $present),
        );
      }
    }

    $this->assertSame([], $missing, sprintf(
      "%d README(s) are missing a required section:\n  %s\n\n"
      . "The template is docs/requirements/readme.md.",
      count($missing),
      implode("\n  ", $missing),
    ));

    $this->assertSame([], $disordered, sprintf(
      "%d README(s) carry the required sections out of order:\n  %s\n\n"
      . "Expected: %s",
      count($disordered),
      implode("\n  ", $disordered),
      implode(' > ', self::REQUIRED_HEADINGS),
    ));
  }

  /**
   * The retired `## Dependencies` heading is gone, not merely superseded.
   */
  public function testTheRetiredDependenciesHeadingIsGone(): void {
    $surviving = [];

    foreach ($this->readmes() as $name => $file) {
      if (in_array(self::RETIRED_HEADING, $this->headings($file), TRUE)) {
        $surviving[] = $name;
      }
    }

    $this->assertSame([], $surviving, sprintf(
      "%d README(s) still carry `## %s`. drupal.org's section name is "
      . "`Requirements`; keeping both makes the README answer one question "
      . "twice.\n  %s",
      count($surviving),
      self::RETIRED_HEADING,
      implode("\n  ", $surviving),
    ));
  }

  /**
   * The table of contents lists the `##` headings, in order.
   *
   * The ToC is a second copy of the structure; pinning it is cheaper than
   * deriving it, since READMEs are edited by hand.
   */
  public function testTheTableOfContentsMatchesTheHeadings(): void {
    $wrong = [];
    $checked = 0;

    foreach ($this->readmes() as $name => $file) {
      $text = (string) file_get_contents($file);
      $matched = preg_match(
        '/^## +Table of contents\s*$(.*?)(?=^## |\z)/ms',
        $text,
        $m,
      );
      if ($matched !== 1) {
        $wrong[] = $name . ': no `## Table of contents` section';
        continue;
      }
      $checked++;

      preg_match_all('/^- +(.+?)\s*$/m', $m[1], $items);
      $listed = array_map('trim', $items[1]);

      // The ToC lists the headings other than itself, in document order.
      $headings = array_values(array_filter(
        $this->headings($file),
        static fn (string $h): bool => $h !== 'Table of contents',
      ));

      if ($listed !== $headings) {
        $wrong[] = sprintf(
          "%s:\n      toc: %s\n      doc: %s",
          $name,
          implode(' > ', $listed),
          implode(' > ', $headings),
        );
      }
    }

    $this->assertSame([], $wrong, sprintf(
      "%d README(s) have a table of contents that disagrees with their own "
      . "headings:\n  %s",
      count($wrong),
      implode("\n  ", $wrong),
    ));

    $this->assertGreaterThan(
      0,
      $checked,
      'No table of contents was checked. Either every README lost one, or '
      . 'this reader stopped finding them — and the assertion above cannot '
      . 'tell those apart.',
    );
  }

  /**
   * No relative link resolves outside the packaged module suite.
   *
   * `modules/apex/` is the package root, so `../../../../docs/` resolves in
   * the monorepo but is a 404 in a release tarball.
   */
  public function testNoLinkEscapesTheShippedPackage(): void {
    $root = realpath($this->suiteRoot());
    $this->assertIsString($root, 'Could not resolve the suite root.');

    $escaping = [];
    $linksSeen = 0;

    foreach ($this->shippedDocs() as $name => $file) {
      $dir = dirname($file);
      preg_match_all(
        '/\]\(([^)#][^)]*)\)/',
        (string) file_get_contents($file),
        $m,
      );

      foreach ($m[1] as $target) {
        // Absolute URLs and anchors leave the filesystem entirely.
        if (preg_match('#^[a-z][a-z0-9+.-]*:|^//|^\##i', $target) === 1) {
          continue;
        }
        $linksSeen++;

        $resolved = $this->resolve($dir . '/' . strtok($target, '#'));
        if (!str_starts_with($resolved, $root . DIRECTORY_SEPARATOR)
          && $resolved !== $root) {
          $escaping[] = $name . ': ' . $target;
        }
      }
    }

    // Control: a regex that stopped matching links and a suite with no links
    // produce the same empty $escaping. Every README carries one relative
    // link, `./CHANGELOG.md`, so the floor is one per module with slack.
    $this->assertGreaterThan(
      30,
      $linksSeen,
      'Expected at least one relative link per module README; found only '
      . $linksSeen . '. The link pattern has stopped matching, so the '
      . 'assertion below proves nothing.',
    );

    $this->assertSame([], $escaping, sprintf(
      "%d relative link(s) resolve outside modules/apex/ and will 404 in a "
      . "release tarball:\n  %s\n\nLink inside the package, or use an "
      . "absolute https://www.drupal.org/ URL.",
      count($escaping),
      implode("\n  ", $escaping),
    ));
  }

  /**
   * No upstream or in-house placeholder survives in a shipped README.
   */
  public function testNoUnfinishedPlaceholderSurvives(): void {
    $found = [];

    foreach ($this->readmes() as $name => $file) {
      $text = (string) file_get_contents($file);
      foreach (self::UNFINISHED as $needle) {
        if (str_contains($text, $needle)) {
          $found[] = $name . ': ' . $needle;
        }
      }
    }

    $this->assertSame([], $found, sprintf(
      "%d README(s) still carry placeholder text:\n  %s\n\nA placeholder is "
      . "worse than an absent section: a reader who finds nothing keeps "
      . "looking, and a reader who finds a placeholder stops.",
      count($found),
      implode("\n  ", $found),
    ));
  }

  /**
   * The packaged suite root — `modules/apex`.
   *
   * @return string
   *   Absolute path to the directory that becomes the tarball root.
   */
  private function suiteRoot(): string {
    return dirname(__DIR__, 3);
  }

  /**
   * Every APEX sub-module README, keyed by machine name.
   *
   * @return array<string, string>
   *   Machine name => absolute README path.
   */
  private function readmes(): array {
    $found = glob($this->suiteRoot() . '/modules/apex_*', GLOB_ONLYDIR);
    $readmes = [];

    foreach (is_array($found) ? $found : [] as $dir) {
      $readme = $dir . '/README.md';
      if (is_file($readme)) {
        $readmes[basename($dir)] = $readme;
      }
    }

    return $readmes;
  }

  /**
   * The parent AGENTS.md carries its per-module blocks in alphabetical order.
   *
   * One file holds a block per sub-module; alphabetical order is what makes
   * scanning for one work, and an insertion can silently land out of order.
   */
  public function testTheParentAgentsFileIsAlphabetical(): void {
    $file = $this->suiteRoot() . '/AGENTS.md';
    if (!is_file($file)) {
      // AGENTS.md is in .gitignore, so a drupal.org checkout does not have it.
      $this->markTestSkipped('AGENTS.md is a local-only file.');
    }

    preg_match_all(
      '/^### (apex_\w+)$/m',
      (string) file_get_contents($file),
      $m,
    );
    $blocks = $m[1];

    $this->assertNotEmpty(
      $blocks,
      'No per-module blocks found in AGENTS.md. Either the heading format '
      . 'changed or the blocks are gone; this assertion cannot tell those '
      . 'apart, so it fails rather than passing on an empty scan.',
    );

    $sorted = $blocks;
    sort($sorted);
    $this->assertSame($sorted, $blocks, sprintf(
      "AGENTS.md's per-module blocks are out of alphabetical order:\n  %s",
      implode(' > ', $blocks),
    ));
  }

  /**
   * Every markdown file that ships inside the packaged suite.
   *
   * README and CHANGELOG. A CHANGELOG link to `../../../docs/planning/…`
   * resolves from `modules/apex/modules/<name>/` to `modules/docs/`, which
   * does not exist, so it is broken everywhere.
   *
   * @return array<string, string>
   *   "<module>/<file>" => absolute path.
   */
  private function shippedDocs(): array {
    $docs = [];

    foreach ($this->readmes() as $name => $readme) {
      $docs[$name . '/README.md'] = $readme;
      $changelog = dirname($readme) . '/CHANGELOG.md';
      if (is_file($changelog)) {
        $docs[$name . '/CHANGELOG.md'] = $changelog;
      }
    }

    return $docs;
  }

  /**
   * A README's `##` headings, in document order.
   *
   * @param string $file
   *   The README path.
   *
   * @return list<string>
   *   The heading texts, trimmed.
   */
  private function headings(string $file): array {
    preg_match_all(
      '/^## +(.+?)\s*$/m',
      (string) file_get_contents($file),
      $m,
    );

    return array_map('trim', $m[1]);
  }

  /**
   * Resolves a path lexically, without requiring it to exist.
   *
   * `realpath()` is wrong here: it returns FALSE for a link whose target is
   * missing, and a BROKEN link that escapes the package is exactly the case
   * this must still catch. Resolving the `..` segments by hand keeps the
   * two failure modes separate.
   *
   * @param string $path
   *   The path to resolve.
   *
   * @return string
   *   The lexically resolved absolute path, without a trailing slash.
   */
  private function resolve(string $path): string {
    $parts = [];

    foreach (explode('/', $path) as $segment) {
      if ($segment === '' || $segment === '.') {
        continue;
      }
      if ($segment === '..') {
        array_pop($parts);
        continue;
      }
      $parts[] = $segment;
    }

    return '/' . implode('/', $parts);
  }

}
