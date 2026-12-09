<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_performance\Unit\Service\Performance;

use Drupal\apex_performance\Service\Performance\PerformanceSettingsReaderInterface;
use Drupal\apex_performance\Service\Performance\ResourceHintsBuilder;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests resource-hint building, especially origin validation.
 *
 * Configured origins reach a <link href>, so only well-formed http(s)
 * origins may be emitted — javascript:/data:/protocol-relative/paths must
 * be dropped, and each origin normalized to a bare scheme://host.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(ResourceHintsBuilder::class)]
#[Group('apex_performance')]
final class ResourceHintsBuilderTest extends UnitTestCase {

  /**
   * Builds a hints builder with the given settings.
   *
   * @param bool $enabled
   *   Whether resource hints are enabled.
   * @param string $origins
   *   The raw configured origins (newline/comma separated).
   *
   * @return \Drupal\apex_performance\Service\Performance\ResourceHintsBuilder
   *   The builder under test.
   */
  private function builder(
    bool $enabled,
    string $origins,
  ): ResourceHintsBuilder {
    $settings = $this->createMock(PerformanceSettingsReaderInterface::class);
    $settings->method('isResourceHintsEnabled')->willReturn($enabled);
    $settings->method('getResourceHintOrigins')->willReturn($origins);

    return new ResourceHintsBuilder($settings);
  }

  /**
   * Extracts the unique href values from a hint list.
   *
   * @param array<int, array{array{'#attributes': array{href: string}}, string}> $hints
   *   The hints returned by buildHints().
   *
   * @return list<string>
   *   Unique href origins.
   */
  private function uniqueHrefs(array $hints): array {
    $hrefs = array_map(
      static fn(array $hint): string => $hint[0]['#attributes']['href'],
      $hints,
    );
    return array_values(array_unique($hrefs));
  }

  /**
   * When disabled, no hints are produced.
   */
  public function testDisabledReturnsEmpty(): void {
    $this->assertSame(
      [],
      $this->builder(FALSE, "https://a.example")->buildHints(),
    );
  }

  /**
   * Valid origins each produce a preconnect and a dns-prefetch hint.
   */
  public function testValidOriginsEmitted(): void {
    $hints = $this->builder(
      TRUE,
      "https://a.example\nhttps://b.example",
    )->buildHints();

    $this->assertSame(
      ['https://a.example', 'https://b.example'],
      $this->uniqueHrefs($hints),
    );
    // Two origins x (preconnect + dns-prefetch).
    $this->assertCount(4, $hints);
  }

  /**
   * Hostile / malformed origins are dropped; only http(s) origins survive.
   */
  public function testInvalidOriginsRejected(): void {
    $hints = $this->builder(
      TRUE,
      "javascript:alert(1)\n//evil.example\n/local/path\n"
      . "ftp://x.example\nhttps://good.example",
    )->buildHints();

    $this->assertSame(
      ['https://good.example'],
      $this->uniqueHrefs($hints),
    );
  }

  /**
   * Origins are normalized to a bare scheme://host (path/query stripped).
   */
  public function testOriginNormalizedToBareOrigin(): void {
    $hints = $this->builder(
      TRUE,
      "https://cdn.example/path/file.css?v=1",
    )->buildHints();

    $this->assertSame(
      ['https://cdn.example'],
      $this->uniqueHrefs($hints),
    );
  }

  /**
   * The apex_font origins are ALWAYS deduplicated out - there is no other case.
   *
   * FINDING (c), fixed. This assertion used to have a second half claiming the
   * two Google Fonts origins reach the head when apex_font is inactive, and it
   * passed because the mock registry made "inactive" the default - so the unit
   * suite exercised only the state that cannot occur, and never the one that
   * always does. apex_font is a hard dependency of this module
   * (apex_performance.info.yml), it registers ApexFontFeatureProvider under the
   * apex.feature_provider tag (apex_font.services.yml:63-65), and
   * ApexFeatureRegistry::has() is a lookup in exactly that set
   * (ApexFeatureRegistry.php:62-64). The builder no longer takes the registry
   * at all, so this test can no longer be written the old way.
   *
   * Verified live on dd.local: with apex_font emitting its own preconnects and
   * this feature configured with fonts.googleapis.com among its origins, the
   * head carried exactly ONE preconnect for that origin, not two.
   */
  public function testFontOriginsAreAlwaysDeduplicated(): void {
    $origins = "https://fonts.gstatic.com\nhttps://fonts.googleapis.com"
      . "\nhttps://other.example";

    $hints = $this->builder(TRUE, $origins)->buildHints();

    $this->assertSame(
      ['https://other.example'],
      $this->uniqueHrefs($hints),
    );
  }

}
