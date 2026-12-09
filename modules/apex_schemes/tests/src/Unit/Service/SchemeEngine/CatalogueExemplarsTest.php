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
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Two shipped schemes, rendered in the two modes that could silently be wrong.
 *
 * Named exemplars rather than a sweep: the assertion is that `dark` and
 * `mixed` mean something, not a property every scheme has:
 *
 *   - `developer-dark` in DARK is dark end to end, and its body ink is light.
 *   - `academic-classic` in MIXED is the duo split — a light reading path
 *     with a dark nav pair and a dark footer block — and the nav pair shares
 *     one background.
 *
 * They were picked for their categories (a developer-tools scheme runs dark,
 * a university front page is the classic mixed layout); any two would do, and
 * naming them keeps the failure message readable.
 *
 * @group apex_schemes
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_schemes')]
class CatalogueExemplarsTest extends TestCase {

  /**
   * The generator under test.
   */
  private SchemeColorGenerator $generator;

  /**
   * Color math for luminance checks.
   */
  private ColorUtility $colorUtility;

  /**
   * Absolute path to the scheme_templates root.
   */
  private string $templateDir;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $apexRoot = dirname(__DIR__, 7);
    $module = dirname(__DIR__, 5);
    $this->templateDir = $module . '/scheme_templates';

    /** @var array<string, array<string, mixed>> $regions */
    $regions = Yaml::decode(
      (string) file_get_contents($apexRoot . '/config/install/apex.regions.yml'),
    )['regions'];

    $regionsProvider = $this->createMock(RegionsProviderInterface::class);
    $regionsProvider->method('getRegions')->willReturn($regions);

    $fieldsConfig = $this->createMock(ImmutableConfig::class);
    $fieldsConfig->method('get')->willReturn(NULL);
    $configFactory = $this->createMock(ConfigFactoryInterface::class);
    $configFactory->method('get')
      ->with('apex_color.fields')
      ->willReturn($fieldsConfig);
    $fieldProvider = new ColorFieldDefinitionProvider($configFactory);

    $this->colorUtility = new ColorUtility();
    $converter = new OklchConverter();
    $roleMappings = Yaml::decode(
      (string) file_get_contents($module . '/data/role_tone_mappings.yml'),
    );

    $this->generator = new SchemeColorGenerator(
      new SchemeTemplateParser(),
      $regionsProvider,
      $this->colorUtility,
      new OklchTonalRampBuilder($converter),
      new RoleToneMapper($fieldProvider, $roleMappings),
      new SchemeStyleRulesValidator($this->colorUtility),
      new BackgroundFirstFieldDeriver($converter, $this->colorUtility),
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
   * Generates one shipped template in a mode and returns its scheme.
   *
   * @param string $id
   *   Template id (file basename without extension).
   * @param string $mode
   *   Light | dark | mixed.
   *
   * @return array<string, array<string, string>>
   *   The resolved scheme.
   */
  private function generate(string $id, string $mode): array {
    // Resolve by id wherever the scheme is filed, so moving a scheme between
    // categories does not break the test that checks how it renders.
    $matches = glob($this->templateDir . '/*/' . $id . '.yml');
    self::assertNotEmpty($matches, "$id template must exist.");
    /** @var array<string, mixed> $template */
    $template = Yaml::decode((string) file_get_contents($matches[0]));
    $result = $this->generator->generate($template, $mode);
    self::assertTrue(
      $result->success,
      "$id ($mode): " . implode('; ', $result->errors),
    );
    return $result->scheme;
  }

  /**
   * Asserts a region background reads as the expected tone.
   *
   * @param array<string, array<string, string>> $scheme
   *   The resolved scheme.
   * @param string $region
   *   Region id.
   * @param string $tone
   *   Either 'light' or 'dark'.
   */
  private function assertTone(array $scheme, string $region, string $tone): void {
    self::assertSame(
      $tone,
      $this->colorUtility->detectThemeType($scheme[$region]['background']),
      "$region should read as $tone",
    );
  }

  /**
   * A dark-mode scheme is dark on every region, ink included.
   */
  public function testDarkModeIsDarkEndToEnd(): void {
    $scheme = $this->generate('developer-dark', 'dark');
    foreach (['apex_page', 'header', 'hero', 'content', 'footer_container'] as $region) {
      $this->assertTone($scheme, $region, 'dark');
    }
    // Body ink must be light on the dark canvas.
    self::assertSame(
      'light',
      $this->colorUtility->detectThemeType($scheme['content']['text']),
      'dark scheme body ink is light',
    );
  }

  /**
   * Mixed mode is a light reading path with dark chrome.
   */
  public function testMixedModeIsALightBodyWithDarkChrome(): void {
    $scheme = $this->generate('academic-classic', 'mixed');
    // Light reading path.
    foreach (['apex_page', 'header', 'content', 'top_first'] as $region) {
      $this->assertTone($scheme, $region, 'light');
    }
    // Dark chrome.
    foreach (['nav_primary', 'nav_offcanvas', 'footer_container', 'copyright'] as $region) {
      $this->assertTone($scheme, $region, 'dark');
    }
    // The nav pair shares one background.
    self::assertSame(
      $scheme['nav_primary']['background'],
      $scheme['nav_offcanvas']['background'],
      'nav pair shares one background',
    );
  }

}
