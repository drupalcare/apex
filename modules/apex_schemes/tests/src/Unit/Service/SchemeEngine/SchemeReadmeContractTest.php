<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_schemes\Unit\Service\SchemeEngine;

use PHPUnit\Framework\Attributes\Group;
use Drupal\apex\Service\RegionsProviderInterface;
use Drupal\apex_schemes\PaletteRole;
use Drupal\apex_schemes\Service\SchemeEngine\SchemeTemplateParser;
use Drupal\Component\Serialization\Yaml;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * Pins the module README's authoring contract to the real parser.
 *
 * The README is what a template curator reads, so a README that disagrees
 * with SchemeTemplateParser sends curators down a path the engine rejects
 * (for example a top-level `palette:`, which ALLOWED_KEYS does not contain).
 *
 * Two checks, since the README says the same thing twice and both halves can
 * rot independently:
 *
 * 1. Every fenced YAML example is fed to the real parser and must
 *    validate — so the shape a curator copies actually parses.
 * 2. Every key list marked `<!-- APEX-DRIFT: <name> -->` must equal
 *    the parser constant it documents, exactly and in order.
 *
 * @group apex_schemes
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversNothing]
#[Group('apex_schemes')]
class SchemeReadmeContractTest extends TestCase {

  /**
   * Maps a README drift marker to the parser constant it documents.
   *
   * @var array<string, string>
   */
  private const MARKER_CONSTANTS = [
    'top_level' => 'ALLOWED_KEYS',
    'curator' => 'ALLOWED_CURATOR_KEYS',
    'tag_dimensions' => 'ALLOWED_TAG_DIMENSIONS',
    'categories' => 'ALLOWED_CATEGORIES',
  ];

  /**
   * The parser under test.
   */
  private SchemeTemplateParser $parser;

  /**
   * The README contents.
   */
  private string $readme;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    // The four shapes the README's tables and examples name: the
    // cascade root, a wrapper, a standalone region, and a slot.
    $regions = [
      'apex_page' => [
        'type' => 'wrapper',
        'group' => NULL,
        'role' => 'cascade_root',
        'ui_group' => 'header_area',
      ],
      'header' => [
        'type' => 'individual',
        'group' => NULL,
        'role' => 'branding',
        'ui_group' => 'header_area',
      ],
      'footer_container' => [
        'type' => 'wrapper',
        'group' => NULL,
        'role' => 'container_wrap',
        'ui_group' => 'footer_area',
      ],
      'footer_first' => [
        'type' => 'individual',
        'group' => 'footer',
        'role' => 'footer_column',
        'ui_group' => 'footer_area',
      ],
    ];
    $regionsProvider = $this->createMock(RegionsProviderInterface::class);
    $regionsProvider->method('getRegions')->willReturn($regions);
    $this->parser = new SchemeTemplateParser();

    $path = dirname(__DIR__, 5) . '/README.md';
    self::assertFileExists($path);
    $this->readme = (string) file_get_contents($path);
  }

  /**
   * Tests every YAML example in the README parses as a v3 template.
   *
   * A fragment (a block with no `schema_version`) is merged into the
   * preceding full template before parsing, which is exactly how a
   * curator would apply it.
   */
  public function testReadmeYamlExamplesParse(): void {
    $blocks = $this->yamlBlocks();
    self::assertNotEmpty($blocks, 'README has no YAML examples.');

    $base = NULL;
    // Indexed: the key is a list index, so the recursive-domain-guard sniff's
    // `is_string($key)` gate would skip every block.
    $blockCount = count($blocks);
    for ($index = 0; $index < $blockCount; $index++) {
      $block = $blocks[$index];
      $data = Yaml::decode($block);
      self::assertIsArray($data, sprintf('Block %d is not a mapping.', $index));

      if (isset($data['schema_version'])) {
        $template = $data;
        $base = $data;
      }
      else {
        self::assertNotNull(
          $base,
          sprintf('Block %d is a fragment with no template before it.', $index),
        );
        $template = $base;
        $template['curator'] = array_merge(
          $base['curator'] ?? [],
          $data['curator'] ?? [],
        );
      }

      $result = $this->parser->parse($template);
      self::assertTrue(
        $result->valid,
        sprintf(
          'README YAML block %d is rejected by the parser: %s',
          $index,
          implode(' ', $result->errors),
        ),
      );
    }
  }

  /**
   * Tests no README example puts the palette at the top level.
   *
   * The specific regression the class exists for, asserted by name.
   */
  public function testReadmeNeverPutsPaletteAtTopLevel(): void {
    foreach ($this->yamlBlocks() as $index => $block) {
      $data = Yaml::decode($block);
      self::assertIsArray($data);
      self::assertArrayNotHasKey(
        'palette',
        $data,
        sprintf(
          'README YAML block %d declares a top-level palette; the '
          . 'palette belongs under curator.palette.',
          $index,
        ),
      );
    }
  }

  /**
   * Tests the documented palette keys match their owner.
   *
   * PaletteRole is the single owner of the five seed roles, so the README is
   * bound to it rather than to a consumer.
   */
  public function testDocumentedPaletteKeysMatchPaletteRole(): void {
    self::assertSame(
      PaletteRole::keys(),
      $this->documentedKeys('palette'),
      'README palette list no longer matches PaletteRole::keys().',
    );
  }

  /**
   * Tests each documented key list matches its parser constant.
   */
  public function testDocumentedKeyListsMatchTheParser(): void {
    $constants = (new \ReflectionClass(SchemeTemplateParser::class))
      ->getConstants();

    foreach (self::MARKER_CONSTANTS as $marker => $constant) {
      if (!is_string($marker)) {
        continue;
      }
      self::assertArrayHasKey(
        $constant,
        $constants,
        sprintf('Parser has no constant %s.', $constant),
      );
      self::assertSame(
        array_values((array) $constants[$constant]),
        $this->documentedKeys($marker),
        sprintf(
          'README list "%s" no longer matches %s::%s.',
          $marker,
          'SchemeTemplateParser',
          $constant,
        ),
      );
    }
  }

  /**
   * Returns every fenced YAML block in the README, in order.
   *
   * @return array<int, string>
   *   The raw YAML source of each block.
   */
  private function yamlBlocks(): array {
    preg_match_all(
      '/^```yaml\n(.*?)^```$/ms',
      $this->readme,
      $matches,
    );
    return $matches[1];
  }

  /**
   * Returns the backticked keys documented under a drift marker.
   *
   * The list is the bullet right after the marker, including its indented
   * continuation lines, so a list the README wraps is read whole.
   *
   * @param string $marker
   *   The marker name, e.g. 'top_level'.
   *
   * @return array<int, string>
   *   The documented keys, in README order.
   */
  private function documentedKeys(string $marker): array {
    $pattern = sprintf(
      '/<!-- APEX-DRIFT: %s -->\n(- .*(?:\n[ ]+\S.*)*)/',
      preg_quote($marker, '/'),
    );
    self::assertSame(
      1,
      preg_match($pattern, $this->readme, $match),
      sprintf('README has no "%s" drift marker.', $marker),
    );

    preg_match_all('/`([^`]+)`/', $match[1], $keys);
    return $keys[1];
  }

}
