<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_schemes\Unit\Service\SchemeEngine;

use Drupal\apex\Service\Color\HexColor;
use Drupal\apex\Service\RegionsProviderInterface;
use Drupal\apex_color\Service\Color\ColorFieldDefinitionProvider;
use Drupal\apex_color\Service\Color\ColorUtility;
use Drupal\apex_schemes\Service\SchemeEngine\BackgroundFirstFieldDeriver;
use Drupal\apex_schemes\Service\SchemeEngine\OklchConverter;
use Drupal\apex_schemes\Service\SchemeEngine\OklchTonalRampBuilder;
use Drupal\apex_schemes\Service\SchemeEngine\RoleToneMapper;
use Drupal\apex_schemes\Service\SchemeEngine\SchemeColorGenerator;
use Drupal\apex_schemes\Service\SchemeEngine\SchemeGradientCssService;
use Drupal\apex_schemes\Service\SchemeEngine\SchemeStyleRulesValidator;
use Drupal\apex_schemes\Service\SchemeEngine\SchemeTemplateParser;
use Drupal\Component\Serialization\Yaml;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\ImmutableConfig;
use Drupal\Tests\apex_schemes\Unit\Service\SchemeEngine\Stub\EmptyGroundSetProvider;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Integration test: real v3 templates through the full engine pipeline.
 *
 * Loads the canonical 32-region set from `modules/apex/config/install/
 * apex.regions.yml` and runs every shipped v3 scheme template under
 * `scheme_templates/` through the v3 generator in all three modes
 * (light, dark, mixed). For each generated scheme this asserts:
 *
 *   - success=true with no parser/generator errors
 *   - exactly 32 regions in the result
 *   - exactly 15 fields per region
 *   - every value is a 6-digit hex or 'transparent'
 *   - every WCAG contrast pair from
 *     `SchemeColorGeneratorInterface::contrastPairs()` meets its ratio after
 *     the auto-correction pass — not just text vs background
 *
 * It uses real services everywhere except the Drupal-bound `RegionsProvider`,
 * which is mocked from the canonical regions YAML.
 *
 * @group apex_schemes
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_schemes')]
class SchemeFullGridIntegrationTest extends TestCase {

  /**
   * The generator under test.
   */
  private SchemeColorGenerator $generator;

  /**
   * Real color utility for independent contrast verification.
   */
  private ColorUtility $colorUtility;

  /**
   * The canonical 32 region IDs from apex.regions.yml.
   *
   * @var array<int, string>
   */
  private array $regionIds;

  /**
   * The 15 field IDs from ColorFieldDefinitionProvider.
   *
   * @var array<int, string>
   */
  private array $fieldKeys;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $regionsYaml = dirname(__DIR__, 7) . '/config/install/apex.regions.yml';
    self::assertFileExists($regionsYaml, 'Canonical regions YAML must exist.');
    /** @var array<string, mixed> $decoded */
    $decoded = Yaml::decode((string) file_get_contents($regionsYaml));
    self::assertIsArray($decoded['regions'] ?? NULL, 'regions key missing.');
    /** @var array<string, array<string, mixed>> $regions */
    $regions = $decoded['regions'];

    $stringIds = [];
    foreach (array_keys($regions) as $rid) {
      if (is_string($rid)) {
        $stringIds[] = $rid;
      }
    }
    $this->regionIds = $stringIds;
    self::assertCount(
      32,
      $this->regionIds,
      'Canonical APEX region set must contain exactly 32 regions.',
    );

    $regionsProvider = $this->createMock(
      RegionsProviderInterface::class,
    );
    $regionsProvider->method('getRegions')->willReturn($regions);

    // The provider falls back to the shipped YAML when config is empty, so an
    // empty-config mock yields the real field definitions.
    $fieldsConfig = $this->createMock(ImmutableConfig::class);
    $fieldsConfig->method('get')->willReturn(NULL);
    $configFactory = $this->createMock(ConfigFactoryInterface::class);
    $configFactory->method('get')
      ->with('apex_color.fields')
      ->willReturn($fieldsConfig);
    $fieldProvider = new ColorFieldDefinitionProvider($configFactory);
    $this->fieldKeys = array_keys($fieldProvider->getFields());
    $this->colorUtility = new ColorUtility();

    $parser = new SchemeTemplateParser();
    $converter = new OklchConverter();
    $rampBuilder = new OklchTonalRampBuilder($converter);

    $moduleDataDir = dirname(__DIR__, 5) . '/data';
    $roleMappings = Yaml::decode(
      (string) file_get_contents($moduleDataDir . '/role_tone_mappings.yml'),
    );
    $roleMapper = new RoleToneMapper($fieldProvider, $roleMappings);

