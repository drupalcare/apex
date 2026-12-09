<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit;

use Drupal\Tests\apex\Unit\Traits\AdminCssRosterTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Every admin stylesheet the suite ships is reachable from a real page.
 *
 * A CSS file only paints if the library carrying it is attached, and Drupal
 * does not complain about a declared library that is never attached: the
 * stylesheet is simply absent. Admin CSS is mostly layout, so a missing file
 * reads as a design choice and nobody reports it.
 *
 * Controls prove the scan is alive:
 * `testEnumerationFindsTheAdminLibraries()` fails if the roster shrinks, and
 * `testInstrumentFindsAKnownAttachment()` runs the finder against a library
 * that is definitely attached.
 *
 * Scope is `modules/apex/**` only. Whether an attached stylesheet's selectors
 * can match is a different claim (for `admin-layout-builder.css` it is
 * `LayoutUiSelectorScopeDriftTest`); layout routes render in `apex_theme` on
 * purpose (`DefaultsSectionStorage.php:170`, `LayoutBuilder.php:189-191`).
 *
 * @see docs/requirements/css.md
 * @see docs/planning/ADMIN-LAYOUT-CHECKUP.md
 */
#[Group('apex')]
final class AdminCssAttachmentDriftTest extends TestCase {

  use AdminCssRosterTrait;

  /**
   * A library that is definitely attached, used as the positive control.
   *
   * `SocialIconsBlock::blockForm()` attaches it. If the finder below cannot
   * see this one, an empty violation list means nothing.
   */
  private const KNOWN_ATTACHED = 'apex_social/admin';

  /**
   * Every admin library the suite declares has at least one attach site.
   */
  public function testEveryAdminLibraryIsAttachedSomewhere(): void {
    $sources = $this->sourceText();
    $orphans = [];

    foreach ($this->adminLibraries() as $library => $declaredAt) {
      if ($this->attachSiteCount($library, $sources) === 0) {
        $orphans[] = $library . '  (declared ' . $declaredAt . ')';
      }
    }

    sort($orphans);

    $this->assertSame([], $orphans, sprintf(
      // cspell:disable-next-line -- "librar(y|ies)", a plural, not a word.
      "%d admin librar(y|ies) are declared and never attached, so the "
      . "stylesheet ships and never paints. Attach it on the admin route "
      . "or form it belongs to, or delete the library and the file. Read "
      . "docs/requirements/css.md \"Admin CSS\".\n  %s",
      count($orphans),
      implode("\n  ", $orphans),
    ));
  }

  /**
   * No admin stylesheet hides inside an APEX cascade layer.
   *
   * Reaching the page and winning the cascade are different claims. Un-layered
   * CSS outranks every cascade layer at any specificity (CSS Cascade L5), Gin
   * and Claro are un-layered, and the `apex.*` ladder is declared by
   * `apex/layers`, which no admin route loads. So an admin rule wrapped in
   * `@layer apex.something` silently loses to the admin theme.
   */
  public function testAdminCssIsNotWrappedInACascadeLayer(): void {
    $bad = [];
    $graded = 0;

    foreach ($this->adminStylesheets() as $file) {
      $graded++;
      $css = $this->stripCssComments((string) file_get_contents($file));
      if (preg_match('/@layer\s/', $css, $m, PREG_OFFSET_CAPTURE) !== 1) {
        continue;
      }
      $line = substr_count(substr($css, 0, (int) $m[0][1]), "\n") + 1;
      $bad[] = $this->relativeToSuite($file) . ':' . $line;
    }

    // Control: "nothing is wrapped" and "nothing was read" are the same
    // empty list.
    $this->assertGreaterThanOrEqual(15, $graded, sprintf(
      'Expected at least 15 admin stylesheets in modules/apex, graded %d. '
      . 'The admin-path rule has stopped recognizing them.',
      $graded,
    ));

    $this->assertSame([], $bad, sprintf(
      "%d admin stylesheet(s) wrap themselves in a cascade layer. The admin "
      . "theme's own CSS is un-layered and therefore beats every layer at "
      . "any specificity, so those rules never apply. Remove the @layer "
      . "wrapper -- admin CSS is un-layered on purpose. See "
      . "docs/requirements/css.md \"Admin CSS\".\n  %s",
      count($bad),
      implode("\n  ", $bad),
    ));
  }

  /**
   * Comment stripping removes prose without eating the rules beside it.
   *
   * Admin files carry a docblock naming `@layer` to explain why they are
   * un-layered; a scan that read comments would fail on that prose.
   */
  public function testCommentStrippingKeepsRealRules(): void {
    $sample = <<<'CSS'
    /* Why this file is not inside @layer apex.components -- prose. */
    [data-module="apex_off_canvas"] {
      margin-block-start: 0.5rem;
    }
    CSS;

    $stripped = $this->stripCssComments($sample);

    $this->assertStringNotContainsString('@layer', $stripped);
    $this->assertStringContainsString('margin-block-start', $stripped);
  }

  /**
   * Every admin stylesheet the suite ships.
   *
   * @return list<string>
   *   Absolute paths.
   */
  private function adminStylesheets(): array {
    return $this->scanSuite(
      fn (string $path): bool
        => str_ends_with($path, '.css') && $this->isAdminPath($path),
    );
  }

