<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit;

use Drupal\Tests\apex\Traits\SourceTreeWalkerTrait;
use Drupal\Tests\apex\Unit\Traits\AdminCssRosterTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Every stylesheet that can act on them carries all four required queries.
 *
 * `MediaFeatureValueDriftTest` pins the value of each query; this pins their
 * presence. Every CSS file must include `prefers-reduced-motion`,
 * `prefers-contrast: more`, `forced-colors: active` and `print`.
 *
 * apex_patterns is graded per family, not per file: a family's root
 * stylesheet plus its per-variant and later-tier files must carry the four
 * between them, because the root loads whenever any of its files does
 * (see patternFamily()).
 *
 * Exemptions are derived, not listed: a file is exempt when it has no
 * declaration any of the four queries could act on.
 *
 * - `css/base/apex-layers.css` and the small placeholders: no declarations.
 * - `css/admin/apex-admin-tokens.css`: custom properties only; the query
 *   belongs on whatever consumes them.
 * - `css/base/apex-region-properties.css`: `@property` descriptors only.
 *
 * One exemption cannot be derived and is named with its reason:
 * `apex_a11y/css/apex-a11y-aaa.css` declares two sizes and one width (nothing
 * animates or sets a color) and contrast is answered by
 * `.apex-contrast--more` in component CSS. The test requires that file to
 * still carry the reasoning, so deleting it breaks the build.
 *
 * `assets/` is excluded: it is generated or vendored per-item output governed
 * centrally (the gradients' reduced-motion guard lives once in
 * `assets/css/text-animation-base.css`; per-font files only declare fonts;
 * Font Awesome is byte-pinned by `BundledFontLicenceDriftTest`). Admin CSS
 * under `assets/` is still graded, via the roster's path rule, kept there by
 * `testAdminCssIsNeverExcludedByTheAssetsRule()`. Known limit: authored
 * front-end stylesheets under `assets/` (apex_animation, apex_performance)
 * go ungraded, because no generated-file marker exists to separate them.
 */
#[Group('apex')]
final class RequiredMediaQueryPresenceTest extends TestCase {

  use AdminCssRosterTrait;
  use SourceTreeWalkerTrait;

  /**
   * The four PATCH 002 requires, as they appear in source.
   *
   * Matched as substrings of comment-stripped CSS rather than parsed. The
   * VALUE each one carries is a different test's job -- see
   * `MediaFeatureValueDriftTest`, which is why `prefers-contrast` appears here
   * without `: more`.
   */
  private const REQUIRED = [
    'prefers-reduced-motion',
    'prefers-contrast',
    'forced-colors',
    '@media print',
  ];

  /**
   * Descriptors that appear inside `@property` and are not real declarations.
   */
  private const AT_PROPERTY_DESCRIPTORS = [
    'syntax',
    'inherits',
    'initial-value',
  ];

  /**
   * The one file exempt despite having declarations, keyed to its reason.
   *
   * The value is a phrase that must still be present in the file, so
   * deleting the reasoning fails the test instead of leaving the exemption.
   */
  private const EXEMPT_WITH_REASON = [
    'apex_a11y/css/apex-a11y-aaa.css'
      => 'WHY THIS FILE CARRIES NONE OF THE FOUR REQUIRED MEDIA QUERIES',
  ];

