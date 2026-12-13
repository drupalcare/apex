<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_schemes\Unit\Service\SchemeEngine;

use PHPUnit\Framework\Attributes\Group;
use Drupal\apex_color\Service\Color\ColorFieldDefinitionProvider;
use Drupal\apex_schemes\Service\SchemeEngine\RoleToneMapper;
use Drupal\Component\Serialization\Yaml;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\ImmutableConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests mapping v3 5-palette tonal ramps to the 15 APEX color fields.
 *
 * @group apex_schemes
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(RoleToneMapper::class)]
#[Group('apex_schemes')]
class RoleToneMapperTest extends TestCase {

  /**
   * Tone keys produced by OklchTonalRampBuilder.
   *
   * @var array<int, string>
   */
  private const TONE_KEYS = [
    'T0', 'T5', 'T10', 'T15', 'T20', 'T25', 'T30', 'T35', 'T40',
    'T50', 'T60', 'T70', 'T80', 'T90', 'T91', 'T92', 'T93', 'T94',
    'T95', 'T96', 'T97', 'T98', 'T99', 'T100',
  ];

  /**
   * Field definition provider (real, no Drupal container).
   */
  private ColorFieldDefinitionProvider $fieldProvider;

  /**
   * Packaged YAML relative to this test (…/apex_schemes/tests/...).
   */
  private string $mappingYamlPath;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    // ColorFieldDefinitionProvider falls back to the shipped fields YAML when
    // config is empty, so an empty-config mock yields the real definitions.
    $fieldsConfig = $this->createMock(ImmutableConfig::class);
    $fieldsConfig->method('get')->willReturn(NULL);
    $configFactory = $this->createMock(ConfigFactoryInterface::class);
    $configFactory->method('get')
      ->with('apex_color.fields')
      ->willReturn($fieldsConfig);
    $this->fieldProvider = new ColorFieldDefinitionProvider($configFactory);
    $this->mappingYamlPath = dirname(__DIR__, 5) . '/data/role_tone_mappings.yml';
  }

  /**
   * Builds dummy 5-palette ramps with distinct hex per palette + tone.
   *
   * @return array<string, array<string, string>>
   *   Palette name, keyed by tone, keyed to hex.
   */
  private function samplePalettes(): array {
    $names = [
      'primary',
      'secondary',
      'accent',
      'ink_light',
      'ink_dark',
    ];
    $out = [];
    foreach ($names as $pi => $pname) {
      foreach (self::TONE_KEYS as $ti => $tone) {
        $out[$pname][$tone] = sprintf(
          '#%02x%02x%02x',
          0x10 + $pi * 0x11,
          0x20 + $ti,
          0x30 + $pi + $ti,
        );
      }
    }
    return $out;
  }

  /**
   * Loads the module's role_tone_mappings.yml as an array.
   *
   * @return array<string, mixed>
   *   The decoded role_tone_mappings.yml.
   */
  private function loadPackagedMappings(): array {
    $raw = file_get_contents($this->mappingYamlPath);
    self::assertNotFalse($raw);
    /** @var array<string, mixed> $data */
    $data = Yaml::decode((string) $raw);
    return $data;
  }

  /**
   * Tests light default uses ink_light T99 for background.
   */
  public function testLightDefaultBackgroundUsesInkLightT99(): void {
    $palettes = $this->samplePalettes();
    $mapper = new RoleToneMapper(
      $this->fieldProvider,
      $this->loadPackagedMappings(),
    );
    $fields = $mapper->mapToFields('branding', 'light', $palettes);
    self::assertSame($palettes['ink_light']['T99'], $fields['background']);
    self::assertCount(15, $fields);
  }

  /**
   * Tests dark default uses primary T20 for background.
   */
  public function testDarkDefaultBackgroundUsesPrimaryT20(): void {
    $palettes = $this->samplePalettes();
    $mapper = new RoleToneMapper(
      $this->fieldProvider,
      $this->loadPackagedMappings(),
    );
    $fields = $mapper->mapToFields('branding', 'dark', $palettes);
    self::assertSame($palettes['primary']['T20'], $fields['background']);
  }

  /**
   * Tests navigation_bar menu_link_bg matches background (inherit).
   */
  public function testNavigationBarMenuLinkBgInheritsBackground(): void {
    $palettes = $this->samplePalettes();
    $mapper = new RoleToneMapper(
      $this->fieldProvider,
      $this->loadPackagedMappings(),
    );
    $fields = $mapper->mapToFields('navigation_bar', 'light', $palettes);
    self::assertSame($fields['background'], $fields['menu_link_bg']);
  }

  /**
   * Tests footer_nav forces transparent menu backgrounds.
   */
  public function testFooterNavTransparentMenuBackgrounds(): void {
    $palettes = $this->samplePalettes();
    $mapper = new RoleToneMapper(
      $this->fieldProvider,
      $this->loadPackagedMappings(),
    );
    $fields = $mapper->mapToFields('footer_nav', 'dark', $palettes);
    self::assertSame('transparent', $fields['menu_link_bg']);
    self::assertSame('transparent', $fields['menu_link_bg_hover']);
  }

  /**
   * Tests footer_ground dark uses muted text from ink_dark T60.
   */
  public function testFooterGroundDarkTextUsesInkDarkT60(): void {
    $palettes = $this->samplePalettes();
    $mapper = new RoleToneMapper(
      $this->fieldProvider,
      $this->loadPackagedMappings(),
    );
    $fields = $mapper->mapToFields('footer_ground', 'dark', $palettes);
    self::assertSame($palettes['ink_dark']['T60'], $fields['text']);
  }

  /**
   * Tests reading_area uses transparent menu bg in light mode.
   */
  public function testReadingAreaLightTransparentMenuBg(): void {
    $palettes = $this->samplePalettes();
    $mapper = new RoleToneMapper(
      $this->fieldProvider,
      $this->loadPackagedMappings(),
    );
    $fields = $mapper->mapToFields('reading_area', 'light', $palettes);
    self::assertSame('transparent', $fields['menu_link_bg']);
  }

  /**
   * Tests per-region overrides take precedence (apex_page background).
   */
  public function testRegionOverrideTakesPrecedence(): void {
    $palettes = $this->samplePalettes();
    $mapper = new RoleToneMapper(
      $this->fieldProvider,
      $this->loadPackagedMappings(),
    );
    $fields = $mapper->mapToFields('reading_area', 'light', $palettes, 'apex_page');
    self::assertSame(
      $palettes['ink_light']['T100'],
      $fields['background'],
    );
  }

  /**
   * Tests invalid area tone throws.
   */
  public function testInvalidAreaToneThrows(): void {
    $mapper = new RoleToneMapper(
      $this->fieldProvider,
      $this->loadPackagedMappings(),
    );
    $this->expectException(\InvalidArgumentException::class);
    $mapper->mapToFields('branding', 'dim', $this->samplePalettes());
  }

  /**
   * Tests missing palette key throws.
   */
  public function testMissingPaletteThrows(): void {
    $bad = $this->samplePalettes();
    unset($bad['accent']);
    $mapper = new RoleToneMapper(
      $this->fieldProvider,
      $this->loadPackagedMappings(),
    );
    $this->expectException(\InvalidArgumentException::class);
    $mapper->mapToFields('branding', 'light', $bad);
  }

  /**
   * Tests missing ink_light palette throws (v3 vs v2 split).
   */
  public function testMissingInkLightThrows(): void {
    $bad = $this->samplePalettes();
    unset($bad['ink_light']);
    $mapper = new RoleToneMapper(
      $this->fieldProvider,
      $this->loadPackagedMappings(),
    );
    $this->expectException(\InvalidArgumentException::class);
    $mapper->mapToFields('branding', 'light', $bad);
  }

}
