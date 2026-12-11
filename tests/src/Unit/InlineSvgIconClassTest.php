<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit;

use Drupal\Tests\apex\Traits\SourceTreeWalkerTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Every inline icon the suite ships carries `apex-icon` and no size attribute.
 *
 * `apex_theme`'s `css/base/apex-base.css:345` sets `inline-flex`,
 * `line-height: 0` and `1em` sizing on `.apex-icon`, because an inline `<svg>`
 * inherits the text's line box and sits off the baseline without it. The same
 * file declares no `fill` (an icon keeps its own `fill="var(--r-text)"`, so
 * this test never asserts anything about `fill`) and carries a
 * `.apex-icon[width]` guard, a safety net only: a size attribute beats CSS in
 * contexts the guard does not cover, so it still comes off.
 *
 * Four things in this tree match `<svg` and are not text-flow icons:
 *
 * - `SvgSanitizer.php:327` is a regex.
 * - `ThemeSettingsSubscriber.php:282` is `['%tag' => '<svg>']`, a placeholder
 *   inside a `t()` help string, and the only attribute-less `<svg` in the
 *   tree, which makes "no attributes at all" a precise exclusion.
 * - `_svg-bars.html.twig` is the animated menu toggle, sized by
 *   `apex_theme/css/base/apex-svg-toggle.css` (inline-size plus
 *   aspect-ratio), not by 1em text sizing.
 * - the three `apex_performance` facade play buttons are sized by
 *   `.apex-performance-facade__play svg`
 *   (`apex-performance-embed-facade.css:124`).
 *
 * A count control guards both directions: asserting only "every icon has the
 * class" passes on a scan that found no icons, and asserting only the
 * exclusions would pass on a sweep that excluded everything.
 */
#[Group('apex')]
final class InlineSvgIconClassTest extends TestCase {

  use SourceTreeWalkerTrait;

  /**
   * Substrings identifying a tag that is deliberately not an icon.
   *
   * Keyed by needle, valued by the reason, so a failure can say WHY rather
   * than merely that a list disagreed.
   */
  private const NOT_AN_ICON = [
    '<svg\b[^>' => 'a regex in SvgSanitizer, not markup',
    'viewBox="8 5 44 30"' => 'the animated menu toggle; sized by apex-svg-toggle.css, not 1em text sizing',
    'viewBox="0 0 68 48"' => 'YouTube facade play button, sized by its own CSS',
    'viewBox="0 0 64 64"' => 'Vimeo/minimal facade play button, sized by its CSS',
  ];

  /**
   * Every icon carries the class, and none carries a size attribute.
   */
  public function testEveryInlineIconIsClassedAndUnsized(): void {
    $missingClass = [];
    $sized = [];
    $icons = 0;
    $excluded = 0;

    foreach ($this->sourceFiles() as $file) {
      $contents = (string) file_get_contents($file);
      preg_match_all('/<svg\b[^>]*>/i', $contents, $matches);

      foreach ($matches[0] as $tag) {
        if ($this->reasonToSkip($tag) !== NULL) {
          $excluded++;
          continue;
        }
        $icons++;

        $where = $this->relative($file) . ': ' . substr($tag, 0, 70);
        if (!preg_match('/\bclass\s*=\s*["\'][^"\']*\bapex-icon\b/i', $tag)) {
          $missingClass[] = $where;
        }
        // `(?<![-\w])` and not `\b`: a word boundary also sits between the
        // hyphen and the word in `stroke-width="2"`, which is a legitimate
        // presentation attribute and not a size.
        if (preg_match('/(?<![-\w])(width|height)\s*=/i', $tag)) {
          $sized[] = $where;
        }
      }
    }

    // Control: a scan that matched nothing passes both assertions below.
    $this->assertGreaterThanOrEqual(
      50,
      $icons,
      'Expected at least 50 inline icons across the suite. A smaller number '
      . 'means this scan is looking in the wrong place, not that the suite '
      . 'shed its icons.',
    );
    $this->assertGreaterThanOrEqual(
      6,
      $excluded,
      'The exclusion list matched almost nothing, which means the tags it '
      . 'names have been edited and it is now guarding the wrong things.',
    );

    $this->assertSame([], $missingClass, sprintf(
      "%d inline icon(s) carry no `apex-icon` class, so they inherit the "
      . "line box of the text beside them and sit off the baseline:\n  %s",
      count($missingClass),
      implode("\n  ", $missingClass),
    ));

    $this->assertSame([], $sized, sprintf(
      "%d inline icon(s) carry a width/height attribute. A presentation "
      . "attribute beats a CSS rule, so a caller that needs a fixed size "
      . "sets it in its own stylesheet, never on the file:\n  %s",
      count($sized),
      implode("\n  ", $sized),
    ));
  }

