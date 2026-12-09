<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit;

use Drupal\Tests\apex\Traits\MonorepoRootTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Every `|raw` in a shipped template says, in the template, why it is safe.
 *
 * `|raw` disables Twig's autoescaping, a deliberate decision that the value is
 * already safe markup (sanitized SVG, a `processed_text` render, a hardcoded
 * literal). No scanner can decide safety; this requires the author to state
 * the reason next to the code. Stored text with a text format goes through
 * `'#type' => 'processed_text'` with the stored format instead
 * (`ApexPreloaderHooks::renderMessage()`,
 * `CopyrightBlock::renderFormattedText()`). See
 * `docs/planning/SECURITY-ADVISORY-WATCH.md`.
 *
 * A justification is a Twig comment on, or immediately above, the line naming
 * the sanitizer, the producer, or the reason. The vocabulary is broad
 * (::JUSTIFICATION_MARKERS): presence is checked, not intent, so a comment that
 * merely repeats the code is an accepted limit.
 *
 * ::commentMask() and ::justificationAbove() are written out rather than
 * inlined as a regex because a simple scan went wrong three ways: it missed a
 * justification on the line above, read a `|raw` inside a docblock sentence as
 * a live site, and failed on a `|raw` on the second line of a wrapped tag.
 * The two controls below prove the scan reads a real tree and still catches a
 * planted violation.
 */
#[Group('apex')]
final class RawFilterJustificationDriftTest extends TestCase {

  use MonorepoRootTrait;

  /**
   * Trees graded. All three are this lane's; `apex_author` is not.
   *
   * @var list<string>
   */
  private const TREES = ['modules/apex', 'modules/apex_builder', 'themes'];

  /**
   * Substrings that read as a stated reason rather than a restatement.
   *
   * @var list<string>
   */
  private const JUSTIFICATION_MARKERS = [
    'sanitiz',
    'safe',
    'not user input',
    'no input',
    'already filtered',
    'processed_text',
    'bundled',
    'pre-render',
    'non-use',
    'hardcoded',
    'markup',
    'escaped',
    'trusted',
  ];

  /**
   * Every `|raw` output site carries a stated reason.
   */
  public function testEveryRawFilterIsJustifiedInPlace(): void {
    $bare = [];
    $sites = 0;
    $files = 0;

    foreach ($this->templates() as $file) {
      $files++;
      $lines = explode("\n", (string) file_get_contents($file));
      $mask = $this->commentMask($lines);

      foreach ($lines as $i => $line) {
        if (!str_contains($line, '|raw') || $mask[$i]) {
          continue;
        }
        $sites++;
        if ($this->justificationAbove($lines, $i) === NULL) {
          $bare[] = $this->relative($file) . ':' . ($i + 1);
        }
      }
    }

    // Two floors: an absence assertion also passes on a traversal that read
    // nothing.
    self::assertGreaterThan(
      100,
      $files,
      'Only ' . $files . ' templates were read across three trees, which means '
      . 'the traversal is broken rather than the trees being clean.'
    );
    self::assertGreaterThan(
      10,
      $sites,
      'Only ' . $sites . ' `|raw` sites were found. The suite has had around '
      . 'twenty for a long time, so a much smaller number means this scan is '
      . 'looking in the wrong place.'
    );

    self::assertSame(
      [],
      $bare,
      sprintf(
        "%d `|raw` site(s) carry no stated reason.\n\n"
        . "`|raw` turns OFF autoescaping, so each one needs a Twig comment on "
        . "or above the line saying why the value is already safe markup -- "
        . "which sanitizer ran, which service produced it, or that it is a "
        . "bundled literal. If the value is stored text WITH a text format, do "
        . "not annotate it: render it through '#type' => 'processed_text' "
        . "instead.\n\n  %s",
        count($bare),
        implode("\n  ", $bare)
      )
    );
  }

  /**
   * The scanner catches a planted bare `|raw`, and accepts an annotated one.
   *
   * A control in both directions: a scanner that never reports would pass
   * the test above, and one that fails everything would be useless.
   */
  public function testTheScannerCanSeeAKnownPositiveAndNegative(): void {
    $bare = ['<span>{{ value|raw }}</span>'];
    $mask = $this->commentMask($bare);
    self::assertFalse($mask[0], 'A plain markup line is not a comment.');
    self::assertNull(
      $this->justificationAbove($bare, 0),
      'The scanner accepted a `|raw` with nothing above it, so a PASS from '
      . 'this test would prove nothing.'
    );

    $annotated = [
      '{# value is pre-sanitized by SvgSanitizerInterface. #}',
      '<span>{{ value|raw }}</span>',
    ];
    self::assertNotNull(
      $this->justificationAbove($annotated, 1),
      'The scanner rejected a correctly annotated `|raw`. It would fail honest '
      . 'templates, which is how a gate gets ignored.'
    );

    // A `|raw` written inside a comment is not a live site.
    $inComment = [
      '{# Output via |raw to inject the submenu.',
      '   Second line of the same comment. #}',
      '<span>{{ below_html|raw }}</span>',
    ];
    $inMask = $this->commentMask($inComment);
    self::assertTrue($inMask[0], 'The comment opener must be masked.');
    self::assertTrue(
      $inMask[1],
      'A continuation line inside a multi-line comment must be masked too -- '
      . 'missing this is what made an earlier revision report a prose '
      . 'sentence as a live `|raw` site.'
    );
    self::assertFalse($inMask[2], 'The line after `#}` is live code again.');

    // The `|raw` sits on the second line of a wrapped tag.
    $wrapped = [
      '{# code is a bundled literal. #}',
      '<pre class="x"',
      '     data-y="1">{{ code|raw }}</pre>',
    ];
    self::assertNotNull(
      $this->justificationAbove($wrapped, 2),
      'The scanner could not see past a wrapped tag to the comment above it.'
    );
  }

