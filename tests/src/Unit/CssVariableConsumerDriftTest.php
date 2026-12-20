<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit;

use Drupal\Tests\apex\Traits\MonorepoRootTrait;
use Drupal\Tests\apex\Traits\SourceTreeWalkerTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Every custom property a stylesheet READS must be one something DECLARES.
 *
 * `SOURCE-OF-TRUTH.md` states the rule: every emitted name is read somewhere,
 * and every name read is either emitted or declared. The first clause is
 * guarded per module and by `CssVariableEmitterRosterDriftTest`; this guards
 * the second across the trees. Stylelint cannot: `custom-property-pattern` is
 * null and an unmatched `var()` is not a CSS error.
 *
 * A `var(--x)` with no fallback, where `--x` is never declared, is invalid at
 * computed-value time (CSS Variables L1 section 3.2): the declaration becomes
 * `unset` rather than the initial value, so a font-size silently takes its
 * parent's and a radius silently becomes none.
 *
 * Exemption classes:
 * 1. Vendored assets (Font Awesome, Material Symbols).
 * 2. Foreign namespaces: `--gin-*`, `--ck*`, `--claro*`, `--drupal*`, and
 *    `--pb-*`, which Paragraphs Bundles owns and declares in its own base
 *    stylesheet (CLAUDE.md rule 31); apex_patterns depends on that module, so
 *    the declaration is loaded with it. Never renamed here.
 * 3. Self-guarded consumers: a selector such as
 *    `[style*="--apex-menu-badge-bg"]` cannot apply unless the inline style
 *    declares the property.
 * 4. Emitted from PHP, never declared in CSS (pinned by the roster test).
 *
 * Named exemptions:
 * - `--apex-region-border`, appended unconditionally at `RegionStyle.php:211`
 *   with its own nested fallback.
 * - The Claro admin-theme variables read by `patterns-insert.css`, which
 *   styles the admin-only insert form; core's Claro declares them
 *   (`core/themes/claro/css/base/variables.css`).
 *
 * The 12 `--apex-h1..h6-{font-size,line-height}` vars used to be a fifth
 * class, built in PHP by concatenation and matched here by suffix. Since the
 * headings brief (Amendment 1) apex_theme DECLARES them, in
 * apex-typography-base.css, and no PHP builds them;
 * testTheHeadingVariablesAreDeclaredNotConcatenated() pins that inversion.
 *
 * @see \Drupal\Tests\apex\Unit\CssVariableEmitterRosterDriftTest
 * @see \Drupal\Tests\apex\Traits\CssVariableContractTrait
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex')]
final class CssVariableConsumerDriftTest extends TestCase {

  use MonorepoRootTrait;
  use SourceTreeWalkerTrait;

  /**
   * Trees whose stylesheets are ours to keep honest.
   *
   * @var list<string>
   */
  private const TREES = ['modules/apex', 'modules/apex_builder', 'themes'];

  /**
   * Third-party stylesheet basenames: their property names are not ours.
   *
   * @var list<string>
   */
  private const VENDORED = ['font-awesome', 'material-symbols'];

  /**
   * Namespaces core and contrib own. We read these and never declare them.
   */
  private const FOREIGN_PATTERN = '/^--(gin|ck|claro|drupal|fa|_fa|pb-)/';

