<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_search\Unit;

use Drupal\apex_search\ApexSearchDefaults;
use Drupal\Component\Serialization\Yaml;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * The schema's defaults equal ApexSearchDefaults' constants.
 *
 * ApexSearchDefaults owns every default. The config schema has to restate them
 * because YAML cannot read a PHP constant, so that copy is pinned here. If
 * they drift the form reports a value the site never rendered, and nothing
 * else reports it.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_search')]
final class SearchDefaultsDriftTest extends TestCase {

  /**
   * The parsed config schema for this module's theme settings.
   *
   * @return array<string, mixed>
   *   The `mapping` block, keyed by setting name.
   */
  private static function schemaMapping(): array {
    $path = dirname(__DIR__, 3)
      . '/config/schema/apex_search.schema.yml';
    $parsed = Yaml::decode((string) file_get_contents($path));

    return $parsed['apex_apex_search.theme_settings']['mapping'] ?? [];
  }

  /**
   * Every constant is restated by the schema with the same value.
   */
  public function testSchemaDefaultsMatchTheConstants(): void {
    $mapping = self::schemaMapping();

    // Control: a scan that read nothing would pass every assertion below.
    $this->assertGreaterThanOrEqual(
      6,
      count($mapping),
      'Control: the schema was read and declares the settings. A near-empty '
      . 'mapping means the path or the top-level key is wrong, not that the '
      . 'defaults agree.',
    );

    $expected = [
      'search__facets_on' => ApexSearchDefaults::FACETS_ON,
      'search__facet_style' => ApexSearchDefaults::FACET_STYLE,
      'search__facet_counts' => ApexSearchDefaults::FACET_COUNTS,
      'search__highlight_on' => ApexSearchDefaults::HIGHLIGHT_ON,
      'search__summary_on' => ApexSearchDefaults::SUMMARY_ON,
      'search__empty_suggestions' => ApexSearchDefaults::EMPTY_SUGGESTIONS,
    ];

    foreach ($expected as $key => $constant) {
      $this->assertArrayHasKey(
        $key,
        $mapping,
        sprintf('The schema declares %s.', $key),
      );
      $this->assertSame(
        $constant,
        $mapping[$key]['default_value'] ?? NULL,
        sprintf(
          'Schema default for %s must equal its ApexSearchDefaults constant. '
          . 'When they disagree the settings form reports a value the site '
          . 'has never rendered.',
          $key,
        ),
      );
    }
  }

  /**
   * The facet-style allowlist is the same set in both places.
   *
   * A Choice constraint the PHP does not know would accept a value the render
   * path cannot draw, failing when a builder picks it.
   */
  public function testFacetStyleAllowlistAgrees(): void {
    $mapping = self::schemaMapping();
    $choices = $mapping['search__facet_style']['constraints']['Choice']['choices'] ?? [];

    $this->assertNotEmpty(
      $choices,
      'Control: the schema declares a Choice constraint for the facet style.',
    );

    $this->assertSame(
      ApexSearchDefaults::FACET_STYLES,
      array_values($choices),
      'The schema and ApexSearchDefaults::FACET_STYLES must offer the same '
      . 'styles, in the same order.',
    );

    $this->assertContains(
      ApexSearchDefaults::FACET_STYLE,
      ApexSearchDefaults::FACET_STYLES,
      'The default facet style must be one this module can render.',
    );
  }

}
