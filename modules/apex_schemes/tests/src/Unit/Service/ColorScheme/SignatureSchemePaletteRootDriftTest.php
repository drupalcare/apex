<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_schemes\Unit\Service\ColorScheme;

use Drupal\apex_schemes\SchemeMode;
use Drupal\apex_schemes\SchemePaletteRootCss;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Yaml\Yaml;

/**
 * Every signature stylesheet carries its YAML's `:root` palette block.
 *
 * A signature scheme is a finished stylesheet, so the generators never touch
 * it; the block is written into each file by hand. The YAML owns the palette
 * and mode, so a file whose block differs from what SchemePaletteRootCss
 * renders from that YAML is drift.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_schemes')]
final class SignatureSchemePaletteRootDriftTest extends UnitTestCase {

  /**
   * Each signature stylesheet contains exactly its YAML's block, once.
   */
  public function testEveryStylesheetCarriesItsPaletteBlock(): void {
    $files = glob(dirname(__DIR__, 5) . '/signature_schemes/*/*.yml') ?: [];
    self::assertGreaterThanOrEqual(36, count($files), 'Signature schemes were not found.');

    $offenders = [];
    foreach ($files as $yml) {
      $data = Yaml::parseFile($yml);
      $expected = (new SchemePaletteRootCss(
        is_array($data['palette'] ?? NULL) ? $data['palette'] : [],
        SchemeMode::coerce($data['mode'] ?? NULL),
      ))->render();
      $css = (string) file_get_contents(substr($yml, 0, -4) . '.css');
      if (substr_count($css, $expected) !== 1 || substr_count($css, '--apex-scheme-dark') !== 1) {
        $offenders[] = basename($yml, '.yml');
      }
    }

    self::assertSame([], $offenders, "These signature stylesheets do not carry their YAML's :root palette block exactly once:\n" . implode("\n", $offenders));
  }

}