  /**
   * The roster is real, so "no orphans" cannot mean "no libraries found".
   */
  public function testEnumerationFindsTheAdminLibraries(): void {
    $libraries = $this->adminLibraries();

    // The floor leaves room for consolidation but not a broken parser.
    $this->assertGreaterThanOrEqual(10, count($libraries), sprintf(
      'Expected at least 10 admin libraries in modules/apex. Found %d, '
      . 'which means the libraries.yml parser or the admin-path rule '
      . 'stopped recognizing them, not that the suite dropped its admin '
      . 'styling.',
      count($libraries),
    ));

    $this->assertArrayHasKey(
      self::KNOWN_ATTACHED,
      $libraries,
      self::KNOWN_ATTACHED . ' is an admin library (its only stylesheet is '
      . 'css/admin/admin-social.css). It is missing from the roster, so the '
      . 'enumeration is wrong.',
    );
  }

  /**
   * The attach-site finder finds a known positive.
   */
  public function testInstrumentFindsAKnownAttachment(): void {
    $this->assertGreaterThan(
      0,
      $this->attachSiteCount(self::KNOWN_ATTACHED, $this->sourceText()),
      self::KNOWN_ATTACHED . ' is attached by SocialIconsBlock::blockForm(). '
      . 'The finder cannot see it, so every "not attached" result this test '
      . 'produces is a fact about the search rather than about the code.',
    );
  }

  /**
   * A near-miss library name is not counted as an attachment.
   *
   * Without this, `apex/admin-settings` would satisfy a search for
   * `apex/admin` and three orphans would read as clean.
   */
  public function testFinderDoesNotMatchALongerLibraryName(): void {
    $haystack = "\$form['#attached']['library'][] = 'apex/admin-settings';";

    $this->assertSame(0, $this->attachSiteCount('apex/admin', $haystack));
    $this->assertSame(
      1,
      $this->attachSiteCount('apex/admin-settings', $haystack),
    );
  }

  /**
   * How many times a library name appears as a whole token.
   *
   * @param string $library
   *   The `extension/name` library identifier.
   * @param string $haystack
   *   The concatenated source text to search.
   *
   * @return int
   *   The number of whole-token occurrences.
   */
  private function attachSiteCount(string $library, string $haystack): int {
    $pattern = '#(?<![\w./-])' . preg_quote($library, '#') . '(?![\w-])#';

    return (int) preg_match_all($pattern, $haystack);
  }

  /**
   * Libraries whose stylesheets are all admin CSS.
   *
   * @return array<string, string>
   *   Library identifier (`extension/name`) keyed to the `file:line` of its
   *   declaration, for a failure message that points at the right place.
   */
  private function adminLibraries(): array {
    $libraries = [];

    foreach ($this->libraryFiles() as $path) {
      $extension = str_replace('.libraries.yml', '', basename($path));
      $moduleDir = dirname($path);
      $current = '';
      $currentLine = 0;
      $css = [];

      $lines = explode("\n", (string) file_get_contents($path));
      $lines[] = 'end-of-file:';
      foreach ($lines as $index => $line) {
        if (preg_match('/^([A-Za-z0-9_.-]+):\s*$/', $line, $m) === 1) {
          $this->collect(
            $libraries,
            $extension,
            $current,
            $css,
            $this->relativeToSuite($path) . ':' . $currentLine,
          );
          $current = $m[1];
          $currentLine = $index + 1;
          $css = [];
          continue;
        }
        if (preg_match('/^\s+([A-Za-z0-9_.\/-]+\.css):/', $line, $m) === 1) {
          $css[] = $moduleDir . '/' . $m[1];
        }
      }
    }

    return $libraries;
  }

  /**
   * Records one library when every stylesheet it carries is admin CSS.
   *
   * @param array<string, string> $libraries
   *   The roster being built, by reference.
   * @param string $extension
   *   The declaring extension's machine name.
   * @param string $name
   *   The library name within that extension.
   * @param list<string> $css
   *   Absolute paths of the stylesheets the library declares.
   * @param string $declaredAt
   *   The `file:line` of the declaration.
   */
  private function collect(
    array &$libraries,
    string $extension,
    string $name,
    array $css,
    string $declaredAt,
  ): void {
    if ($name === '' || $css === []) {
      return;
    }
    foreach ($css as $file) {
      if (!$this->isAdminPath($file)) {
        return;
      }
    }
    $libraries[$extension . '/' . $name] = $declaredAt;
  }

  /**
   * Every `*.libraries.yml` the suite ships.
   *
   * @return list<string>
   *   Absolute paths.
   */
  private function libraryFiles(): array {
    return $this->scanSuite(
      static fn (string $path): bool
        => str_ends_with($path, '.libraries.yml'),
    );
  }

  /**
   * Every file that could attach a library, concatenated.
   *
   * A library is reached three ways and all three are text: `#attached` in
   * PHP, `attach_library()` in Twig, and a `dependencies:` line in another
   * `*.libraries.yml`. A theme `.info.yml` `libraries:` list is the fourth,
   * and `.yml` covers it.
   *
   * @return string
   *   The concatenated contents.
   */
  private function sourceText(): string {
    $extensions = ['.php', '.module', '.theme', '.inc', '.twig', '.yml'];
    $files = $this->scanSuite(
      static function (string $path) use ($extensions): bool {
        foreach ($extensions as $extension) {
          if (str_ends_with($path, $extension)) {
            return TRUE;
          }
        }
        return FALSE;
      },
    );

    $text = '';
    foreach ($files as $file) {
      $text .= file_get_contents($file) . "\n";
    }

    return $text;
  }

}
