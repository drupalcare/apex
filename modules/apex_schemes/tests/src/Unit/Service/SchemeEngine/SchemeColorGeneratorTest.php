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
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests the v3 scheme color generator pipeline.
 *
 * Verifies the v3 pipeline (template + mode -> resolved scheme):
 * parse -> 5 OKLCH ramps -> per-ui_group area tones -> RoleToneMapper
 * -> WCAG correction -> style-rules validation. Asserts contract
 * properties (success, completeness, hex shape, metadata) rather
 * than brittle hex equality.
 *
 * @group apex_schemes
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(SchemeColorGenerator::class)]
class SchemeColorGeneratorTest extends TestCase {

  /**
   * The generator under test.
   */
  private SchemeColorGenerator $generator;

  /**
   * Region set used by the mocked provider.
   *
   * @var array<string, array<string, string>>
   */
  private array $regions;

  /**
   * The 15 field keys.
   *
   * @var array<int, string>
   */
  private array $fieldKeys;

  /**
   * A valid v3 test template.
   *
   * @var array
   */
  private array $template;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    // Region IDs that have explicit region_overrides in the YAML so
    // every region gets a known background source.
    $this->regions = [
      'apex_page' => [
        'label' => 'Apex Page',
        'ui_group' => 'header_area',
        'role' => 'reading_area',
      ],
      'header' => [
        'label' => 'Header',
        'ui_group' => 'header_area',
        'role' => 'branding',
      ],
      'nav_primary' => [
        'label' => 'Primary Navigation',
        'ui_group' => 'header_area',
        'role' => 'navigation_bar',
      ],
      'content' => [
        'label' => 'Content',
        'ui_group' => 'content_area',
        'role' => 'reading_area',
      ],
      'sidebar_first' => [
        'label' => 'Sidebar First',
        'ui_group' => 'content_area',
        'role' => 'reading_area',
      ],
      'footer_first' => [
        'label' => 'Footer First',
        'ui_group' => 'footer_area',
        'role' => 'reading_area',
      ],
      'nav_footer' => [
        'label' => 'Footer Navigation',
        'ui_group' => 'footer_area',
        'role' => 'footer_nav',
      ],
      'copyright' => [
        'label' => 'Copyright',
        'ui_group' => 'footer_area',
        'role' => 'footer_ground',
      ],
    ];

    $regionsProvider = $this->createMock(
      RegionsProviderInterface::class,
    );
    $regionsProvider->method('getRegions')
      ->willReturn($this->regions);

    // Empty-config mock: the provider falls back to its shipped fields YAML.
    $fieldsConfig = $this->createMock(ImmutableConfig::class);
    $fieldsConfig->method('get')->willReturn(NULL);
    $configFactory = $this->createMock(ConfigFactoryInterface::class);
    $configFactory->method('get')
      ->with('apex_color.fields')
      ->willReturn($fieldsConfig);
    $fieldProvider = new ColorFieldDefinitionProvider($configFactory);
    $colorUtility = new ColorUtility();

    $parser = new SchemeTemplateParser();
    $converter = new OklchConverter();
    $rampBuilder = new OklchTonalRampBuilder($converter);

    $moduleDataDir = dirname(__DIR__, 5) . '/data';
    $roleMappings = Yaml::decode(
      (string) file_get_contents($moduleDataDir . '/role_tone_mappings.yml'),
    );
    $roleMapper = new RoleToneMapper($fieldProvider, $roleMappings);

    $styleRulesValidator = new SchemeStyleRulesValidator($colorUtility);
    $fieldDeriver = new BackgroundFirstFieldDeriver(
      $converter,
      $colorUtility,
    );

    $this->generator = new SchemeColorGenerator(
      $parser,
      $regionsProvider,
      $colorUtility,
      $rampBuilder,
      $roleMapper,
      $styleRulesValidator,
      $fieldDeriver,
      new EmptyGroundSetProvider(),
      // Real; under `GroundSet::DEFAULT`, `fadesRole()` is FALSE everywhere.
      new SchemeGradientCssService(
        $regionsProvider,
        $converter,
        $colorUtility,
        new HexColor(),
      ),
    );

    $this->fieldKeys = array_keys($fieldProvider->getFields());