  /**
   * Which lines sit inside, or open, a `{# ... #}` comment.
   *
   * @param list<string> $lines
   *   The file's lines.
   *
   * @return list<bool>
   *   TRUE where the line is comment text rather than live code.
   */
  private function commentMask(array $lines): array {
    $mask = [];
    $depth = 0;

    foreach ($lines as $line) {
      $opened = substr_count($line, '{#');
      $closed = substr_count($line, '#}');
      $mask[] = $depth > 0 || $opened > 0;
      $depth += $opened - $closed;
      if ($depth < 0) {
        $depth = 0;
      }
    }

    return $mask;
  }

  /**
   * The stated reason for the `|raw` at $index, or NULL when there is none.
   *
   * Looks on the line itself, then walks upward past blank lines and past the
   * continuation lines of a wrapped tag, absorbing a whole `{# ... #}` block.
   *
   * @param list<string> $lines
   *   The file's lines.
   * @param int $index
   *   Zero-based index of the `|raw` line.
   *
   * @return string|null
   *   The justification text, or NULL.
   */
  private function justificationAbove(array $lines, int $index): ?string {
    if (str_contains($lines[$index], '{#')) {
      return $this->markerIn($lines[$index]);
    }

    $i = $index - 1;
    while ($i >= 0) {
      $trimmed = trim($lines[$i]);
      if ($trimmed === '') {
        $i--;
        continue;
      }
      if (str_contains($trimmed, '#}')) {
        break;
      }
      // A wrapped tag's earlier line; three lines cover a `<pre ...>` split
      // across two or three.
      if ($index - $i <= 3 && !str_starts_with($trimmed, '{#')) {
        $i--;
        continue;
      }
      break;
    }

    if ($i < 0) {
      return NULL;
    }

    $buffer = [];
    if (str_contains($lines[$i], '#}')) {
      while ($i >= 0) {
        $buffer[] = $lines[$i];
        if (str_contains($lines[$i], '{#')) {
          break;
        }
        $i--;
      }
    }
    else {
      $buffer[] = $lines[$i];
    }

    return $this->markerIn(implode(' ', $buffer));
  }

  /**
   * The first justification marker present in a string, or NULL.
   *
   * @param string $text
   *   Candidate comment text.
   *
   * @return string|null
   *   The marker found, or NULL.
   */
  private function markerIn(string $text): ?string {
    $haystack = strtolower($text);
    foreach (self::JUSTIFICATION_MARKERS as $marker) {
      if (str_contains($haystack, $marker)) {
        return $marker;
      }
    }

    return NULL;
  }

  /**
   * Every shipped Twig template across the graded trees.
   *
   * Excludes `tests/`: a fixture may hold a deliberately unjustified `|raw`,
   * and grading one would make this test measure its own inputs.
   *
   * @return list<string>
   *   Absolute paths, sorted.
   */
  private function templates(): array {
    $found = [];

    foreach (self::TREES as $tree) {
      $dir = $this->root() . '/' . $tree;
      if (!is_dir($dir)) {
        continue;
      }

      $iterator = new \RecursiveIteratorIterator(
        new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)
      );
      foreach ($iterator as $file) {
        if (!$file instanceof \SplFileInfo || !$file->isFile()) {
          continue;
        }
        $path = $file->getPathname();
        if (str_contains($path, '/tests/')
          || str_contains($path, '/node_modules/')
          || str_contains($path, '/vendor/')) {
          continue;
        }
        if ($file->getExtension() === 'twig') {
          $found[] = $path;
        }
      }
    }

    sort($found);

    return $found;
  }

  /**
   * A repository-relative path, for readable failure messages.
   *
   * @param string $file
   *   Absolute path.
   *
   * @return string
   *   The path with the repository root removed.
   */
  private function relative(string $file): string {
    return str_replace($this->root() . '/', '', $file);
  }

  /**
   * The repository root.
   *
   * @return string
   *   Absolute path.
   */
  private function root(): string {
    return self::requireMonorepoRoot();
  }

}
