<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_tabs\Unit;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Pins the per-action tab colors, the maintainer's own design.
 *
 * Every tab type `ApexTabsHooks::detectTabType()` returns has its own color
 * (View green, Delete red, Clone orange, ...), declared once in
 * `apex-tabs-base.css` and read by every style. The maintainer's ruling,
 * 2026-10-02: the custom colors stay, and the tabs are broken without them.
 * So they are not "derived" from the scheme and must not be mixed, darkened
 * or replaced by a contrast fix; this test fails when any of that happens.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_tabs')]
final class ApexTabsActionColorsTest extends TestCase {

  /**
   * The design: tab type => its RGB triple.
   */
  private const COLORS = [
    'view' => '40, 167, 69',
    'edit' => '23, 162, 184',
    'delete' => '220, 53, 69',
    'revisions' => '111, 66, 193',
    'clone' => '255, 152, 0',
    'translate' => '0, 150, 136',
    'devel' => '96, 125, 139',
    'layout' => '233, 30, 99',
    'login' => '0, 188, 212',
    'register' => '139, 195, 74',
    'reset-password' => '255, 193, 7',
  ];

  /**
   * The module root.
   */
  private static function root(): string {
    return dirname(__DIR__, 3);
  }

  /**
   * The base stylesheet, comments stripped.
   */
  private static function css(): string {
    $css = (string) file_get_contents(self::root() . '/css/components/apex-tabs-base.css');
    return (string) preg_replace('#/\*.*?\*/#s', '', $css);
  }

  /**
   * Each action keeps its exact color.
   */
  public function testEveryActionKeepsItsColor(): void {
    $css = self::css();
    foreach (self::COLORS as $type => $rgb) {
      self::assertMatchesRegularExpression(
        '/--apex-tab-' . preg_quote($type, '/') . '-rgb:\s*' . preg_quote($rgb, '/') . ';/',
        $css,
        "The {$type} tab lost its color {$rgb}.",
      );
    }
  }

  /**
   * Each color reaches its tab, and reaches it unaltered.
   */
  public function testEveryColorReachesItsTabUnaltered(): void {
    $css = self::css();
    foreach (array_keys(self::COLORS) as $type) {
      $q = preg_quote($type, '/');
      self::assertMatchesRegularExpression(
        '/li\.apex-style-tabs__item--' . $q . '\s*\{\s*--apex-tab-rgb:\s*var\(--apex-tab-' . $q . '-rgb\);/',
        $css,
        "The {$type} tab no longer reads its color.",
      );
    }
    self::assertMatchesRegularExpression(
      '/--apex-tab-color:\s*rgb\(var\(--apex-tab-rgb\)\);/',
      $css,
      'The tab color is no longer the action color itself: it was mixed or replaced.',
    );
  }

  /**
   * Every type the hook detects has a color, and every color a type.
   */
  public function testTheDetectedTypesAndTheColorsAgree(): void {
    $hooks = (string) file_get_contents(self::root() . '/src/Hook/ApexTabsHooks.php');
    preg_match_all("/return '([a-z-]+)';/", $hooks, $m);
    $detected = array_values(array_unique($m[1]));
    sort($detected);
    $colored = array_keys(self::COLORS);
    sort($colored);
    // A scan that found nothing would pass the comparison below vacuously.
    self::assertGreaterThanOrEqual(11, count($detected), 'The type scan found too few types.');
    self::assertSame($colored, $detected, 'A detected tab type has no color, or a color has no type.');
  }

}
