<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_schemes\Unit\Service\SchemeEngine;

use Drupal\apex_schemes\Service\SchemeEngine\SchemeTemplateParser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests the v3 scheme template parser.
 *
 * Verifies structural validation (required keys, allowed keys, value
 * types) and semantic validation (valid hex palette, distinct colors,
 * known category, machine-name id) against the v3-only schema.
 *
 * @group apex_schemes
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(SchemeTemplateParser::class)]
class SchemeTemplateParserTest extends TestCase {

  /**
   * The parser under test.
   */
  private SchemeTemplateParser $parser;

  /**
   * A valid minimal v3 template.
   *
   * @var array
   */
  private array $validTemplate;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->parser = new SchemeTemplateParser();

    $this->validTemplate = [
      'schema_version' => 3,
      'id' => 'test-scheme',
      'name' => 'Test Scheme',
      'category' => 'enterprise',
      'curator' => [
        'palette' => [
          'primary' => '#1a5276',
          'secondary' => '#2e86c1',
          'accent' => '#f39c12',
          'ink_light' => '#f5f7fa',
          'ink_dark' => '#1a1a2e',
        ],
      ],
    ];
  }

  // =========================================================
  // Valid templates
  // =========================================================

  /**
   * Tests minimal valid v3 template passes.
   */
  public function testMinimalValidTemplate(): void {
    $result = $this->parser->parse($this->validTemplate);

    self::assertTrue($result->valid);
    self::assertEmpty($result->errors);
    self::assertSame('test-scheme', $result->template['id']);
    self::assertSame(3, $result->template['schema_version']);
    // Optional description gets normalized to ''.
    self::assertSame('', $result->template['description']);
  }

  /**
   * Tests template with description passes and preserves it.
   */
  public function testValidTemplateWithDescription(): void {
    $template = $this->validTemplate;
    $template['description'] = 'Calm corporate blue palette.';

    $result = $this->parser->parse($template);

    self::assertTrue($result->valid);
    self::assertSame(
      'Calm corporate blue palette.',
      $result->template['description'],
    );
  }

  /**
   * Tests every allowed category passes.
   */
  public function testAllAllowedCategoriesPass(): void {
    $categories = [
      'government',
      'enterprise',
      'healthcare',
      'technology',
      'creative',
      'nonprofit',
      'media',
      'ecommerce',
      'higher-education',
    ];
    foreach ($categories as $category) {
      $template = $this->validTemplate;
      $template['category'] = $category;
      $result = $this->parser->parse($template);
      self::assertTrue(
        $result->valid,
        "Category '$category' should be accepted.",
      );
    }
  }

  // =========================================================
  // Schema version
  // =========================================================

  /**
   * Tests v1/v2 schema versions are rejected.
   */
  public function testV1IsRejected(): void {
    $template = $this->validTemplate;
    $template['schema_version'] = 1;

    $result = $this->parser->parse($template);

    self::assertFalse($result->valid);
    self::assertStringContainsString(
      'schema_version',
      implode(' ', $result->errors),
    );
  }

  /**
   * Tests v2 schema version is rejected.
   */
  public function testV2IsRejected(): void {
    $template = $this->validTemplate;
    $template['schema_version'] = 2;

    $result = $this->parser->parse($template);

    self::assertFalse($result->valid);
  }

  /**
   * Tests missing schema_version fails.
   */
  public function testMissingSchemaVersion(): void {
    $template = $this->validTemplate;
    unset($template['schema_version']);

    $result = $this->parser->parse($template);

    self::assertFalse($result->valid);
    self::assertStringContainsString(
      'schema_version',
      implode(' ', $result->errors),
    );
  }

  // =========================================================
  // Missing required keys
  // =========================================================

  /**
   * Tests missing id fails.
   */
  public function testMissingId(): void {
    $template = $this->validTemplate;
    unset($template['id']);

    $result = $this->parser->parse($template);

    self::assertFalse($result->valid);
    self::assertStringContainsString(
      "'id'",
      implode(' ', $result->errors),
    );
  }

  /**
   * Tests missing name fails.
   */
  public function testMissingName(): void {
    $template = $this->validTemplate;
    unset($template['name']);

    $result = $this->parser->parse($template);

    self::assertFalse($result->valid);
    self::assertStringContainsString(
      "'name'",
      implode(' ', $result->errors),
    );
  }

  /**
   * Tests missing category fails.
   */
  public function testMissingCategory(): void {
    $template = $this->validTemplate;
    unset($template['category']);

    $result = $this->parser->parse($template);

    self::assertFalse($result->valid);
    self::assertStringContainsString(
      "'category'",
      implode(' ', $result->errors),
    );
  }

  /**
   * Tests missing palette fails.
   */
  public function testMissingPalette(): void {
    $template = $this->validTemplate;
    unset($template['curator']['palette']);

    $result = $this->parser->parse($template);

    self::assertFalse($result->valid);
  }

  /**
   * Tests missing palette key fails.
   */
  public function testMissingPaletteKey(): void {
    $template = $this->validTemplate;
    unset($template['curator']['palette']['accent']);

    $result = $this->parser->parse($template);

    self::assertFalse($result->valid);
    self::assertStringContainsString(
      'accent',
      implode(' ', $result->errors),
    );
  }

  // =========================================================
  // Unknown keys
  // =========================================================

  /**
   * Tests unknown top-level key is rejected.
   */
  public function testUnknownTopLevelKey(): void {
    $template = $this->validTemplate;
    $template['unknown_section'] = 'value';

    $result = $this->parser->parse($template);

    self::assertFalse($result->valid);
    self::assertStringContainsString(
      'unknown_section',
      implode(' ', $result->errors),
    );
  }

  /**
   * Tests v2 fields (seed, harmony, audience) are rejected.
   */
  public function testV2FieldsRejected(): void {
    foreach (['seed', 'harmony', 'audience', 'accent_override'] as $field) {
      $template = $this->validTemplate;
      $template[$field] = 'whatever';
      $result = $this->parser->parse($template);
      self::assertFalse(
        $result->valid,
        "v2 field '$field' must be rejected.",
      );
    }
  }

  /**
   * Tests v1 fields (areas, regions, element_rules, style) are rejected.
   */
  public function testV1FieldsRejected(): void {
    foreach (
      ['areas', 'regions', 'element_rules', 'style', 'tokens', 'background_mode'] as $field
    ) {
      $template = $this->validTemplate;
      $template[$field] = ['anything' => 'here'];
      $result = $this->parser->parse($template);
      self::assertFalse(
        $result->valid,
        "v1 field '$field' must be rejected.",
      );
    }
  }

  /**
   * Tests unknown palette key is rejected.
   */
  public function testUnknownPaletteKey(): void {
    $template = $this->validTemplate;
    $template['curator']['palette']['shadow'] = '#000000';

    $result = $this->parser->parse($template);

    self::assertFalse($result->valid);
    self::assertStringContainsString(
      'shadow',
      implode(' ', $result->errors),
    );
  }

  // =========================================================
  // Invalid palette values
  // =========================================================

  /**
   * Tests invalid hex in palette fails.
   */
  public function testInvalidPaletteHex(): void {
    $template = $this->validTemplate;
    $template['curator']['palette']['primary'] = 'not-a-color';

    $result = $this->parser->parse($template);

    self::assertFalse($result->valid);
    self::assertStringContainsString(
      'primary',
      implode(' ', $result->errors),
    );
  }

  /**
   * Tests rgb() value in palette fails — must be 6-digit hex.
   */
  public function testPaletteRgbFails(): void {
    $template = $this->validTemplate;
    $template['curator']['palette']['primary'] = 'rgb(255, 0, 0)';

    $result = $this->parser->parse($template);

    self::assertFalse($result->valid);
  }

  /**
   * Tests 3-digit hex is rejected (v3 requires 6-digit).
   */
  public function testThreeDigitHexFails(): void {
    $template = $this->validTemplate;
    $template['curator']['palette']['primary'] = '#f00';

    $result = $this->parser->parse($template);

    self::assertFalse($result->valid);
  }

  /**
   * Tests duplicate palette colors are rejected.
   */
  public function testDuplicatePaletteColorsRejected(): void {
    $template = $this->validTemplate;
    $template['curator']['palette']['secondary']
      = $template['curator']['palette']['primary'];

    $result = $this->parser->parse($template);

    self::assertFalse($result->valid);
    self::assertStringContainsString(
      'distinct',
      implode(' ', $result->errors),
    );
  }

  // =========================================================
  // Invalid category
  // =========================================================

  /**
   * Tests unknown category fails.
   */
  public function testUnknownCategoryFails(): void {
    $template = $this->validTemplate;
    $template['category'] = 'lifestyle';

    $result = $this->parser->parse($template);

    self::assertFalse($result->valid);
    self::assertStringContainsString(
      'lifestyle',
      implode(' ', $result->errors),
    );
  }

  // =========================================================
  // Invalid id format
  // =========================================================

  /**
   * Tests id with uppercase fails.
   */
  public function testIdWithUppercase(): void {
    $template = $this->validTemplate;
    $template['id'] = 'TestScheme';

    $result = $this->parser->parse($template);

    self::assertFalse($result->valid);
    self::assertStringContainsString(
      'machine name',
      implode(' ', $result->errors),
    );
  }

  /**
   * Tests id with spaces fails.
   */
  public function testIdWithSpaces(): void {
    $template = $this->validTemplate;
    $template['id'] = 'test scheme';

    $result = $this->parser->parse($template);

    self::assertFalse($result->valid);
  }

  // =========================================================
  // Edge cases
  // =========================================================

  /**
   * Tests empty template fails with multiple errors.
   */
  public function testEmptyTemplate(): void {
    $result = $this->parser->parse([]);

    self::assertFalse($result->valid);
    self::assertGreaterThan(1, count($result->errors));
  }

  /**
   * Tests result object structure.
   */
  public function testResultStructure(): void {
    $result = $this->parser->parse($this->validTemplate);

    self::assertIsBool($result->valid);
    self::assertIsArray($result->template);
    self::assertIsArray($result->errors);
  }

  // =========================================================
  // Curator block
  // =========================================================

  /**
   * Tests missing curator block fails.
   */
  public function testMissingCuratorBlockFails(): void {
    $template = $this->validTemplate;
    unset($template['curator']);

    $result = $this->parser->parse($template);

    self::assertFalse($result->valid);
    self::assertStringContainsString(
      'curator',
      implode(' ', $result->errors),
    );
  }

}
