<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit;

use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * The WCAG luminance weights live in exactly one class (H22).
 *
 * Canonical owner: apex_color's ColorUtility::getRelativeLuminance(). A second
 * copy (apex_schemes had one) drifts silently, so the green coefficient of the
 * formula may appear in no other PHP file under src/.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex')]
final class LuminanceFormulaSingleHomeDriftTest extends UnitTestCase {

  /**
   * Only ColorUtility.php may carry the luminance coefficients.
   */
  public function testLuminanceCoefficientsHaveOneHome(): void {
    $root = dirname(__DIR__, 3);
    $owner = 'modules/apex_color/src/Service/Color/ColorUtility.php';
    $found = [];
    $scanned = 0;
    $iterator = new \RecursiveIteratorIterator(
      new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS),
    );
    foreach ($iterator as $file) {
      $path = str_replace($root . '/', '', $file->getPathname());
      if (
        $file->getExtension() !== 'php'
        || str_contains($path, 'node_modules/')
        || str_contains($path, '/tests/')
        || str_starts_with($path, 'tests/')
        || !(str_contains($path, '/src/') || str_starts_with($path, 'src/'))
      ) {
        continue;
      }
      $scanned++;
      if (str_contains((string) file_get_contents($file->getPathname()), '0.7152')) {
        $found[] = $path;
      }
    }
    $this->assertGreaterThan(100, $scanned, 'The scan must see the source tree.');
    $this->assertSame([$owner], $found, 'Luminance weights belong only in ColorUtility.');
  }

}
