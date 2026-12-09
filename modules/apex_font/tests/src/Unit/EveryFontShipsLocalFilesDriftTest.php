<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_font\Unit;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Every font definition can be self-hosted, so "Load locally" never lies.
 *
 * The settings form offers "Load font locally (GDPR)" for every category
 * (ThemeSettingsSubscriber), but FontAttacher::attachFont() serves the local
 * library only when FontDataProvider::hasLocalSupport() is TRUE and otherwise
 * attaches the Google CDN library WITHOUT telling anyone. A definition missing
 * `local_available: true`, its `assets/font-files/<id>/` directory or its
 * `assets/font-face/google-font-<id>.css` therefore sends visitor IPs to
 * Google while the site owner believes the site self-hosts. Measured
 * 2026-10-19: six definitions (inter, dm-sans, source-serif-4, noto-serif,
 * fraunces, sora) did exactly that.
 *
 * This test makes the three facts agree for every `data/fonts/<cat>/<id>.yml`.
 * Weight coverage is FontWeightCoverageDriftTest's job; licence text is
 * BundledFontLicenceDriftTest's.
 */
#[Group('apex')]
#[Group('apex_font')]
final class EveryFontShipsLocalFilesDriftTest extends TestCase {

  /**
   * Every definition is local-capable and ships the files that make it so.
   */
  public function testEveryFontDefinitionShipsLocalFiles(): void {
    $moduleRoot = dirname(__DIR__, 3);
    $definitions = glob($moduleRoot . '/data/fonts/*/*.yml') ?: [];

    // Control: a glob aimed at the wrong place finds nothing and would pass
    // every assertion below having read nothing.
    $this->assertGreaterThanOrEqual(120, count($definitions), sprintf(
      'Expected at least 120 font definitions under data/fonts/, found %d.',
      count($definitions),
    ));

    $failures = [];
    foreach ($definitions as $path) {
      $id = basename($path, '.yml');
      $label = basename(dirname($path)) . '/' . $id;
      $contents = (string) file_get_contents($path);

      if (preg_match('/^local_available:\s*true\s*$/m', $contents) !== 1) {
        $failures[] = "$label: local_available is not true";
      }

      $fileDir = $moduleRoot . '/assets/font-files/' . $id;
      if ((glob($fileDir . '/*.woff2') ?: []) === []) {
        $failures[] = "$label: no woff2 in assets/font-files/$id/";
      }

      $faceCss = $moduleRoot . '/assets/font-face/google-font-' . $id . '.css';
      if (!is_file($faceCss)) {
        $failures[] = "$label: missing assets/font-face/google-font-$id.css";
        continue;
      }

      // Comments cannot load anything, so they are ignored.
      $css = (string) preg_replace('~/\*.*?\*/~s', '', (string) file_get_contents($faceCss));

      // No @import at all, and every url() must be this font's own local file
      // (url('../font-files/<id>/<file>')). A remote url(), an @import or
      // another family's directory is the same leak in a different form.
      if (preg_match('/@import\b/i', $css) === 1) {
        $failures[] = "$label: google-font-$id.css uses @import";
      }
      preg_match_all('/url\(\s*([^)]*)\)/i', $css, $allUrls);
      $own = [];
      foreach ($allUrls[1] as $argument) {
        if (preg_match("~^'\\.\\./font-files/" . preg_quote($id, '~') . "/([A-Za-z0-9._-]+)'$~", $argument, $match) === 1) {
          $own[] = $id . '/' . $match[1];
        }
        else {
          $failures[] = "$label: google-font-$id.css has url($argument), not url('../font-files/$id/...')";
        }
      }

      // Every url() the @font-face CSS names must exist, or the browser falls
      // back to a system font while the setting reads "local".
      if ($allUrls[1] === []) {
        $failures[] = "$label: google-font-$id.css names no ../font-files/ url()";
      }
      foreach ($own as $relative) {
        if (!is_file($moduleRoot . '/assets/font-files/' . $relative)) {
          $failures[] = "$label: google-font-$id.css points at missing font-files/$relative";
        }
      }
    }

    $this->assertSame([], $failures, sprintf(
      "%d problem(s): these fonts would silently load from Google's CDN when "
      . "\"Load locally\" is on:\n  %s",
      count($failures),
      implode("\n  ", $failures),
    ));
  }

}
