<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_menu\Unit;

use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * The sidebar menu finds its off-canvas container relative to itself.
 *
 * The literal id `nav-offcanvas` belongs to apex_off_canvas's contract
 * (rendered by `themes/apex_theme/partials/_nav-offcanvas.html.twig`, and
 * `ApexOffCanvasHooks::pageAttachmentsAlter()` scopes its CSS variables to it).
 * A hardcoded global lookup in `apex-menu-side.js` would tie the sidebar
 * behavior to that id regardless of which element wraps the menu.
 *
 * The container is found relative to the sidebar block:
 * `document.querySelectorAll('.apex-menu--type-sidebar')` (the wrapper class
 * `ApexMenuHooks::preprocessBlockApexMenuBlock()` adds for this type) and then
 * `.closest('.apex-offcanvas')`, the class apex_off_canvas's CSS keys the
 * open/close transform to (`apex-off-canvas.css:68,97`), independent of any
 * id. A sidebar menu in another region, or a sub-theme using a different id,
 * is not invisible to the behavior.
 *
 * Both assertions carry a positive control: a regex that matches nothing and a
 * file that genuinely disagrees give the same empty result.
 *
 * @package Drupal\Tests\apex_menu\Unit
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_menu')]
final class SidebarOffCanvasContainerDriftTest extends UnitTestCase {

  /**
   * The container is never looked up by the theme's literal id.
   *
   * `getElementById('nav-offcanvas')` and `'#nav-offcanvas'` are
   * apex_off_canvas's contract, not apex_menu's to hardcode.
   */
  public function testDoesNotHardcodeTheThemeOffCanvasId(): void {
    $js = self::read('js/menu/apex-menu-side.js');

    self::assertStringNotContainsString(
      "getElementById('nav-offcanvas')",
      $js,
      'apex-menu-side.js still finds its container by the theme\'s literal '
      . 'id instead of relative to the sidebar block it renders.',
    );

    self::assertStringNotContainsString(
      "'#nav-offcanvas'",
      $js,
      'apex-menu-side.js still passes the literal "#nav-offcanvas" id as a '
      . 'selector somewhere (e.g. to once()), instead of using the '
      . 'already-resolved container element.',
    );
  }

  /**
   * The container is resolved relative to the sidebar block apex_menu owns.
   */
  public function testFindsItsContainerRelativeToTheSidebarBlock(): void {
    $js = self::read('js/menu/apex-menu-side.js');

    // Control: the anchor class is the one ApexMenuHooks::
    // preprocessBlockApexMenuBlock() emits for a sidebar block; if it stops
    // matching, the JS and the PHP have drifted apart.
    $hooks = self::read('src/Hook/ApexMenuHooks.php', 3);
    self::assertStringContainsString(
      "'apex-menu--type-' . \$menuType",
      $hooks,
      'ApexMenuHooks no longer builds the "apex-menu--type-<type>" wrapper '
      . 'class, so the JS anchor below no longer matches anything real.',
    );

    self::assertStringContainsString(
      "querySelectorAll('.apex-menu--type-sidebar')",
      $js,
      'apex-menu-side.js no longer anchors on the sidebar block wrapper it '
      . 'renders, so the container lookup cannot be relative to the menu.',
    );

    self::assertStringContainsString(
      "closest('.apex-offcanvas')",
      $js,
      'apex-menu-side.js no longer walks up to the off-canvas ancestor by '
      . 'the class apex_off_canvas\'s own CSS uses for the open/close '
      . 'transform, so the container lookup has lost its id-independence.',
    );
  }

  /**
   * The scoped selector carries no container prefix of its own.
   *
   * `firstLevelSelector` is only queried relative to `verticalNav`, so a
   * `#nav-offcanvas` prefix would rely on the container carrying that id.
   */
  public function testScopedSelectorCarriesNoContainerPrefix(): void {
    $js = self::read('js/menu/apex-menu-side.js');

    $matched = preg_match(
      "/const firstLevelSelector\s*=\s*\n?\s*'([^']*)'/",
      $js,
      $found,
    );

    self::assertSame(
      1,
      $matched,
      'No firstLevelSelector declaration was found in apex-menu-side.js, so '
      . 'this test is comparing nothing. Find where it moved.',
    );

    self::assertStringNotContainsString(
      'nav-offcanvas',
      $found[1],
      'firstLevelSelector still hardcodes the container id, even though it '
      . 'is only ever queried relative to the already-resolved container.',
    );
  }

  /**
   * Reads a file from the module root.
   *
   * @param string $relative
   *   Path below the module directory.
   * @param int $levels
   *   How many directories above this file the module root sits.
   *
   * @return string
   *   The file contents.
   */
  private static function read(string $relative, int $levels = 3): string {
    $path = dirname(__DIR__, $levels) . '/' . $relative;
    self::assertFileExists($path);

    return (string) file_get_contents($path);
  }

}