  /**
   * Named exemptions, each mapped to the reason it is exempt.
   *
   * The reason is not decoration: `testEveryNamedExemptionStillApplies()`
   * fails when one stops being true, so an exemption cannot outlive its cause.
   *
   * @var array<string, string>
   */
  private const EXEMPT = [
    '--apex-region-border' => 'RegionStyle.php:211 appends it '
      . 'unconditionally, and its value carries a nested var() fallback.',
    '--base-border-radius' => 'Claro admin variable read by patterns-insert.css, declared by core Claro (variables.css).',
    '--color-absolutezero' => 'Claro admin variable read by patterns-insert.css, declared by core Claro (variables.css).',
    '--color-focus' => 'Claro admin variable read by patterns-insert.css, declared by core Claro (variables.css).',
    '--color-gray-050' => 'Claro admin variable read by patterns-insert.css, declared by core Claro (variables.css).',
    '--color-gray-200' => 'Claro admin variable read by patterns-insert.css, declared by core Claro (variables.css).',
    '--color-gray-300' => 'Claro admin variable read by patterns-insert.css, declared by core Claro (variables.css).',
    '--color-gray-800' => 'Claro admin variable read by patterns-insert.css, declared by core Claro (variables.css).',
    '--color-text' => 'Claro admin variable read by patterns-insert.css, declared by core Claro (variables.css).',
    '--color-white' => 'Claro admin variable read by patterns-insert.css, declared by core Claro (variables.css).',
    '--font-size-s' => 'Claro admin variable read by patterns-insert.css, declared by core Claro (variables.css).',
    '--font-size-xs' => 'Claro admin variable read by patterns-insert.css, declared by core Claro (variables.css).',
    '--font-size-xxs' => 'Claro admin variable read by patterns-insert.css, declared by core Claro (variables.css).',
    '--space-m' => 'Claro admin variable read by patterns-insert.css, declared by core Claro (variables.css).',
    '--space-s' => 'Claro admin variable read by patterns-insert.css, declared by core Claro (variables.css).',
    '--space-xs' => 'Claro admin variable read by patterns-insert.css, declared by core Claro (variables.css).',
  ];

  /**
   * A property known to be declared — the positive control.
   */
  private const KNOWN_DECLARED = '--apex-text-xs';

  /**
   * A property known to be consumed bare — the second positive control.
   */
  private const KNOWN_CONSUMED = '--r-border';

  /**
   * No stylesheet reads a custom property nothing declares or emits.
   */
  public function testEveryConsumedPropertyHasAnOwner(): void {
    $declared = $this->declaredInCss();
    $emitted = $this->emittedFromCode();
    $guarded = $this->selfGuarded();
    $consumed = $this->consumedBare();

    // Controls first: a scanner that read nothing would satisfy the
    // negative assertion below.
    self::assertGreaterThan(
      400,
      count($declared),
      'The declaration scan found almost nothing, so the assertion below '
      . 'compares against an empty set and cannot fail.',
    );
    self::assertGreaterThan(
      200,
      count($consumed),
      'The consumption scan found almost nothing, so this test is green '
      . 'because it measured nothing.',
    );
    self::assertArrayHasKey(
      self::KNOWN_DECLARED,
      $declared,
      self::KNOWN_DECLARED . ' is declared in apex-tokens.css; a scan that '
      . 'cannot see it is broken.',
    );
    self::assertArrayHasKey(
      self::KNOWN_CONSUMED,
      $consumed,
      self::KNOWN_CONSUMED . ' is read bare in many files; a scan that cannot '
      . 'see it is broken.',
    );

    $unowned = [];
    foreach ($consumed as $property => $sites) {
      if ($this->hasOwner($property, $declared, $emitted, $guarded)) {
        continue;
      }
      $unowned[$property] = $sites[0];
    }

    self::assertSame([], $unowned, sprintf(
      "These properties are read with no fallback and nothing declares or "
      . "emits them, so each computes to `unset` at paint time:\n%s",
      implode("\n", array_map(
        static fn (string $p, string $site): string => "  {$p}  ({$site})",
        array_keys($unowned),
        array_values($unowned),
      )),
    ));
  }

  /**
   * The scan catches a planted violation — the negative control.
   *
   * A scan that classified everything as owned would pass the test above.
   */
  public function testThePlantedViolationIsCaught(): void {
    $declared = $this->declaredInCss();
    $emitted = $this->emittedFromCode();
    $guarded = $this->selfGuarded();

    $invented = '--apex-token-that-nothing-declares';
    self::assertFalse(
      $this->hasOwner($invented, $declared, $emitted, $guarded),
      'An invented property was reported as owned, so the test above cannot '
      . 'fail and is worthless.',
    );
    self::assertTrue(
      $this->hasOwner(self::KNOWN_DECLARED, $declared, $emitted, $guarded),
      'A genuinely declared property was reported as unowned, so the test '
      . 'above would fail for the wrong reason.',
    );
  }

