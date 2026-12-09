<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_menu\Unit\Service\Menu;

use Drupal\apex\Service\Breakpoint\BreakpointLadder;
use Drupal\apex_menu\Service\Menu\MenuTypeManager;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the menu-type class composition and mega-grid derivation.
 *
 * Covers classToMegaGridColumns() (the layout class → CSS grid-template
 * string), the type → library/template resolution, the mega-support decision,
 * and the two normalizers that clamp a stored enumerated value to a set this
 * module ships assets for.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(MenuTypeManager::class)]
#[Group('apex_menu')]
final class MenuTypeManagerTest extends UnitTestCase {

  /**
   * ClassToMegaGridColumns maps layout classes to grid-template strings.
   *
   * @param string $layoutClass
   *   The mega layout class (e.g. 'mega-2-1').
   * @param string $expected
   *   The expected grid-template-columns value.
   */
  #[DataProvider('megaGridProvider')]
  public function testClassToMegaGridColumns(string $layoutClass, string $expected): void {
    $manager = new MenuTypeManager();

    $this->assertSame($expected, $manager->classToMegaGridColumns($layoutClass));
  }

  /**
   * Provides mega layout classes and their grid-template strings.
   *
   * @return array<string, array{string, string}>
   *   Test cases: [layout class, expected grid-template].
   */
  public static function megaGridProvider(): array {
    return [
      'single column' => ['mega-1', ''],
      'bare prefix' => ['mega-', ''],
      'equal two' => ['mega-1-1', 'minmax(0,1fr) minmax(0,1fr)'],
      'weighted two' => ['mega-2-1', 'minmax(0,2fr) minmax(0,1fr)'],
      'three columns' => [
        'mega-1-2-1',
        'minmax(0,1fr) minmax(0,2fr) minmax(0,1fr)',
      ],

      // The five cases above are the control for the rows below: this method
      // is the only guard between block config and a CSS declaration, so the
      // valid options must keep mapping or a reject-everything bug would pass.
      //
      // `apex-menu--mega.html.twig:41` prints this value as
      // `style="--apex-mega-grid: {{ megamenu_grid_columns }}"`. Twig does not
      // escape `;` or `:`, so an unvalidated `mega-1x;background:red` would
      // add a second declaration to that attribute. The block form (a select)
      // cannot produce it; config import or `drush cset` can.
      'injected declaration is refused' => [
        'mega-1x;background:red',
        '',
      ],
      'injected url() is refused' => [
        'mega-1;background:url(https://example.com/x)',
        '',
      ],
      'a non-numeric fraction is refused' => ['mega-a-b', ''],
      'a negative fraction is refused' => ['mega--1', ''],
      // substr() strips five characters whether or not they are the prefix.
      'a value with no mega- prefix is refused' => ['xxxxx-2-1', ''],
      // The legacy spelling apex_theme's blocks used to store; 'mega-1'
      // renders identically (both fall back to a single column).
      'the legacy m- spelling still falls back' => ['m-1-1', ''],
      // Removing the `mega-` prefix guard leaves the rows above green, since
      // the digit allowlist and single-column early return catch them. It is
      // not redundant: `substr($class, 5)` assumes the prefix, so a longer
      // non-`mega-` class slices from the wrong offset and can remain all
      // digits (`minmax(0,20fr) minmax(0,30fr)` without the guard).
      'a longer legacy m- class does not slice into a valid grid' => [
        'm-10-20-30',
        '',
      ],
    ];
  }

  /**
   * SupportsMegaMenu reflects the per-type definition.
   *
   * @param string $type
   *   The menu type machine name.
   * @param bool $expected
   *   Whether the type supports a mega menu.
   */
  #[DataProvider('megaSupportProvider')]
  public function testSupportsMegaMenu(string $type, bool $expected): void {
    $manager = new MenuTypeManager();

    $this->assertSame($expected, $manager->supportsMegaMenu($type));
  }