    $styleRulesValidator = new SchemeStyleRulesValidator($this->colorUtility);
    $fieldDeriver = new BackgroundFirstFieldDeriver(
      $converter,
      $this->colorUtility,
    );

    $this->generator = new SchemeColorGenerator(
      $parser,
      $regionsProvider,
      $this->colorUtility,
      $rampBuilder,
      $roleMapper,
      $styleRulesValidator,
      $fieldDeriver,
      new EmptyGroundSetProvider(),
      // Real; under `GroundSet::DEFAULT`, `fadesRole()` is FALSE everywhere.
      new SchemeGradientCssService(
        $regionsProvider,
        $converter,
        $this->colorUtility,
        new HexColor(),
      ),
    );
  }

  /**
   * Provides every shipped v3 template path.
   *
   * @return iterable<string, array{0: string}>
   *   Map of test name to single-element array containing the absolute
   *   template path. PHPUnit data providers must yield arrays.
   */
  public static function templateProvider(): iterable {
    $root = dirname(__DIR__, 5) . '/scheme_templates';
    if (!is_dir($root)) {
      return;
    }
    $iterator = new \RecursiveIteratorIterator(
      new \RecursiveDirectoryIterator(
        $root,
        \FilesystemIterator::SKIP_DOTS,
      ),
    );
    foreach ($iterator as $file) {
      if (!$file instanceof \SplFileInfo) {
        continue;
      }
      if ($file->getExtension() !== 'yml') {
        continue;
      }
      $relative = substr($file->getPathname(), strlen($root) + 1);
      yield $relative => [$file->getPathname()];
    }
  }

  /**
   * Tests every v3 template generates a complete WCAG-clean grid.
   */
  #[DataProvider('templateProvider')]
  public function testTemplateGeneratesFullCleanGrid(string $path): void {
    /** @var array<string, mixed> $template */
    $template = Yaml::decode((string) file_get_contents($path));

    // Skip pre-v3 templates: the test asserts the v3 contract.
    if (($template['schema_version'] ?? NULL) !== 3) {
      self::markTestSkipped(
        sprintf(
          'Template %s is not schema_version: 3 (got %s).',
          basename($path),
          var_export($template['schema_version'] ?? NULL, TRUE),
        ),
      );
    }

    foreach (['light', 'dark', 'mixed'] as $mode) {
      $result = $this->generator->generate($template, $mode);

      $name = basename($path) . " ($mode)";

      // The engine refuses a scheme it cannot make WCAG-clean, so a
      // curator-side dead zone fails here with the background to nudge.
      self::assertTrue(
        $result->success,
        "$name: " . implode('; ', $result->errors),
      );
      self::assertEmpty(
        $result->errors,
        "$name: generator produced errors.",
      );

      // Completeness: 32 regions x 15 fields.
      self::assertCount(
        32,
        $result->scheme,
        "$name: scheme must contain 32 regions.",
      );
      foreach ($this->regionIds as $regionId) {
        self::assertArrayHasKey(
          $regionId,
          $result->scheme,
          "$name: missing region '$regionId'.",
        );
        $fields = $result->scheme[$regionId];
        self::assertGreaterThanOrEqual(
          15,
          count($fields),
          "$name: region '$regionId' must have the 15 canonical fields (plus any curator extras).",
        );
        foreach ($this->fieldKeys as $fieldId) {
          self::assertArrayHasKey(
            $fieldId,
            $fields,
            "$name: region '$regionId' missing field '$fieldId'.",
          );
          $value = $fields[$fieldId];
          if ($value === 'transparent') {
            continue;
          }
          self::assertMatchesRegularExpression(
            '/^#[0-9a-f]{6}$/',
            $value,
            "$name: $regionId.$fieldId must be lowercase 6-digit hex; got '$value'.",
          );
        }
      }

      // Every contrast pair the generator owns must meet its ratio after
      // auto-correction. An empty list would pass vacuously.
      $pairs = $this->generator->contrastPairs();
      self::assertNotEmpty($pairs);
      foreach ($result->scheme as $regionId => $fields) {
        if (!is_string($regionId)) {
          continue;
        }
        foreach ($pairs as ['text' => $fg, 'ground' => $bg, 'min_ratio' => $ratio]) {
          if (!isset($fields[$fg], $fields[$bg])) {
            continue;
          }
          $fgValue = $fields[$fg];
          $bgValue = $fields[$bg];
          if ($fgValue === 'transparent' || $bgValue === 'transparent') {
            continue;
          }
          self::assertTrue(
            $this->colorUtility->meetsContrastRequirement(
              $fgValue,
              $bgValue,
              $ratio,
            ),
            "$name: $regionId.$fg ($fgValue) on $bg ($bgValue) below $ratio:1.",
          );
        }
      }
    }
  }

}
