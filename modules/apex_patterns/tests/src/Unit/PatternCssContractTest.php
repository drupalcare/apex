<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_patterns\Unit;

use Drupal\apex_patterns\Service\Wireframe\WireframeBuilder;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * The stylesheet defines every class the wireframes print, and keeps the rules.
 *
 * The wireframes assemble class names in PHP and the stylesheet defines them
 * in CSS; nothing else ties the two together, and an undefined class draws as
 * an empty box on a page that otherwise looks right. This test is that tie.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_patterns')]
final class PatternCssContractTest extends TestCase {

  /**
   * The stylesheet.
   */
  private function css(): string {
    return (string) file_get_contents(dirname(__DIR__, 3) . '/css/patterns-book.css');
  }

  /**
   * Every class a shipped pattern's wireframe prints has a rule.
   */
  public function testEveryPrintedClassIsStyled(): void {
    $defined = $this->definedClasses($this->css());
    $printed = $this->printedClasses();

    // Controls: both sides found something. A scan that found nothing on one
    // side would pass for the wrong reason.
    self::assertGreaterThan(40, count($defined));
    self::assertGreaterThan(40, count($printed));

    self::assertSame(
      [],
      array_values(array_diff($printed, $defined)),
      'The wireframes print classes the stylesheet does not define.'
    );
  }

  /**
   * The lookup tables in the builder all have a rule, used or not.
   */
  public function testEveryClassTheBuilderCanChooseIsStyled(): void {
    $defined = $this->definedClasses($this->css());
    $reflection = new \ReflectionClass(WireframeBuilder::class);

    $ratioClasses = array_map(
      static fn (string $modifier): string => 'apex-patterns-wf--' . $modifier,
      array_values($reflection->getConstant('RATIOS'))
    );
    $positions = array_map(
      static fn (string $position): string => 'apex-patterns-wf__hero-box--' . $position,
      array_values($reflection->getConstant('POSITIONS'))
    );
    $grids = array_map(
      static fn (int $columns): string => 'apex-patterns-wf--grid-' . $columns,
      range(1, (int) $reflection->getConstant('MAX_GRID_COLUMNS'))
    );

    self::assertCount(12, $ratioClasses);
    self::assertCount(9, $positions);
    self::assertSame(
      [],
      array_values(array_diff(array_merge($ratioClasses, $positions, $grids), $defined))
    );
  }

  /**
   * The stylesheet follows the APEX CSS rules this module can check itself.
   */
  public function testTheStylesheetFollowsTheApexCssRules(): void {
    $css = $this->css();

    self::assertStringContainsString('@layer apex.components {', $css);
    // All four required media queries (CLAUDE.md PATCH 002).
    self::assertStringContainsString('@media (prefers-reduced-motion: reduce)', $css);
    self::assertStringContainsString('@media (prefers-contrast: more)', $css);
    self::assertStringContainsString('@media (forced-colors: active)', $css);
    self::assertStringContainsString('@media print', $css);
    self::assertStringNotContainsString('prefers-contrast: high', $css);

    $declarations = preg_replace('~/\*.*?\*/~s', '', $css) ?? '';
    // No hex colors, px lengths, or durations (HardcodedCssValueRatchetTest
    // grades the same thing suite-wide; this names the file when it fails).
    self::assertSame(0, preg_match('/#[0-9a-fA-F]{3,8}\b/', $declarations), 'A hex color.');
    self::assertSame(0, preg_match('/(?<![\w.-])(?!0px)\d*\.?\d+px\b/', $declarations), 'A px length.');
    self::assertSame(0, preg_match('/(?<![\w.-])\d*\.?\d+m?s\b/', $declarations), 'A duration.');
    // Logical properties only (stylelint property-disallowed-list).
    self::assertSame(0, preg_match('/(^|[\s{;])(margin-left|margin-right|padding-left|padding-right|border-left|border-right|float)\s*:/m', $declarations), 'A physical property.');
    self::assertSame(0, preg_match('/(^|[\s{;])(left|right)\s*:/m', $declarations), 'A physical offset.');
    // Not :root (rule 35), and every class carries the module's BEM prefix.
    self::assertStringNotContainsString(':root', $declarations);
    foreach ($this->definedClasses($css) as $class) {
      self::assertStringStartsWith('apex-patterns-', $class);
    }
  }

  /**
   * The page links the stylesheet it ships, and the library still names it.
   *
   * The page is a standalone document, so the controller links the file
   * directly (PatternBookController::STYLESHEET) after the blueprint's look.
   * The library stays for the Feature Registry, which lists it.
   */
  public function testTheStylesheetIsLinkedByThePage(): void {
    $module = dirname(__DIR__, 3);
    $libraries = (string) file_get_contents($module . '/apex_patterns.libraries.yml');
    $controller = (string) file_get_contents($module . '/src/Controller/PatternBookController.php');

    self::assertStringContainsString('css/patterns-book.css', $libraries);
    self::assertStringNotContainsString('version:', $libraries);
    self::assertFileExists($module . '/css/patterns-book.css');
    self::assertStringContainsString("STYLESHEET = 'css/patterns-book.css'", $controller);
  }

  /**
   * Every class selector the stylesheet defines.
   *
   * @return list<string>
   *   The class names, without the dot.
   */
  private function definedClasses(string $css): array {
    $css = preg_replace('~/\*.*?\*/~s', '', $css) ?? '';
    preg_match_all('/\.(apex-patterns-[a-z0-9_-]+)/', $css, $matches);
    return array_values(array_unique($matches[1]));
  }

  /**
   * Every class the wireframes print for every shipped pattern.
   *
   * @return list<string>
   *   The class names.
   */
  private function printedClasses(): array {
    $registry = json_decode((string) file_get_contents(dirname(__DIR__, 3) . '/data/patterns.json'), TRUE, 512, JSON_THROW_ON_ERROR);
    $builder = new WireframeBuilder();
    $classes = [];
    foreach ($registry['patterns'] as $pattern) {
      preg_match_all('/class="([^"]+)"/', (string) $builder->build($pattern), $matches);
      foreach ($matches[1] as $attribute) {
        foreach (explode(' ', $attribute) as $class) {
          $classes[$class] = TRUE;
        }
      }
    }
    return array_keys($classes);
  }

}