  /**
   * Provides menu types and their mega-support expectation.
   *
   * @return array<string, array{string, bool}>
   *   Test cases: [type, supports mega].
   */
  public static function megaSupportProvider(): array {
    return [
      'mega' => ['mega', TRUE],
      'standard' => ['standard', TRUE],
      'basic' => ['basic', FALSE],
      'sidebar' => ['sidebar', FALSE],
      'unknown' => ['bogus', FALSE],
    ];
  }

  /**
   * GetLibraryName and getTemplateName resolve per type, defaulting to standard.
   */
  public function testLibraryAndTemplateResolution(): void {
    $manager = new MenuTypeManager();

    $this->assertSame('apex_menu/type-basic', $manager->getLibraryName('basic', 'click'));
    $this->assertSame('apex_menu/type-mega', $manager->getLibraryName('mega', 'hover'));
    $this->assertSame('apex_menu/type-standard', $manager->getLibraryName('bogus', 'click'));

    $this->assertSame('apex-menu--sidebar', $manager->getTemplateName('sidebar'));
    $this->assertSame('apex-menu--standard', $manager->getTemplateName('bogus'));
  }

  /**
   * Every type this module ships a template for survives normalization.
   *
   * Derived from getTypeCapabilities(), which reads the MENU_TYPES constant
   * the form's options are built from, so a type added without a template
   * cannot pass by omission. getMenuTypes() translates labels and would need
   * a container this unit test does not have.
   */
  public function testKnownTypesAreNotClamped(): void {
    $manager = new MenuTypeManager();

    foreach (array_keys($manager->getTypeCapabilities()) as $type) {
      $this->assertSame(
        $type,
        $manager->normalizeType((string) $type),
        sprintf('The declared menu type "%s" survives normalization.', $type),
      );
    }
  }

  /**
   * An unknown type is clamped; unclamped it was a site-wide HTTP 500.
   *
   * Config import and hand-edited YAML reach build() without the form, and an
   * empty value is what a partially written mapping produces.
   */
  #[DataProvider('unknownTypeProvider')]
  public function testUnknownTypeIsClampedToTheDefault(string $stored): void {
    $manager = new MenuTypeManager();

    $this->assertSame('standard', $manager->normalizeType($stored));
    // The clamp must hold for everything derived from it.
    $this->assertSame('apex-menu--standard', $manager->getTemplateName($stored));
    $this->assertSame(
      'apex_menu/type-standard',
      $manager->getLibraryName($stored, 'click'),
    );
  }

  /**
   * Stored menu types that no template exists for.
   *
   * @return array<string, array{string}>
   *   Test cases keyed by description.
   */
  public static function unknownTypeProvider(): array {
    return [
      'flyout' => ['flyout'],
      'empty' => [''],
      'case mismatch' => ['Standard'],
      'whitespace' => [' standard'],
      'plausible near-miss' => ['megamenu'],
    ];
  }

  /**
   * Every breakpoint the form offers has a stylesheet and survives.
   *
   * Derived from the constant the form's own options are built from, so an
   * option added without its five stylesheets fails here rather than silently
   * attaching a library that does not exist.
   */
  public function testOfferedBreakpointsAreNotClamped(): void {
    $manager = new MenuTypeManager();

    foreach (BreakpointLadder::configKeys() as $breakpoint) {
      $this->assertSame($breakpoint, $manager->normalizeBreakpoint($breakpoint));
    }
  }

  /**
   * An unknown breakpoint is clamped rather than interpolated into a library.
   *
   * Unclamped, `1080` would attach the type stylesheet but none of the five
   * breakpoint stylesheets, leaving the menu at its desktop layout on a phone.
   */
  #[DataProvider('unknownBreakpointProvider')]
  public function testUnknownBreakpointIsClampedToTheDefault(string $stored): void {
    $manager = new MenuTypeManager();

    $this->assertSame('992', $manager->normalizeBreakpoint($stored));
  }

  /**
   * Stored breakpoints that no stylesheet exists for.
   *
   * @return array<string, array{string}>
   *   Test cases keyed by description.
   */
  public static function unknownBreakpointProvider(): array {
    return [
      '1080' => ['1080'],
      'empty' => [''],
      'with unit' => ['992px'],
      'zero' => ['0'],
      'not a number' => ['medium'],
    ];
  }

}
