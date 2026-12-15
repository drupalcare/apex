<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_performance\Unit\Service\Performance;

use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex_font\Service\Font\FontDataProviderInterface;
use Drupal\apex_performance\Service\Performance\FontMetricOverridesBuilder;
use Drupal\apex_performance\Service\Performance\PerformanceSettingsReaderInterface;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the CLS-fallback @font-face metric override CSS builder.
 *
 * Pins the exact @font-face + :root output for a selected font, the
 * serif/sans-serif local() choice, and the skip paths (disabled,
 * non-apex prefix, missing metrics).
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(FontMetricOverridesBuilder::class)]
#[Group('apex_performance')]
final class FontMetricOverridesBuilderTest extends UnitTestCase {

  /**
   * When the feature is disabled the builder returns an empty string.
   */
  public function testDisabledReturnsEmpty(): void {
    $builder = $this->builder(FALSE, [], [], []);

    $this->assertSame('', $builder->buildOverrideCss());
  }

  /**
   * A sans-serif global font emits an Arial-backed fallback face + root var.
   *
   * Fixtures are unquoted numbers because that is what the data actually
   * is: all 133 shipped font YAML files write metric_overrides as bare
   * YAML scalars, so a consumer receives float|int and never string. These
   * are roboto's real values. The fixtures used quoted strings until
   * 2026-08-16, which is the shape no site has ever run.
   */
  public function testBuildsSansSerifGlobalFontFace(): void {
    $builder = $this->builder(
      TRUE,
      ['font__global' => 'apex-roboto'],
      [
        'roboto:global' => [
          'size_adjust' => 104.9,
          'ascent_override' => 92.8,
          'descent_override' => 24.4,
        ],
      ],
      ['roboto:global' => ['generic' => 'sans-serif']],
    );

    $expected = '@font-face{'
      . 'font-family:"apex-fallback-global";'
      . 'src:local("Arial");'
      . 'size-adjust:104.9%;'
      . 'ascent-override:92.8%;'
      . 'descent-override:24.4%'
      . '}'
      . ':root{--apex-font-global-fallback:"apex-fallback-global",sans-serif}';

    $this->assertSame($expected, $builder->buildOverrideCss());
  }

  /**
   * A whole-number metric renders without a trailing ".0".
   *
   * YAML gives `90` as an int and `95.0` as a float, and PHP stringifies
   * both without a decimal tail — so the emitted CSS reads `90%`, not
   * `90.0%`. Pinned because it is the one visible consequence of the
   * fixtures having been strings, and CSS treats the two as equal.
   */
  public function testWholeNumberMetricsRenderWithoutDecimalTail(): void {
    $builder = $this->builder(
      TRUE,
      ['font__global' => 'apex-alegreya-sans'],
      [
        'alegreya-sans:global' => [
          'size_adjust' => 107.4,
          'ascent_override' => 90,
          'descent_override' => 30.0,
        ],
      ],
      ['alegreya-sans:global' => ['generic' => 'sans-serif']],
    );

    $this->assertStringContainsString(
      'size-adjust:107.4%;ascent-override:90%;descent-override:30%',
      $builder->buildOverrideCss(),
    );
  }

  /**
   * A serif heading font uses a Times New Roman local() fallback.
   */
  public function testSerifGenericUsesTimesNewRoman(): void {
    $builder = $this->builder(
      TRUE,
      ['font__heading' => 'apex-lora'],
      [
        'lora:heading' => [
          'size_adjust' => '108.5',
          'ascent_override' => '95.0',
          'descent_override' => '25.0',
        ],
      ],
      ['lora:heading' => ['generic' => 'serif']],
    );

    $expected = '@font-face{'
      . 'font-family:"apex-fallback-heading";'
      . 'src:local("Times New Roman");'
      . 'size-adjust:108.5%;'
      . 'ascent-override:95.0%;'
      . 'descent-override:25.0%'
      . '}'
      . ':root{--apex-font-heading-fallback:"apex-fallback-heading",serif}';

    $this->assertSame($expected, $builder->buildOverrideCss());
  }