  /**
   * Every excluded tag still exists, so the list cannot rot unnoticed.
   *
   * An exclusion whose target was renamed or deleted stops excluding anything.
   */
  public function testEveryExclusionStillMatchesSomething(): void {
    $seen = [];
    foreach ($this->sourceFiles() as $file) {
      $contents = (string) file_get_contents($file);
      preg_match_all('/<svg\b[^>]*>/i', $contents, $matches);
      foreach ($matches[0] as $tag) {
        $reason = $this->reasonToSkip($tag);
        if ($reason !== NULL) {
          $seen[$reason] = TRUE;
        }
      }
    }

    foreach (self::NOT_AN_ICON as $reason) {
      $this->assertArrayHasKey(
        $reason,
        $seen,
        "Nothing in the tree matches the exclusion for \"{$reason}\" any "
        . 'more. Either the tag it named was changed - in which case decide '
        . 'again whether it is an icon - or the needle has drifted.',
      );
    }

    // The attribute-less `<svg>` help-string placeholder is excluded by shape
    // rather than by needle, so it is asserted separately.
    $this->assertSame(
      1,
      $this->countBareTags(),
      'Exactly one attribute-less `<svg>` should exist: the %tag placeholder '
      . 'in apex_off_canvas\' help text. A second one means a real icon was '
      . 'written with no attributes at all.',
    );
  }

  /**
   * Why a tag is not an icon, or NULL when it is one.
   *
   * @param string $tag
   *   The matched opening tag.
   *
   * @return string|null
   *   The reason to skip it, or NULL.
   */
  private function reasonToSkip(string $tag): ?string {
    // An `<svg>` with no attributes at all is never a real icon here - every
    // one of them carries at least a viewBox.
    if (preg_match('/^<svg\s*>$/i', $tag) === 1) {
      return 'an attribute-less placeholder, not markup';
    }

    foreach (self::NOT_AN_ICON as $needle => $reason) {
      // @phpstan-ignore function.alreadyNarrowedType
      if (!is_string($needle)) {
        continue;
      }
      if (str_contains($tag, $needle)) {
        return $reason;
      }
    }

    return NULL;
  }

  /**
   * How many attribute-less `<svg>` tags the tree holds.
   *
   * @return int
   *   The count.
   */
  private function countBareTags(): int {
    $count = 0;
    foreach ($this->sourceFiles() as $file) {
      $contents = (string) file_get_contents($file);
      $count += preg_match_all('/<svg\s*>/i', $contents);
    }

    return $count;
  }

  /**
   * Every shipped file that could hold inline SVG markup.
   *
   * Excludes `tests/`: a fixture is allowed to hold a deliberately malformed
   * icon, and asserting on one would make this test grade its own inputs.
   *
   * @return list<string>
   *   Absolute paths.
   */
  private function sourceFiles(): array {
    $root = dirname(__DIR__, 3);
    $found = [];

    $iterator = self::sourceTreeWalker($root);
    foreach ($iterator as $file) {
      if (!$file instanceof \SplFileInfo || !$file->isFile()) {
        continue;
      }
      $path = $file->getPathname();
      if (str_contains($path, '/tests/') || str_contains($path, '/node_modules/')) {
        continue;
      }
      if (preg_match('/\.(twig|php|js|yml|html)$/', $path) !== 1) {
        continue;
      }
      $found[] = $path;
    }

    return $found;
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
  private function relative(string $file): string {
    return str_replace(dirname(__DIR__, 3) . '/', '', $file);
  }

}