    $this->template = [
      'schema_version' => 3,
      'id' => 'test-golden',
      'name' => 'Golden Test',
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
  // Pipeline success
  // =========================================================

  /**
   * Tests generation succeeds with a minimal v3 template.
   */
  public function testGenerationSucceeds(): void {
    $result = $this->generator->generate($this->template);

    self::assertTrue($result->success);
    self::assertEmpty($result->errors);
  }

  /**
   * Tests every region has all 15 fields.
   */
  public function testEveryRegionHas15Fields(): void {
    $result = $this->generator->generate($this->template);

    foreach ($this->regions as $regionId => $data) {
      if (!is_string($regionId)) {
        continue;
      }
      self::assertArrayHasKey(
        $regionId,
        $result->scheme,
        "Region '$regionId' missing from scheme.",
      );

      foreach ($this->fieldKeys as $fieldId) {
        self::assertArrayHasKey(
          $fieldId,
          $result->scheme[$regionId],
          "Field '$fieldId' missing from region '$regionId'.",
        );
        self::assertNotEmpty(
          $result->scheme[$regionId][$fieldId],
          "Field '$fieldId' in '$regionId' should not be empty.",
        );
      }
    }
  }

  /**
   * Tests every produced color value is a 6-digit hex or transparent.
   */
  public function testAllValuesAreHexOrTransparent(): void {
    $result = $this->generator->generate($this->template);

    foreach ($result->scheme as $regionId => $fields) {
      if (!is_string($regionId)) {
        continue;
      }
      foreach ($fields as $fieldId => $value) {
        if (!is_string($fieldId)) {
          continue;
        }
        if ($value === 'transparent') {
          continue;
        }
        self::assertMatchesRegularExpression(
          '/^#[0-9a-fA-F]{6}$/',
          $value,
          "'$regionId.$fieldId' must be a 6-digit hex. Got: '$value'.",
        );
      }
    }
  }

  /**
   * Tests metadata is preserved in the result.
   */
  public function testMetadataPreserved(): void {
    $result = $this->generator->generate($this->template, 'mixed');

    self::assertSame('test-golden', $result->metadata['id']);
    self::assertSame('Golden Test', $result->metadata['name']);
    self::assertSame('enterprise', $result->metadata['category']);
    self::assertSame('mixed', $result->metadata['mode']);
    self::assertSame(
      $this->template['curator']['palette'],
      $result->metadata['palette'],
    );
  }

  // =========================================================
  // Mode handling
  // =========================================================

  /**
   * Tests the three explicit modes all succeed.
   */
  public function testAllModesSucceed(): void {
    foreach (['light', 'dark', 'mixed'] as $mode) {
      $result = $this->generator->generate($this->template, $mode);
      self::assertTrue(
        $result->success,
        "Mode '$mode' should produce a successful result.",
      );
      self::assertSame($mode, $result->metadata['mode']);
    }
  }

  /**
   * Tests an unknown mode normalizes to mixed instead of failing.
   */
  public function testUnknownModeNormalizesToMixed(): void {
    $result = $this->generator->generate($this->template, 'twilight');

    self::assertTrue($result->success);
    self::assertSame('mixed', $result->metadata['mode']);
  }

  /**
   * Tests light mode and dark mode produce different content backgrounds.
   */
  public function testLightAndDarkProduceDifferentBackgrounds(): void {
    $light = $this->generator->generate($this->template, 'light');
    $dark = $this->generator->generate($this->template, 'dark');

    self::assertNotSame(
      $light->scheme['content']['background'],
      $dark->scheme['content']['background'],
    );
  }

  // =========================================================
  // WCAG correction
  // =========================================================

  /**
   * Tests WCAG-corrected schemes still meet 4.5:1 for text on bg.
   */
  public function testTextBackgroundContrastIsCorrected(): void {
    $colorUtility = new ColorUtility();
    $result = $this->generator->generate($this->template, 'mixed');

    foreach ($result->scheme as $regionId => $fields) {
      if (!is_string($regionId)) {
        continue;
      }
      $bg = $fields['background'] ?? NULL;
      $text = $fields['text'] ?? NULL;
      if (
        !is_string($bg)
        || !is_string($text)
        || $bg === 'transparent'
        || $text === 'transparent'
      ) {
        continue;
      }
      self::assertTrue(
        $colorUtility->meetsContrastRequirement($text, $bg, 4.5),
        "Region '$regionId' text ($text) on bg ($bg) below 4.5:1.",
      );
    }
  }

  // =========================================================
  // Error handling
  // =========================================================

  /**
   * Tests an empty template produces errors.
   */
  public function testInvalidTemplateErrors(): void {
    $result = $this->generator->generate([]);

    self::assertFalse($result->success);
    self::assertNotEmpty($result->errors);
    self::assertEmpty($result->scheme);
  }

  /**
   * Tests a missing palette produces errors.
   */
  public function testMissingPaletteErrors(): void {
    $template = $this->template;
    unset($template['curator']['palette']);

    $result = $this->generator->generate($template);

    self::assertFalse($result->success);
  }

  /**
   * Tests a v2 schema_version is rejected.
   */
  public function testV2TemplateRejected(): void {
    $template = $this->template;
    $template['schema_version'] = 2;

    $result = $this->generator->generate($template);

    self::assertFalse($result->success);
  }

  /**
   * Tests duplicate palette colors are rejected by the parser.
   */
  public function testDuplicatePaletteRejected(): void {
    $template = $this->template;
    $template['curator']['palette']['secondary']
      = $template['curator']['palette']['primary'];

    $result = $this->generator->generate($template);

    self::assertFalse($result->success);
  }

}
