<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit;

use Drupal\Tests\apex\Traits\MonorepoRootTrait;
use Drupal\Tests\apex\Traits\SourceTreeWalkerTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Pins WHICH sub-modules emit `--apex-*` custom-property names from PHP.
 *
 * `docs/architecture/SOURCE-OF-TRUTH.md` has a row for the name of a custom
 * property a module emits: the identifier connecting a PHP writer to a CSS
 * reader, distinct from the design-token row and the `--r-*` row. A
 * hand-maintained roster has no alarm, so the roster is derived here from the
 * code and compared to the written list.
 *
 * "Emits" means a quoted `--apex-…` string literal in shipped PHP, outside
 * comments, that is not an argument to a translation call (a docblock
 * explaining the contract is not participation, and `apex_a11y` only names a
 * token in a `t()` help placeholder).
 *
 * The parent `apex` module is deliberately not covered: its 21 names from
 * `FluidScaleCalculator` and `ApexTokenHooks` are design tokens, which the
 * registry row distinguishes.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex')]
final class CssVariableEmitterRosterDriftTest extends TestCase {

  use MonorepoRootTrait;
  use SourceTreeWalkerTrait;

  /**
   * Matches a property name written into CSS from PHP, in either shape.
   */
  private const EMISSION_PATTERN =
    '/\'[^\']*--apex-[a-z0-9-]+\s*[:;\']|"[^"]*--apex-[a-z0-9-]+\s*[:;"]/';

  /**
   * The sub-modules that emit `--apex-*` names from PHP.
   *
   * Some write the name into a declaration string rather than keeping it
   * bare; the scan recognizes both shapes.
   *
   * @var list<string>
   */
  private const EMITTING_MODULES = [
    'apex_animation',
    'apex_back_to_top',
    'apex_font',
    'apex_form',
    'apex_layout_builder',
    'apex_menu',
    'apex_menu_icon',
    'apex_off_canvas',
    'apex_patterns',
    'apex_performance',
    'apex_preloader',
    'apex_schemes',
    'apex_style',
    'apex_table',
    'apex_typography',
    'apex_width',
  ];

  /**
   * The measured roster equals the written one.
   */
  public function testTheEmittingRosterMatchesTheRegistry(): void {
    $measured = $this->scanForEmitters();

    self::assertNotEmpty($measured, 'The scan found no emitters at all.');

    $expected = self::EMITTING_MODULES;
    sort($expected);
    self::assertSame($expected, $measured, sprintf(
      'The set of modules emitting --apex-* names from PHP has changed. '
      . 'Newly emitting: %s. No longer emitting: %s. Update '
      . 'docs/architecture/SOURCE-OF-TRUTH.md and this roster together — a '
      . 'module that emits needs its own CssVariableContractDriftTest.',
      implode(', ', array_diff($measured, $expected)) ?: 'none',
      implode(', ', array_diff($expected, $measured)) ?: 'none',
    ));
  }

  /**
   * The scanner tells a real emission from prose — the control.
   *
   * Deliberately not expressed as "module X is in the roster": a control drawn
   * from the set under test cannot fail independently of it and blames the
   * scanner when a module changed. These cases exercise the discrimination on
   * input this test owns.
   */
  public function testTheScannerSeparatesAnEmissionFromProse(): void {
    // Shape A — the bare name as a map key or value.
    self::assertTrue(
      $this->fileEmits("\$map = ['--apex-table-bg-odd' => \$color];"),
      'A quoted name assigned in code was not recognized as an emission.',
    );
    // Shape B — the name written straight into a declaration; a scanner that
    // only knows shape A returns a confident, wrong, non-empty roster.
    self::assertTrue(
      $this->fileEmits("\$vars[] = '--apex-preloader-bg:' . \$bgVar;"),
      'A name written into a declaration string was not recognized. That is '
      . 'how the roster came back as 7 when it is 14.',
    );
    self::assertTrue(
      $this->fileEmits(
        "\$css = '.x{--apex-site-width:' . \$w . ';max-width:none}';",
      ),
      'A name inside an inline CSS block was not recognized.',
    );
    self::assertFalse(
      $this->fileEmits(
        "\$this->t('Bumps %variable.', ['%variable' => '--apex-focus-ring-width']);",
      ),
      'A name inside a t() placeholder was counted as an emission. That is '
      . 'the error that put apex_a11y on the registry row.',
    );
    self::assertFalse(
      $this->fileEmits("/* Writes '--apex-menu-font-size' at render time. */"),
      'A name inside a comment was counted as an emission.',
    );
  }

  /**
   * Sub-module machine names that emit an `--apex-*` name from shipped PHP.
   *
   * @return list<string>
   *   Sorted module machine names.
   */
  private function scanForEmitters(): array {
    $base = $this->repositoryRoot() . '/modules/apex/modules';
    self::assertDirectoryExists($base);

    $found = [];
    foreach ((array) scandir($base) as $module) {
      if (!is_string($module) || str_starts_with($module, '.')) {
        continue;
      }
      if (is_dir($base . '/' . $module)
        && $this->moduleEmits($base . '/' . $module)) {
        $found[] = $module;
      }
    }
    sort($found);

    return $found;
  }

  /**
   * Whether one module directory contains an emission.
   *
   * @param string $dir
   *   Absolute path to the module directory.
   *
   * @return bool
   *   TRUE when shipped PHP quotes an `--apex-*` name outside prose.
   */
  private function moduleEmits(string $dir): bool {
    $iterator = self::sourceTreeWalker($dir);

    foreach ($iterator as $file) {
      if (!$file instanceof \SplFileInfo) {
        continue;
      }
      $path = $file->getPathname();
      // Tests restate names freely; they are not the shipped writer.
      if (str_contains($path, '/tests/')) {
        continue;
      }
      if (!in_array($file->getExtension(), ['php', 'module', 'install'], TRUE)) {
        continue;
      }
      if ($this->fileEmits((string) file_get_contents($path))) {
        return TRUE;
      }
    }

    return FALSE;
  }

  /**
   * Whether one file's shipped code quotes an `--apex-*` name.
   *
   * @param string $source
   *   The PHP source.
   *
   * @return bool
   *   TRUE when a non-prose emission is present.
   */
  private function fileEmits(string $source): bool {
    $code = (string) preg_replace('!/\*.*?\*/!s', '', $source);
    $code = (string) preg_replace('!^\s*//.*$!m', '', $code);

    foreach (explode("\n", $code) as $line) {
      // Two shapes: the bare name in a map (`'--apex-table-bg-odd' =>
      // $color`), or written into a declaration (`'--apex-preloader-bg:' .
      // $value`). The name may be a whole quoted string or sit inside a
      // longer one, followed by a colon, a semicolon, or the closing quote.
      if (preg_match(self::EMISSION_PATTERN, $line) !== 1) {
        continue;
      }
      // A name handed to a translation call, or sitting in a placeholder
      // map, is documentation shown to an admin — not a property written
      // into CSS.
      if (preg_match('/\bt\(|\'%|\'@/', $line) === 1) {
        continue;
      }
      return TRUE;
    }

    return FALSE;
  }

  /**
   * Absolute path to the repository root.
   *
   * Resolved by MonorepoRootTrait rather than by counting `dirname()` levels
   * (see CssVariableContractTrait); outside the monorepo the test skips.
   *
   * @return string
   *   The repository root.
   */
  private function repositoryRoot(): string {
    return self::requireMonorepoRoot();
  }

}