  /**
   * A body font chosen for headings gets the heading fallback from its data.
   *
   * The heading slot reads the heading list, then the body list
   * (FontDataProviderInterface::SLOT_LISTS), so a body font in the heading
   * slot still gets its metric-adjusted fallback.
   */
  public function testBodyFontInHeadingSlotUsesItsGlobalMetrics(): void {
    $builder = $this->builder(
      TRUE,
      ['font__heading' => 'apex-roboto'],
      [
        'roboto:global' => [
          'size_adjust' => 104.9,
          'ascent_override' => 92.8,
          'descent_override' => 24.4,
        ],
      ],
      ['roboto:global' => ['generic' => 'sans-serif']],
    );

    $expected = '@font-face{'
      . 'font-family:"apex-fallback-heading";'
      . 'src:local("Arial");'
      . 'size-adjust:104.9%;'
      . 'ascent-override:92.8%;'
      . 'descent-override:24.4%'
      . '}'
      . ':root{--apex-font-heading-fallback:"apex-fallback-heading",sans-serif}';

    $this->assertSame($expected, $builder->buildOverrideCss());
  }

  /**
   * A setting value without the apex- prefix is skipped.
   */
  public function testNonApexPrefixIsSkipped(): void {
    $builder = $this->builder(
      TRUE,
      ['font__global' => 'roboto'],
      [],
      [],
    );

    $this->assertSame('', $builder->buildOverrideCss());
  }

  /**
   * A font with no metric data contributes no @font-face.
   */
  public function testMissingMetricsIsSkipped(): void {
    $builder = $this->builder(
      TRUE,
      ['font__global' => 'apex-roboto'],
      [],
      [],
    );

    $this->assertSame('', $builder->buildOverrideCss());
  }

  /**
   * Builds the service over stubbed settings + font data.
   *
   * @param bool $enabled
   *   Whether the metric-overrides feature is enabled.
   * @param array<string, string> $settingsMap
   *   Theme-setting key => value pairs (font selections).
   * @param array<string, array{size_adjust?: float|int, ascent_override?: float|int, descent_override?: float|int}> $metrics
   *   Metric overrides keyed by "fontId:category".
   * @param array<string, array{generic: string}> $definitions
   *   Font definitions keyed by "fontId:category".
   *
   * @return \Drupal\apex_performance\Service\Performance\FontMetricOverridesBuilder
   *   The service under test.
   */
  private function builder(
    bool $enabled,
    array $settingsMap,
    array $metrics,
    array $definitions,
  ): FontMetricOverridesBuilder {
    $reader = $this->createMock(PerformanceSettingsReaderInterface::class);
    $reader->method('isFontMetricOverridesEnabled')->willReturn($enabled);

    $dataProvider = $this->createMock(FontDataProviderInterface::class);
    $dataProvider->method('getMetricOverrides')->willReturnCallback(
      static fn(string $fontId, string $category): ?array => $metrics[$fontId . ':' . $category] ?? NULL,
    );
    // Same search as FontDataProvider::resolveSlotFont(), over the fixtures:
    // the slot's lists from the one map, in order, first match wins.
    $dataProvider->method('resolveSlotFont')->willReturnCallback(
      static function (string $fontId, string $slot) use ($definitions): ?array {
        foreach (FontDataProviderInterface::SLOT_LISTS[$slot] as $category) {
          if (isset($definitions[$fontId . ':' . $category])) {
            return [
              'category' => $category,
              'definition' => $definitions[$fontId . ':' . $category],
            ];
          }
        }
        return NULL;
      },
    );

    $themeDetection = $this->createMock(ThemeDetectionServiceInterface::class);
    $themeDetection->method('getActiveThemeName')->willReturn('apex_theme');

    $settings = $this->createMock(ThemeSettingsProvider::class);
    $settings->method('getSetting')->willReturnCallback(
      static fn(string $key, ?string $theme = NULL): mixed => $settingsMap[$key] ?? NULL,
    );

    return new FontMetricOverridesBuilder(
      $reader,
      $dataProvider,
      $themeDetection,
      $settings,
    );
  }

}
