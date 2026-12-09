<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_a11y\Unit;

use Drupal\Tests\apex\Traits\CssVariableContractTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Pins that the WCAG AAA bundle can actually WIN the cascade.
 *
 * `apex_theme` owns `--apex-focus-ring-width` and
 * `--apex-interactive-min-size` (`css/base/apex-variables.css`,
 * `@layer apex.tokens`). The `apex_a11y/aaa` bundle overrides the ring width
 * and reads the tap-target size, which only works if its layer outranks every
 * other declaration of that property, per the ladder in
 * `modules/apex/css/base/apex-layers.css`.
 *
 * A layer comparison never reaches specificity, so an override in an earlier
 * layer loses silently while the stylesheet still loads; the module's other
 * AAA tests only assert that presence. Un-layered CSS beats every layer, so
 * this test collects every declaration of the property in both trees and
 * requires the bundle's to outrank all of them.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_a11y')]
final class AaaCascadeLayerDriftTest extends TestCase {

  use CssVariableContractTrait;

  /**
   * The stylesheet that carries the opt-in AAA overrides.
   */
  private const AAA_CSS =
    'modules/apex/modules/apex_a11y/css/apex-a11y-aaa.css';

  /**
   * The file that declares the cascade ladder, and so the ranking.
   */
  private const LADDER_CSS = 'modules/apex/css/base/apex-layers.css';

  /**
   * Every tree whose stylesheets can declare a property the bundle overrides.
   *
   * Both, deliberately: the theme owns the token, and any APEX module may
   * declare it too. Scanning only the file we expect to lose to is how the
   * first version of this test missed a competing declaration.
   *
   * @var list<string>
   */
  private const SCAN_ROOTS = ['themes/apex_theme/css', 'modules/apex'];

  /**
   * The AAA ring override outranks every other declaration in both trees.
   */
  public function testTheAaaRingOverrideOutranksEveryOtherDeclaration(): void {
    $ladder = $this->ladder();
    $property = '--apex-focus-ring-width';
    $declarations = $this->declarationsOf($property);

    // The control, deliberately independent of the fact under test: the
    // comparator must be able to answer both ways, on a pair whose order the
    // ladder fixes regardless of what any stylesheet does. A comparator stuck
    // on TRUE would pass every assertion below.
    self::assertTrue(
      $this->outranks($ladder, 'apex.utilities', 'apex.reset'),
      'The ranking cannot answer TRUE, so the assertions below are vacuous.',
    );
    self::assertFalse(
      $this->outranks($ladder, 'apex.reset', 'apex.utilities'),
      'The ranking cannot answer FALSE, so it would pass on any input.',
    );

    // The scanner's control: it must find the bundle's own declaration and at
    // least one competitor, or there is nothing to compare and a green result
    // would mean the scan is broken rather than the cascade correct.
    $ours = array_values(array_filter(
      $declarations,
      static fn (array $d): bool => $d['file'] === self::AAA_CSS,
    ));
    self::assertCount(1, $ours, sprintf(
      '%s declares %s %d times; expected exactly one.',
      self::AAA_CSS,
      $property,
      count($ours),
    ));
    $others = array_values(array_filter(
      $declarations,
      static fn (array $d): bool => $d['file'] !== self::AAA_CSS,
    ));
    self::assertNotEmpty($others, sprintf(
      'Nothing outside %s declares %s. The theme owns this token, so an '
      . 'empty result means the scan is broken, not that the bundle is '
      . 'unopposed.',
      self::AAA_CSS,
      $property,
    ));

    $ourLayer = $ours[0]['layer'];
    self::assertNotNull($ourLayer, sprintf(
      '%s declares %s outside any @layer. Un-layered CSS outranks every '
      . 'layer, so the bundle would win against the theme by accident and '
      . 'against a site builder deliberately.',
      self::AAA_CSS,
      $property,
    ));

    foreach ($others as $other) {
      self::assertNotNull($other['layer'], sprintf(
        '%s:%d declares %s outside every @layer. Un-layered beats every '
        . 'layer, so the AAA override can no longer reach it and the thicker '
        . 'focus ring is dead with every test still green — the apex_form '
        . 'defect exactly.',
        $other['file'],
        $other['line'],
        $property,
      ));
      self::assertTrue(
        $this->outranks($ladder, $ourLayer, $other['layer']),
        sprintf(
          'The AAA bundle writes %s into @layer %s, but %s:%d declares it in '
          . '@layer %s, which the ladder does not rank earlier. The override '
          . 'does not win at any specificity, so opting in changes nothing.',
          $property,
          $ourLayer,
          $other['file'],
          $other['line'],
          $other['layer'],
        ),
      );
    }
  }

  /**
   * Every token the AAA bundle reads is declared by a tree that ships here.
   *
   * An unmatched `var()` is invalid at computed-value time — the declaration
   * is dropped rather than falling back — so a renamed token would leave all
   * eleven tap-target rules applying nothing, with the stylesheet present and
   * the page rendering normally.
   */
  public function testEveryTokenTheAaaBundleReadsIsDeclared(): void {
    $aaa = (string) file_get_contents(
      $this->repositoryRoot() . '/' . self::AAA_CSS,
    );
    $consumed = $this->consumedProperties($aaa, '--apex-');
    $declared = $this->declaredProperties(
      $this->readStylesheets(self::SCAN_ROOTS),
      '--apex-',
    );

    // The scanner's control: a name known to be both read here and declared
    // in the theme. An empty consumed list and a broken regex look identical.
    self::assertContains('--apex-interactive-min-size', $consumed);

    $unowned = array_values(array_diff($consumed, $declared));
    self::assertSame([], $unowned, sprintf(
      'The AAA bundle reads these properties and nothing declares them: %s. '
      . 'Each var() computes to nothing, so the rule it sits in is dropped.',
      implode(', ', $unowned),
    ));
  }