  /**
   * The heading variables are declared in CSS, not concatenated in PHP.
   *
   * INVERTED (headings brief, Amendment 1): this test used to rely on the
   * suffix match for `'--apex-' . $heading . '-font-size'`. Now each of the
   * 12 must be declared by apex_theme's stylesheet, and no code may build
   * them by concatenation again (a second owner of the heading map).
   */
  public function testTheHeadingVariablesAreDeclaredNotConcatenated(): void {
    $declared = $this->declaredInCss();
    $emitted = $this->emittedFromCode();

    foreach (['h1', 'h2', 'h3', 'h4', 'h5', 'h6'] as $heading) {
      foreach (['-font-size', '-line-height'] as $suffix) {
        $property = '--apex-' . $heading . $suffix;
        self::assertContains('apex-typography-base.css', $declared[$property] ?? [], $property);
        self::assertArrayNotHasKey($property, $emitted, $property . ' is written by code again.');
      }
    }
    self::assertArrayNotHasKey('suffix:-font-size', $emitted);
    self::assertArrayNotHasKey('suffix:-line-height', $emitted);
  }

  /**
   * Every named exemption still describes something true.
   *
   * An exemption whose cause has gone is a hole with a comment over it.
   */
  public function testEveryNamedExemptionStillApplies(): void {
    $consumed = $this->consumedBare();

    foreach (self::EXEMPT as $property => $reason) {
      self::assertArrayHasKey($property, $consumed, sprintf(
        '%s is exempt "%s", but nothing reads it any more. Remove the '
        . 'exemption rather than leaving it to cover a future defect.',
        $property,
        $reason,
      ));
    }
  }

  /**
   * Whether a property has any legitimate owner.
   *
   * @param string $property
   *   The property name.
   * @param array<string, list<string>> $declared
   *   Properties declared in CSS.
   * @param array<string, true> $emitted
   *   Properties emitted from PHP, Twig or JS.
   * @param array<string, true> $guarded
   *   Properties whose consumers are selector-guarded.
   *
   * @return bool
   *   TRUE when something declares, emits or guards it.
   */
  private function hasOwner(
    string $property,
    array $declared,
    array $emitted,
    array $guarded,
  ): bool {
    if (isset($declared[$property])) {
      return TRUE;
    }
    if (isset($emitted[$property]) || isset($guarded[$property])) {
      return TRUE;
    }
    if (isset(self::EXEMPT[$property])) {
      return TRUE;
    }
    if (preg_match(self::FOREIGN_PATTERN, $property) === 1) {
      return TRUE;
    }

    // Concatenated emissions (`'--apex-' . $heading . '-font-size'`) are
    // matched by suffix.
    foreach ($emitted as $name => $unused) {
      if (str_starts_with($name, 'suffix:')
        && str_ends_with($property, substr($name, 7))
      ) {
        return TRUE;
      }
    }

    return FALSE;
  }

  /**
   * Custom properties assigned in our own stylesheets.
   *
   * A `var()` fallback is deliberately not a declaration: it is a second copy
   * of a default.
   *
   * @return array<string, list<string>>
   *   Property name => the files declaring it.
   */
  private function declaredInCss(): array {
    $found = [];
    foreach ($this->stylesheets() as $path => $css) {
      preg_match_all('/(?:^|[;{])\s*(--[a-z0-9-]+)\s*:/m', $css, $matches);
      foreach ($matches[1] as $property) {
        $found[$property][] = basename($path);
      }
    }

    return $found;
  }

  /**
   * Custom properties read via `var()` with NO fallback.
   *
   * A consumer that supplies a fallback cannot compute to `unset`, so it is
   * not this test's business.
   *
   * @return array<string, list<string>>
   *   Property name => `file:line` of each bare read.
   */
  private function consumedBare(): array {
    $found = [];
    foreach ($this->stylesheets() as $path => $css) {
      $lines = explode("\n", $css);
      foreach ($lines as $number => $line) {
        preg_match_all('/var\(\s*(--[a-z0-9-]+)\s*\)/', $line, $matches);
        foreach ($matches[1] as $property) {
          $found[$property][] = basename($path) . ':' . ($number + 1);
        }
      }
    }

    return $found;
  }