  /**
   * Every stylesheet with something to style carries all four queries.
   */
  public function testRequiredQueriesArePresent(): void {
    $missing = [];
    $required = 0;
    $exempt = 0;

    $families = [];
    foreach ($this->styleSheets() as $file) {
      $relative = $this->relative($file);
      $css = $this->stripComments((string) file_get_contents($file));

      $family = $this->patternFamily($relative);
      if ($family !== NULL) {
        $families[$family] = ($families[$family] ?? '') . "\n" . $css;
        continue;
      }
      if ($this->namedExemption($relative) !== NULL) {
        $exempt++;
        continue;
      }
      if (!$this->hasActionableDeclaration($css)) {
        $exempt++;
        continue;
      }

      $required++;
      $absent = array_values(array_filter(
        self::REQUIRED,
        static fn (string $needle): bool => !str_contains($css, $needle),
      ));
      if ($absent !== []) {
        $missing[] = $relative . ' -> missing ' . implode(', ', $absent);
      }
    }

    // A pattern family is graded as one unit: its root stylesheet plus every
    // per-variant and later-tier file split from it.
    foreach ($families as $family => $familyCss) {
      if (!$this->hasActionableDeclaration($familyCss)) {
        $exempt++;
        continue;
      }
      $required++;
      $absent = array_values(array_filter(
        self::REQUIRED,
        static fn (string $needle): bool => !str_contains($familyCss, $needle),
      ));
      if ($absent !== []) {
        $missing[] = 'apex_patterns family ' . $family . ' -> missing ' . implode(', ', $absent);
      }
    }

    // Two controls in opposite directions: a scan that read nothing, and an
    // exemption rule that swallowed the whole tree, would both pass.
    $this->assertGreaterThanOrEqual(
      120,
      $required,
      sprintf(
        'Only %d stylesheet(s) were graded as requiring the four queries, out '
        . 'of roughly 139. Either this scan is looking in the wrong place or '
        . 'the exemption rule has widened to swallow real files -- both of '
        . 'which make a pass here meaningless.',
        $required,
      ),
    );
    $this->assertGreaterThanOrEqual(
      5,
      $exempt,
      sprintf(
        'Only %d file(s) were exempted, and 8 are known to qualify. The '
        . 'exemption rule has stopped matching, so files with nothing to '
        . 'style are about to be failed for lacking a query that could not '
        . 'act on them.',
        $exempt,
      ),
    );

    $this->assertSame([], $missing, sprintf(
      "%d stylesheet(s) omit a media query PATCH 002 requires of every CSS "
      . "file that has something to style. If one of these genuinely needs "
      . "none, say so in its docblock and add it to EXEMPT_WITH_REASON -- an "
      . "exemption with no stated reason is the thing this test exists to "
      . "prevent.\n  %s",
      count($missing),
      implode("\n  ", $missing),
    ));
  }

  /**
   * The named exemption still carries the reasoning it was granted for.
   *
   * An exemption whose justification has been deleted cannot be reviewed.
   */
  public function testNamedExemptionsStillStateTheirReason(): void {
    foreach (self::EXEMPT_WITH_REASON as $suffix => $phrase) {
      $matches = array_values(array_filter(
        $this->styleSheets(),
        static fn (string $f): bool => str_ends_with($f, $suffix),
      ));

      $this->assertCount(1, $matches, sprintf(
        'Expected exactly one file ending "%s". An exemption whose target has '
        . 'moved or been deleted stops exempting anything and starts reading '
        . 'as a rule nobody broke.',
        $suffix,
      ));

      $this->assertStringContainsString(
        $phrase,
        (string) file_get_contents($matches[0]),
        sprintf(
          '%s is exempt from PATCH 002\'s four media queries, and the docblock '
          . 'that justified it no longer says "%s". Restore the reasoning, or '
          . 'drop the exemption and add the queries -- a stated reason is a '
          . 'witness, and this one is the only thing standing between an '
          . 'exemption and a hole.',
          $suffix,
          $phrase,
        ),
      );
    }
  }

  /**
   * Every admin stylesheet is graded, wherever in the tree it lives.
   *
   * A count floor cannot catch one missing file, so this names the
   * population. The admin roster is `AdminCssRosterTrait`'s to define, shared
   * with `AdminDarkSignalDriftTest` and `AdminCssAttachmentDriftTest`.
   */
  public function testAdminCssIsNeverExcludedByTheAssetsRule(): void {
    $graded = $this->styleSheets();
    $ungraded = [];
    $admin = 0;

    foreach ($this->cssSourceFiles() as $file) {
      if (!$this->isAdminPath($file)) {
        continue;
      }
      $admin++;
      if (!in_array($file, $graded, TRUE)) {
        $ungraded[] = $this->relativeToSuite($file);
      }
    }

    // Control: a scan that found no admin files would also report none
    // ungraded. The floor leaves room for real removals.
    $this->assertGreaterThanOrEqual(
      15,
      $admin,
      sprintf(
        'Only %d admin-path stylesheet(s) were found in modules/apex. The '
        . 'roster predicate has stopped recognizing admin CSS, which makes a '
        . 'pass here a statement about the scan rather than about the tree.',
        $admin,
      ),
    );

    $this->assertSame([], $ungraded, sprintf(
      "%d admin stylesheet(s) are outside this test's scope. Admin CSS is "
      . "graded wherever it lives: an exclusion written for generated or "
      . "vendored output must not swallow a hand-authored admin file that "
      . "happens to sit in the same directory. This is how "
      . "apex_font/assets/css/admin/apex-font-preview.css went ungraded "
      . "while three other pins were reading it.\n  %s",
      count($ungraded),
      implode("\n  ", $ungraded),
    ));
  }