  /**
   * Every declaration of a property across both trees, with its layer.
   *
   * @param string $property
   *   The custom property name, including the leading dashes.
   *
   * @return list<array{file: string, line: int, layer: string|null}>
   *   One entry per declaration; `layer` is NULL when un-layered.
   */
  private function declarationsOf(string $property): array {
    $root = $this->repositoryRoot();
    $found = [];

    foreach (self::SCAN_ROOTS as $relative) {
      $dir = $root . '/' . $relative;
      if (!is_dir($dir)) {
        self::fail(sprintf(
          'Stylesheet root %s does not exist. The path moved, and every '
          . 'assertion here would otherwise pass by scanning nothing.',
          $relative,
        ));
      }
      $iterator = new \RecursiveIteratorIterator(
        new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
      );
      foreach ($iterator as $file) {
        if (!$file instanceof \SplFileInfo
          || $file->getExtension() !== 'css') {
          continue;
        }
        $path = $file->getPathname();
        $css = $this->stripComments((string) file_get_contents($path));
        foreach ($this->declarationsIn($css, $property) as $hit) {
          $found[] = [
            'file' => ltrim(str_replace($root, '', $path), '/'),
            'line' => $hit['line'],
            'layer' => $hit['layer'],
          ];
        }
      }
    }

    return $found;
  }

  /**
   * Every declaration of a property inside one comment-stripped stylesheet.
   *
   * @param string $css
   *   The stylesheet text, comments already removed.
   * @param string $property
   *   The custom property name.
   *
   * @return list<array{line: int, layer: string|null}>
   *   One entry per declaration, in source order.
   */
  private function declarationsIn(string $css, string $property): array {
    $hits = [];
    $stack = [];
    $length = strlen($property);
    $line = 1;

    for ($i = 0, $end = strlen($css); $i < $end; $i++) {
      $character = $css[$i];

      if ($character === "\n") {
        $line++;
        continue;
      }
      if ($character === '{') {
        $head = substr($css, 0, $i);
        $stack[] = preg_match('/@layer\s+([A-Za-z0-9_.-]+)\s*$/', $head, $m)
          === 1 ? $m[1] : NULL;
        continue;
      }
      if ($character === '}') {
        array_pop($stack);
        continue;
      }
      if ($character !== '-'
        || substr($css, $i, $length) !== $property) {
        continue;
      }
      // A declaration, not a var() read: the name is followed by a colon and
      // is not preceded by "var(".
      $after = ltrim(substr($css, $i + $length, 4));
      if (!str_starts_with($after, ':')) {
        continue;
      }
      if (str_ends_with(rtrim(substr($css, max(0, $i - 4), 4)), 'var(')) {
        continue;
      }

      $layer = NULL;
      foreach (array_reverse($stack) as $candidate) {
        if (is_string($candidate)) {
          $layer = $candidate;
          break;
        }
      }
      $hits[] = ['line' => $line, 'layer' => $layer];
    }

    return $hits;
  }

  /**
   * The layer ladder, in cascade order, from its one owner.
   *
   * @return list<string>
   *   Layer names, lowest priority first.
   */
  private function ladder(): array {
    $css = $this->stripComments((string) file_get_contents(
      $this->repositoryRoot() . '/' . self::LADDER_CSS,
    ));

    if (preg_match('/@layer\s+([^{;]+);/', $css, $match) !== 1) {
      self::fail(sprintf(
        'No @layer ladder statement found in %s. Every rank below would be '
        . 'unknown, which the comparison would read as "not outranked".',
        self::LADDER_CSS,
      ));
    }

    $names = array_values(array_filter(array_map(
      'trim',
      explode(',', $match[1]),
    )));
    self::assertNotEmpty($names, 'The ladder resolved to no layers.');

    return $names;
  }

  /**
   * Whether one layer wins over another under the given ladder.
   *
   * @param list<string> $ladder
   *   Layer names, lowest priority first.
   * @param string $candidate
   *   The layer whose declaration should win.
   * @param string $incumbent
   *   The layer it must beat.
   *
   * @return bool
   *   TRUE when the candidate is ranked later than the incumbent.
   */
  private function outranks(
    array $ladder,
    string $candidate,
    string $incumbent,
  ): bool {
    $candidateRank = array_search($candidate, $ladder, TRUE);
    $incumbentRank = array_search($incumbent, $ladder, TRUE);

    self::assertIsInt($candidateRank, sprintf(
      'Layer %s is not on the ladder in %s.',
      $candidate,
      self::LADDER_CSS,
    ));
    self::assertIsInt($incumbentRank, sprintf(
      'Layer %s is not on the ladder in %s.',
      $incumbent,
      self::LADDER_CSS,
    ));

    return $candidateRank > $incumbentRank;
  }

  /**
   * The CSS with every comment removed.
   *
   * Comments can quote real declarations, so a scan that keeps them can
   * report the wrong layer.
   *
   * @param string $css
   *   The stylesheet text.
   *
   * @return string
   *   The same text with comments blanked.
   */
  private function stripComments(string $css): string {
    // Keep each comment's newlines so reported line numbers stay correct.
    return (string) preg_replace_callback(
      '!/\*.*?\*/!s',
      static fn (array $m): string => str_repeat(
        "\n",
        substr_count($m[0], "\n"),
      ),
      $css,
    );
  }

}
