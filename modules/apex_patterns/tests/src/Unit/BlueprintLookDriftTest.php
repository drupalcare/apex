<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_patterns\Unit;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * The Apex patterns page borrows the blueprint's look; this pins the loan.
 *
 * The page uses the shared `bp-*` classes, which moved from apex_blueprint
 * into the apex parent (css/standalone/standalone-page.css, the standalone
 * head partial, the document service). If a class is renamed or removed
 * there, the patterns page would lose its styling while still rendering, so
 * the classes this module's template uses must all be defined in that
 * stylesheet, and the module must still declare its dependency on
 * apex_blueprint.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_patterns')]
final class BlueprintLookDriftTest extends TestCase {

  /**
   * Every `bp-*` class the template prints is defined by the blueprint.
   */
  public function testEveryBlueprintClassTheTemplateUsesIsDefined(): void {
    $template = (string) file_get_contents(dirname(__DIR__, 3) . '/templates/apex-patterns-book.html.twig');
    $css = (string) file_get_contents($this->apex() . '/css/standalone/standalone-page.css');

    preg_match_all('/\bbp-[a-z0-9_-]+/', $template, $used);
    $used = array_values(array_unique($used[0]));
    $css = preg_replace('~/\*.*?\*/~s', '', $css) ?? '';
    // Controls: both scans found something, and a known class is in both.
    self::assertGreaterThan(10, count($used));
    self::assertContains('bp-box', $used);
    self::assertTrue(self::hasStandaloneRule($css, 'bp-box'), 'Control: the real stylesheet has a standalone .bp-box rule.');
    self::assertFalse(self::hasStandaloneRule($css, 'bp-no-such-class'), 'Control: an absent class is not found.');
    // A token in a descendant selector is not a definition of the class.
    self::assertFalse(self::hasStandaloneRule('.a .bp-x { color: red; }', 'bp-x'), 'Control: a descendant-only use does not count.');
    self::assertFalse(self::hasStandaloneRule('.bp-x:hover { color: red; } @media (min-width: 1px) { .bp-x { color: red; } }', 'bp-x'), 'Control: a pseudo-state or media-only rule does not count.');

    $missing = array_values(array_filter($used, static fn (string $class): bool => !self::hasStandaloneRule($css, $class)));
    self::assertSame(
      [],
      $missing,
      'The template uses blueprint classes that standalone-page.css has no standalone rule for (a selector that starts with the class).'
    );
  }

  /**
   * Whether the sheet has a top-level rule starting with the class.
   *
   * At-rule blocks (`@media`, `@supports`, ...) are removed first, so a class
   * styled only inside a media query does not count as having a base rule. The
   * class must open a selector (start of sheet, or right after `}` or `,`) and
   * be followed by `{`, `,` or a descendant or child combinator. A pseudo
   * state such as `.bp-x:hover` or a token deeper in a selector such as
   * `.a .bp-x` is not a rule for the class itself. Comments must already be
   * stripped.
   */
  private static function hasStandaloneRule(string $css, string $class): bool {
    $css = preg_replace('/@[a-z-]+[^{};]*(\{(?:[^{}]++|(?1))*\})/', '', $css) ?? '';
    return preg_match('/(^|[},])\s*\.' . preg_quote($class, '/') . '(?=\s*[{,>+~]|\s+[.a-z#\[*])/', $css) === 1;
  }

  /**
   * The shared head partial and document service exist where we include them.
   */
  public function testTheSharedPartsExist(): void {
    $template = (string) file_get_contents(dirname(__DIR__, 3) . '/templates/apex-patterns-book.html.twig');

    self::assertStringContainsString("'@apex/apex-standalone-head.html.twig'", $template);
    self::assertFileExists($this->apex() . '/templates/apex-standalone-head.html.twig');
    self::assertFileExists($this->apex() . '/src/Service/Document/StandaloneDocumentInterface.php');
  }

  /**
   * The module declares what it borrows from.
   */
  public function testTheModuleDependsOnBlueprint(): void {
    $info = (string) file_get_contents(dirname(__DIR__, 3) . '/apex_patterns.info.yml');

    self::assertStringContainsString('- apex:apex_blueprint', $info);
  }

  /**
   * The apex parent module directory (modules/apex_patterns/../..).
   */
  private function apex(): string {
    return dirname(__DIR__, 5);
  }

}