  /**
   * Whether the CSS declares anything the four queries could act on.
   *
   * @param string $css
   *   Comment-stripped stylesheet contents.
   *
   * @return bool
   *   TRUE when at least one declaration is neither a custom property nor an
   *   `@property` descriptor.
   */
  private function hasActionableDeclaration(string $css): bool {
    // Digits included so `--apex-admin-radius-2xl` is read whole.
    preg_match_all('/([a-zA-Z0-9-]+)\s*:/', $css, $matches);

    foreach ($matches[1] as $property) {
      if (str_starts_with($property, '--')) {
        continue;
      }
      if (in_array($property, self::AT_PROPERTY_DESCRIPTORS, TRUE)) {
        continue;
      }

      return TRUE;
    }

    return FALSE;
  }

  /**
   * The reason a path is exempt by name, or NULL.
   *
   * @param string $relative
   *   The path relative to the suite root.
   *
   * @return string|null
   *   The required reason phrase, or NULL when not named.
   */
  private function namedExemption(string $relative): ?string {
    foreach (self::EXEMPT_WITH_REASON as $suffix => $phrase) {
      if (str_ends_with($relative, $suffix)) {
        return $phrase;
      }
    }

    return NULL;
  }

  /**
   * CSS with its comments removed, so prose is never graded as a rule.
   *
   * Required: `apex-a11y-aaa.css`'s docblock names all four queries to
   * explain why the file carries none.
   *
   * @param string $css
   *   The file contents.
   *
   * @return string
   *   The same string with comments replaced by newline-preserving whitespace.
   */
  private function stripComments(string $css): string {
    return (string) preg_replace_callback(
      '#/\*.*?\*/#s',
      static fn (array $m): string
        => str_repeat("\n", substr_count($m[0], "\n")),
      $css,
    );
  }

  /**
   * Every stylesheet this suite authored.
   *
   * Excludes `tests/`, `node_modules/`, and `assets/` -- see the class
   * docblock for why vendored files are out of scope rather than exempt.
   *
   * @return list<string>
   *   Absolute paths.
   */
  private function styleSheets(): array {
    $root = dirname(__DIR__, 3);
    $found = [];

    $iterator = self::sourceTreeWalker($root);
    foreach ($iterator as $file) {
      if (!$file instanceof \SplFileInfo || !$file->isFile()) {
        continue;
      }
      $path = $file->getPathname();
      if (str_contains($path, '/tests/')
        || str_contains($path, '/node_modules/')) {
        continue;
      }
      // `assets/` is generated or vendored output, except admin CSS, which
      // the roster's path rule owns.
      if (str_contains($path, '/assets/') && !$this->isAdminPath($path)) {
        continue;
      }
      if (str_ends_with($path, '.css')) {
        $found[] = $path;
      }
    }

    return $found;
  }

  /**
   * The apex_patterns family a split stylesheet belongs to, or NULL.
   *
   * The apex_patterns module ships one root stylesheet per family
   * (`css/pb-sl-<family>.css`) and splits the rest into per-variant files
   * (`css/patterns/pb-sl-<family>/...`) and later-tier files
   * (`css/pb-sl-<family>.tN.css`). Every generated library of a family
   * depends on its root (PatternLibraryHooks::libraryInfoBuild()), so the
   * root's queries are on the page whenever a fragment is. The four queries
   * are therefore required of the family as a whole, never of each fragment:
   * a fragment that only sets type or spacing has nothing of its own a query
   * could act on, and padding it with one would pass this test without
   * serving anyone.
   *
   * @param string $relative
   *   The path relative to the suite root.
   *
   * @return string|null
   *   The family's root class, such as `pb-sl-cards`, or NULL.
   */
  private function patternFamily(string $relative): ?string {
    $pattern = '#(?:^|/)apex_patterns/css/(?:patterns/(pb-sl-[a-z0-9-]+)/[^/]+|(pb-sl-[a-z0-9-]+)(?:\.t\d+)?)\.css$#';
    if (preg_match($pattern, $relative, $m) !== 1) {
      return NULL;
    }
    return $m[1] !== '' ? $m[1] : $m[2];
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
