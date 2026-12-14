<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_font\Unit;

use Drupal\apex_font\Service\Font\FontFacePreloadResolver;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Every bundled font resolves a preload file that exists and is used.
 *
 * FontAttacher::getPreloadFiles() preloads the file FontFacePreloadResolver
 * picks from the font's @font-face sheet. A wrong pick downloads a font
 * twice (the preload plus the file the sheet really uses), so for every
 * data/fonts/<cat>/<id>.yml this test checks, for the global (400) and the
 * heading weight, that a file is resolved, exists on disk and is named by an
 * url() in the same sheet. It also pins the heading weight to the CSS
 * variable it mirrors, and the resolver's selection rules on fixed input.
 */
#[Group('apex')]
#[Group('apex_font')]
final class FontPreloadFileDriftTest extends TestCase {

  /**
   * Every font's preload files exist and appear in its @font-face sheet.
   */
  public function testEveryFontResolvesAnExistingPreloadFile(): void {
    $moduleRoot = dirname(__DIR__, 3);
    $definitions = glob($moduleRoot . '/data/fonts/*/*.yml') ?: [];
    $this->assertGreaterThanOrEqual(120, count($definitions), 'Font definitions not found; the glob read nothing.');

    $failures = [];
    foreach ($definitions as $path) {
      $id = basename($path, '.yml');
      $sheetPath = $moduleRoot . '/' . FontFacePreloadResolver::faceCssPath($id);
      if (!is_file($sheetPath)) {
        $failures[] = "$id: no @font-face sheet";
        continue;
      }
      $css = (string) file_get_contents($sheetPath);
      foreach ([FontFacePreloadResolver::GLOBAL_WEIGHT, FontFacePreloadResolver::HEADING_WEIGHT] as $weight) {
        $file = FontFacePreloadResolver::resolve($css, $weight);
        if ($file === NULL) {
          $failures[] = "$id@$weight: no preload file resolved";
          continue;
        }
        if (!is_file($moduleRoot . '/' . $file)) {
          $failures[] = "$id@$weight: $file does not exist";
        }
        $inSheet = "url('../" . substr($file, strlen('assets/')) . "')";
        if (!str_contains($css, $inSheet)) {
          $failures[] = "$id@$weight: $file is not named in its @font-face sheet";
        }
      }
    }
    $this->assertSame([], $failures, implode("\n", $failures));
  }

  /**
   * Each bundled icon-font sheet resolves a preload file that exists.
   *
   * FontAttacher preloads the Font Awesome solid file and the selected
   * Material Symbols file; a wrong pick would download an icon font twice.
   */
  public function testIconSheetsResolveAnExistingFile(): void {
    $moduleRoot = dirname(__DIR__, 3);
    $sheets = [
      'font-awesome-7.0.1.css' => ['solid', 'fa-solid-900.woff2'],
      'material-symbols-outlined.css' => ['outlined', 'material-symbols-outlined.woff2'],
      'material-symbols-rounded.css' => ['rounded', 'material-symbols-rounded.woff2'],
      'material-symbols-sharp.css' => ['sharp', 'material-symbols-sharp.woff2'],
    ];
    foreach ($sheets as $sheet => [$prefer, $expected]) {
      $css = (string) file_get_contents($moduleRoot . '/assets/' . $sheet);
      $file = FontFacePreloadResolver::resolveIcon($css, $prefer);
      $this->assertNotNull($file, "$sheet resolved no file.");
      $this->assertSame($expected, basename($file), $sheet);
      $this->assertFileExists($moduleRoot . '/' . $file);
    }
    // A remote url is never picked.
    $this->assertNull(FontFacePreloadResolver::resolveIcon("@font-face { src: url('https://example.com/x.woff2'); }", 'x'));
  }

  /**
   * The heading weight matches the CSS variable headings render with.
   */
  public function testHeadingWeightMatchesCssVariable(): void {
    $css = (string) file_get_contents(dirname(__DIR__, 3) . '/assets/css/base/variables.css');
    $this->assertSame(1, preg_match('/--apex-font-heading-weight:\s*(\d+)\s*;/', $css, $m), 'variables.css no longer declares --apex-font-heading-weight.');
    $this->assertSame(FontFacePreloadResolver::HEADING_WEIGHT, (int) $m[1]);
  }

  /**
   * Selection rules: normal style, weight cover, Latin subset, fallback.
   */
  public function testSelectionRules(): void {
    $css = <<<'CSS'
@font-face { font-style: italic; font-weight: 400; src: url('../font-files/x/italic.woff2') format('woff2'); }
@font-face { font-style: normal; font-weight: 400 900; unicode-range: U+0100-024F; src: url('../font-files/x/ext.woff2') format('woff2'); }
@font-face { font-style: normal; font-weight: 400; unicode-range: U+0000-00FF, U+0131; src: url('../font-files/x/regular.woff2') format('woff2'); }
@font-face { font-style: normal; font-weight: 700; src: url('../font-files/x/bold.woff2') format('woff2'); }
CSS;
    $this->assertSame('assets/font-files/x/regular.woff2', FontFacePreloadResolver::resolve($css, 400));
    $this->assertSame('assets/font-files/x/bold.woff2', FontFacePreloadResolver::resolve($css, 700));
    // No 900 face: falls back to 400.
    $this->assertSame('assets/font-files/x/regular.woff2', FontFacePreloadResolver::resolve($css, 900));
    // Variable range covers the weight.
    $this->assertSame('assets/font-files/y/v.woff2', FontFacePreloadResolver::resolve("@font-face { font-weight: 400 900; src: url('../font-files/y/v.woff2') format('woff2'); }", 700));
    // A remote or foreign url is never preloaded.
    $this->assertNull(FontFacePreloadResolver::resolve("@font-face { src: url('https://fonts.gstatic.com/a.woff2'); }", 400));
  }

}
