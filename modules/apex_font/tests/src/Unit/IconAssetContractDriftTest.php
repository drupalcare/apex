<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_font\Unit;

use Drupal\apex_font\Service\Font\FontDataProvider;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * The two icon sets keep the promises their settings form makes.
 *
 * Pins two invariants at the Unit tier: the CDN stylesheet keeps its
 * Subresource Integrity hash, and every `local_css` points at a shipped file.
 * (The `-in`/`-ex` suffix pairing is pinned in `FontAttacherTest`.)
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_font')]
#[CoversClass(FontDataProvider::class)]
final class IconAssetContractDriftTest extends TestCase {

  /**
   * The assets directory these definitions resolve against.
   */
  private const ASSETS = __DIR__ . '/../../../assets';

  /**
   * Every stylesheet a local option promises is actually on disk.
   *
   * `local_available` is what the settings form reads to decide whether to
   * offer the "load locally" checkbox at all. A TRUE there with no file behind
   * it is a checkbox that produces a 404 — and the page still renders, so
   * nothing reports it.
   */
  public function testEveryLocalStylesheetPromisedIsShipped(): void {
    $provider = new FontDataProvider(new NullLogger());
    $checked = 0;

    foreach ($provider->getFontAwesomeVersions() as $key => $data) {
      if (($data['local_available'] ?? FALSE) !== TRUE) {
        continue;
      }
      $this->assertArrayHasKey('local_css', $data, sprintf(
        "Font Awesome '%s' advertises local_available but names no local_css.",
        $key,
      ));
      $this->assertFileExists(
        self::ASSETS . '/' . $data['local_css'],
        sprintf("Font Awesome '%s' promises a local copy that is not shipped.", $key),
      );
      $checked++;
    }

    foreach ($provider->getMaterialSymbolsStyles() as $key => $data) {
      $this->assertArrayHasKey('local_css', $data, sprintf(
        "Material Symbols '%s' names no local_css.",
        $key,
      ));
      $this->assertFileExists(
        self::ASSETS . '/' . $data['local_css'],
        sprintf("Material Symbols '%s' promises a local copy that is not shipped.", $key),
      );
      $checked++;
    }

    // Control: a pass with nothing examined means nothing.
    $this->assertGreaterThanOrEqual(
      4,
      $checked,
      'The scan examined almost nothing, so its green result means nothing.',
    );
  }

  /**
   * Every stylesheet fetched from a CDN carries an integrity hash.
   *
   * Without SRI the site trusts the CDN to serve the same bytes forever, and a
   * substituted stylesheet is arbitrary CSS on every page. Material Symbols is
   * the DECLARED exception and is asserted as such rather than skipped:
   * Google's css2 endpoint varies its response by User-Agent, so a fixed hash
   * would break the asset for some browsers instead of protecting it.
   */
  public function testEveryCdnStylesheetIsSignedExceptTheOneThatCannotBe(): void {
    $provider = new FontDataProvider(new NullLogger());

    foreach ($provider->getFontAwesomeVersions() as $key => $data) {
      $this->assertArrayHasKey('cdn_css', $data, sprintf("'%s' names no CDN stylesheet.", $key));
      $this->assertArrayHasKey('integrity_css', $data, sprintf(
        "Font Awesome '%s' is fetched from a CDN with no Subresource Integrity "
        . 'hash, so a substituted stylesheet would load unnoticed.',
        $key,
      ));
      $this->assertMatchesRegularExpression(
        '/^sha(256|384|512)-[A-Za-z0-9+\/]+={0,2}$/',
        (string) $data['integrity_css'],
        sprintf("Font Awesome '%s' has an integrity value that is not an SRI hash.", $key),
      );
    }

    foreach ($provider->getMaterialSymbolsStyles() as $key => $data) {
      $this->assertArrayNotHasKey('integrity_css', $data, sprintf(
        "Material Symbols '%s' gained an SRI hash. Google's css2 endpoint "
        . 'varies by User-Agent, so a fixed hash BREAKS the asset for some '
        . 'browsers. If upstream now serves stable bytes, change this test '
        . 'deliberately rather than deleting it.',
        $key,
      ));
    }
  }

}