  /**
   * Properties whose CSS consumers are guarded by a `[style*=]` selector.
   *
   * @return array<string, true>
   *   Property names.
   */
  private function selfGuarded(): array {
    $found = [];
    foreach ($this->stylesheets() as $css) {
      preg_match_all('/style\*=["\']?(--[a-z0-9-]+)/', $css, $matches);
      foreach ($matches[1] as $property) {
        $found[$property] = TRUE;
      }
    }

    return $found;
  }

  /**
   * Properties written into CSS from PHP, Twig or JS.
   *
   * Two shapes: a quoted literal (`'--apex-preloader-bg:'`) and a name built
   * by concatenation (`'--apex-' . $heading . '-font-size'`), recorded as
   * `suffix:<tail>` so a consumer can be matched on its ending.
   *
   * @return array<string, true>
   *   Property names, plus `suffix:` entries for concatenated emissions.
   */
  private function emittedFromCode(): array {
    $found = [];
    foreach (self::TREES as $tree) {
      $base = $this->repositoryRoot() . '/' . $tree;
      if (!is_dir($base)) {
        continue;
      }
      $iterator = self::sourceTreeWalker($base);
      foreach ($iterator as $file) {
        if (!$file instanceof \SplFileInfo) {
          continue;
        }
        $path = $file->getPathname();
        if (str_contains($path, '/tests/')
          || str_contains($path, '/node_modules/')
        ) {
          continue;
        }
        if (!in_array($file->getExtension(), ['php', 'twig', 'js', 'module'], TRUE)) {
          continue;
        }
        $code = (string) file_get_contents($path);
        // Strip comments: a docblock naming a property does not emit it.
        $code = (string) preg_replace('!/\*.*?\*/!s', '', $code);
        $code = (string) preg_replace('!^\s*//.*$!m', '', $code);
        $code = (string) preg_replace('!^\s*\*.*$!m', '', $code);

        // A name opens a quoted literal, or follows a `;` inside an inline
        // style string (`'--apex-a: 1; --apex-b: 2'`).
        preg_match_all('/(?:["\']|;\s*)(--[a-z0-9-]+)\s*:/', $code, $literal);
        foreach ($literal[1] as $property) {
          $found[$property] = TRUE;
        }
        preg_match_all(
          "/'--[a-z-]+'\s*\.\s*\\\$\w+\s*\.\s*'(-[a-z-]+)'/",
          $code,
          $concat,
        );
        foreach ($concat[1] as $suffix) {
          $found['suffix:' . $suffix] = TRUE;
        }
      }
    }

    return $found;
  }

  /**
   * Our own stylesheets, vendored third-party files excluded.
   *
   * @return array<string, string>
   *   Absolute path => CSS text with comments stripped.
   */
  private function stylesheets(): array {
    static $cache = NULL;
    if (is_array($cache)) {
      return $cache;
    }

    // Resolved before the cache is touched: outside the monorepo this skips,
    // and an empty cache left behind would let the next test read nothing.
    $root = $this->repositoryRoot();
    $cache = [];
    foreach (self::TREES as $tree) {
      $base = $root . '/' . $tree;
      if (!is_dir($base)) {
        continue;
      }
      $iterator = self::sourceTreeWalker($base);
      foreach ($iterator as $file) {
        if (!$file instanceof \SplFileInfo
          || $file->getExtension() !== 'css'
        ) {
          continue;
        }
        $path = $file->getPathname();
        if (str_contains($path, '/node_modules/')) {
          continue;
        }
        foreach (self::VENDORED as $vendor) {
          if (str_contains($file->getFilename(), $vendor)) {
            continue 2;
          }
        }
        // Comments are stripped: a comment quoting a property is prose.
        $cache[$path] = (string) preg_replace(
          '!/\*.*?\*/!s',
          '',
          (string) file_get_contents($path),
        );
      }
    }

    return $cache;
  }

  /**
   * The repository root, derived from this file's own location.
   *
   * @return string
   *   Absolute path.
   */
  private function repositoryRoot(): string {
    return self::requireMonorepoRoot();
  }

}
