<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_font\Unit;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Every weight a font definition declares resolves to a shipped face.
 *
 * Re-versioning font bundles, or converting static faces to a variable weight
 * range, rewrites `assets/font-face/google-font-<id>.css` but not
 * `data/fonts/<cat>/<id>.yml`'s `weights:` list, so nothing else notices a
 * dropped or excluded weight.
 *
 * "Resolves" means at least one @font-face rule in the family's CSS carries
 * that exact weight, or a range (`font-weight: 400 700;`) containing it. Style
 * (normal/italic) is not checked. Only families with a bundled
 * `google-font-<id>.css` are checked; CDN-only ones (`local_available: false`)
 * ship no local @font-face.
 */
#[Group('apex')]
#[Group('apex_font')]
final class FontWeightCoverageDriftTest extends TestCase {

  /**
   * Every declared weight resolves to a shipped face or range.
   */
  public function testEveryDeclaredWeightResolvesToAShippedFace(): void {
    $moduleRoot = dirname(__DIR__, 3);
    $dataRoot = $moduleRoot . '/data/fonts';
    $faceRoot = $moduleRoot . '/assets/font-face';

    $definitions = [];
    foreach ((array) glob($dataRoot . '/*/*.yml') as $path) {
      if (!is_string($path)) {
        continue;
      }
      $id = basename($path, '.yml');
      $definitions[$id] = $path;
    }

    // The control: a glob that found nothing would report zero families and
    // pass every assertion below having read nothing.
    $this->assertGreaterThanOrEqual(120, count($definitions), sprintf(
      'Expected at least 120 font definitions under data/fonts/, found %d. '
      . 'That means this scan is looking in the wrong place.',
      count($definitions),
    ));

    $checked = 0;
    $failures = [];
    foreach ($definitions as $id => $path) {
      $contents = (string) file_get_contents($path);

      if (!preg_match('/^local_available:\s*(true|false)\s*$/m', $contents, $m)
        || $m[1] !== 'true') {
        continue;
      }

      $cssPath = $faceRoot . '/google-font-' . $id . '.css';
      if (!is_file($cssPath)) {
        // Declared self-hostable but the bundle is missing entirely - that
        // is BundledFontLicenceDriftTest's job to catch via font-files/,
        // not this test's; skip rather than double-report.
        continue;
      }

      if (!preg_match('/^weights:\s*\[([^\]]*)\]\s*$/m', $contents, $wm)) {
        $failures[] = "$id: no weights: [...] line found in $path";
        continue;
      }
      $weights = array_map(
        static fn (string $w): int => (int) trim($w),
        array_filter(explode(',', $wm[1]), static fn (string $w): bool => trim($w) !== ''),
      );
      if ($weights === []) {
        $failures[] = "$id: weights: [] is empty";
        continue;
      }

      $css = (string) file_get_contents($cssPath);
      $ranges = [];
      if (preg_match_all('/font-weight:\s*(\d+)(?:\s+(\d+))?\s*;/', $css, $fm, PREG_SET_ORDER)) {
        foreach ($fm as $face) {
          $min = (int) $face[1];
          $max = isset($face[2]) && $face[2] !== '' ? (int) $face[2] : $min;
          $ranges[] = [$min, $max];
        }
      }

      if ($ranges === []) {
        $failures[] = "$id: $cssPath has no font-weight declarations at all";
        continue;
      }

      $checked++;
      foreach ($weights as $weight) {
        $covered = FALSE;
        foreach ($ranges as [$min, $max]) {
          if ($weight >= $min && $weight <= $max) {
            $covered = TRUE;
            break;
          }
        }
        if (!$covered) {
          $failures[] = sprintf(
            '%s: declared weight %d resolves to no face in %s (shipped: %s)',
            $id,
            $weight,
            basename($cssPath),
            implode(', ', array_map(
              static fn (array $r): string => $r[0] === $r[1] ? (string) $r[0] : "{$r[0]}-{$r[1]}",
              $ranges,
            )),
          );
        }
      }
    }

    $this->assertGreaterThanOrEqual(100, $checked, sprintf(
      'Only %d self-hosted families were checked against their CSS. '
      . 'Expected the great majority of the bundle; a smaller number means '
      . 'the scan missed them.',
      $checked,
    ));

    $this->assertSame([], $failures, sprintf(
      "%d weight(s) declared in data/fonts/ resolve to no shipped face:\n  %s",
      count($failures),
      implode("\n  ", $failures),
    ));
  }

}
