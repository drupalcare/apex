<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_performance\Unit\Service\Performance;

use Drupal\apex_performance\Service\Performance\PerformanceSettingsReaderInterface;
use Drupal\apex_performance\Service\Performance\SpeculationRulesBuilder;
use Drupal\Component\Serialization\Json;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests speculation-rules JSON building, especially HTML-safe encoding.
 *
 * The payload is emitted verbatim inside a
 * <script type="speculationrules"> element, so a user-configured exclude
 * pattern containing "</script>" must be escaped and never break out of the
 * element. Encoding goes through core Json::encode(), which sets
 * JSON_HEX_TAG, so "<" and ">" become "<" / ">".
 *
 * @group apex_performance
 */
#[CoversClass(SpeculationRulesBuilder::class)]
#[Group('apex_performance')]
final class SpeculationRulesBuilderTest extends UnitTestCase {

  /**
   * Builds the speculation JSON with the given user exclude patterns.
   *
   * @param string $excludePatterns
   *   The raw (untrusted) newline-separated exclude patterns.
   *
   * @return string|null
   *   The generated JSON payload, or NULL when disabled.
   */
  private function buildJson(string $excludePatterns): ?string {
    $settings = $this->createMock(PerformanceSettingsReaderInterface::class);
    $settings->method('isSpeculationRulesEnabled')->willReturn(TRUE);
    $settings->method('getSpeculationMode')->willReturn('prefetch');
    $settings->method('getSpeculationEagerness')->willReturn('moderate');
    $settings->method('getSpeculationExcludePatterns')
      ->willReturn($excludePatterns);

    return (new SpeculationRulesBuilder($settings))->build();
  }

  /**
   * A "</script>" exclude pattern is escaped and cannot break the element.
   */
  public function testScriptBreakoutIsEscaped(): void {
    $json = $this->buildJson('/foo</script><script>alert(1)</script>');

    self::assertIsString($json);
    // The literal tag characters must never survive into the HTML sink.
    self::assertStringNotContainsString('</script>', $json);
    self::assertStringNotContainsString('<script>', $json);
    self::assertStringNotContainsString('<', $json);
    self::assertStringNotContainsString('>', $json);
    // JSON_HEX_TAG replaces the angle brackets with their \uXXXX escapes.
    // Build the needle via chr(92) so the backslash is unambiguous.
    self::assertStringContainsString(chr(92) . 'u003C', $json);
    self::assertStringContainsString(chr(92) . 'u003E', $json);
  }

  /**
   * The payload remains well-formed JSON that decodes to the raw patterns.
   *
   * Slashes are escaped to "\/", but a JSON decode restores them, so the
   * speculation rules the browser parses match the configured patterns.
   */
  public function testPayloadDecodesToOriginalPatterns(): void {
    $json = $this->buildJson('/custom/path/*');

    self::assertIsString($json);
    $decoded = Json::decode($json);
    self::assertIsArray($decoded);

    $excludes = $decoded['prefetch'][0]['where']['and'][1]['not']['href_matches'];
    self::assertContains('/custom/path/*', $excludes);
    // Default excludes are always merged in.
    self::assertContains('/admin/*', $excludes);
    // The breakout payload round-trips to its raw (decoded) form too.
    $breakout = $this->buildJson('/x</script>');
    self::assertIsString($breakout);
    $decodedBreakout = Json::decode($breakout);
    self::assertContains(
      '/x</script>',
      $decodedBreakout['prefetch'][0]['where']['and'][1]['not']['href_matches'],
    );
  }

}
