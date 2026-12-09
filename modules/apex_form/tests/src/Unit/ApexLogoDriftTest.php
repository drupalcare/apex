<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_form\Unit;

use Drupal\apex_form\Plugin\CKEditor5\ApexIcon;
use Drupal\Tests\apex\Traits\MonorepoRootTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * The Icon button's logo is apex_theme's logo, cleaned, path for path.
 *
 * The source is themes/apex_theme/logo.svg. apex_form ships its own copy
 * (ApexIcon::BUTTON_ICON) because a module cannot rely on a theme's file;
 * the copy drops only the XML prolog and the width/height attributes, so
 * every path, with its fill, must be the theme's.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_form')]
final class ApexLogoDriftTest extends TestCase {

  use MonorepoRootTrait;

  /**
   * The copy's paths equal the theme's, and the copy is cleaned.
   */
  public function testModuleLogoMatchesTheThemeLogo(): void {
    $module = dirname(__DIR__, 3) . '/' . ApexIcon::BUTTON_ICON;
    // modules/apex/modules/apex_form -> the repository root.
    $root = self::requireMonorepoRoot();
    $theme = $root . '/themes/apex_theme/logo.svg';
    $this->assertFileExists($module);
    if (!is_dir($root . '/themes/apex_theme')) {
      // A packaged apex release ships without the theme; drift can only be
      // introduced, and so is only checked, in the repository that holds both.
      $this->markTestSkipped('apex_theme is not beside this module.');
    }
    $this->assertFileExists($theme, 'The source logo moved: point this test at it.');

    $copy = (string) file_get_contents($module);
    $source = (string) file_get_contents($theme);
    preg_match_all('/<path\b[^>]*>/', $copy, $copyPaths);
    preg_match_all('/<path\b[^>]*>/', $source, $sourcePaths);
    $this->assertGreaterThan(0, count($sourcePaths[0]), 'Control: the source logo has paths.');
    $this->assertSame($sourcePaths[0], $copyPaths[0], 'The module logo drifted from themes/apex_theme/logo.svg.');

    $this->assertSame(1, preg_match('/^<svg\b[^>]*>/', $copy, $root), 'The copy must start with <svg>: no XML prolog.');
    $this->assertDoesNotMatchRegularExpression('/(?<![-\w])(width|height)\s*=/', $root[0], 'Size comes from CSS, not the file.');
    $this->assertSame(1, preg_match('/^<svg\b[^>]*>/', $source, $sourceRoot), 'Control: the source logo starts with <svg>.');
    preg_match('/\bviewBox="([^"]+)"/', $sourceRoot[0], $sourceBox);
    $this->assertNotEmpty($sourceBox, 'Control: the source logo has a viewBox.');
    $this->assertStringContainsString('viewBox="' . $sourceBox[1] . '"', $root[0], 'The copy keeps the theme logo viewBox.');
  }

}
