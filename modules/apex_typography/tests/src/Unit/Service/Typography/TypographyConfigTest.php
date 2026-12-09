<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_typography\Unit\Service\Typography;

use Drupal\apex\Service\Security\CssDimensionSanitizer;
use Drupal\apex_typography\Service\Typography\TypographyConfig;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Psr\Log\NullLogger;

/**
 * Tests typography config reads, defaults, and rem conversion.
 *
 * Complements the dimension-sanitization test by pinning the numeric
 * getters, the px-to-rem math, the default fallbacks, and the composed
 * getAllSettings map (including a rem-unit site-name value).
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(TypographyConfig::class)]
#[Group('apex_typography')]
final class TypographyConfigTest extends UnitTestCase {

  /**
   * The theme whose settings the service is asked for.
   */
  private const THEME = 'apex_corporate';

  /**
   * PxToRem divides by the 16px base and rounds to 4 places.
   *
   * @param float $px
   *   The pixel input.
   * @param float $expected
   *   The expected rem value.
   */
  #[DataProvider('pxToRemProvider')]
  public function testPxToRem(float $px, float $expected): void {
    $this->assertSame($expected, $this->config([])->pxToRem($px));
  }

  /**
   * Provides pixel inputs and their exact rem conversions.
   *
   * @return array<string, array{float, float}>
   *   Test cases: [px, expected rem].
   */
  public static function pxToRemProvider(): array {
    return [
      '16px is 1rem' => [16.0, 1.0],
      '24px is 1.5rem' => [24.0, 1.5],
      '8px is 0.5rem' => [8.0, 0.5],
      '10px rounds to 0.625' => [10.0, 0.625],
      '0px is 0rem' => [0.0, 0.0],
    ];
  }

  /**
   * GetLineHeight returns the stored value, or the 1.5 default.
   */
  public function testGetLineHeight(): void {
    $this->assertSame(
      1.75,
      $this->config(['typography__line_height' => '1.75'])->getLineHeight(self::THEME),
    );
    $this->assertSame(1.5, $this->config([])->getLineHeight(self::THEME));
  }

  /**
   * GetGlobalFontSize returns the numeric value, or the 16.0 default.
   */
  public function testGetGlobalFontSize(): void {
    $this->assertSame(
      18.0,
      $this->config(['typography__base_size_value' => '18'])->getGlobalFontSize(self::THEME),
    );
    $this->assertSame(16.0, $this->config([])->getGlobalFontSize(self::THEME));
  }

  /**
   * GetDateFormat returns the stored value, or the apex default.
   */
  public function testGetDateFormat(): void {
    $this->assertSame(
      'medium',
      $this->config(['typography__date_format' => 'medium'])->getDateFormat(self::THEME),
    );
    $this->assertSame('apex_date_l', $this->config([])->getDateFormat(self::THEME));
  }

  /**
   * A rem-unit site-name size is emitted verbatim with its unit.
   */
  public function testSiteNameFontSizeWithRemUnit(): void {
    $config = $this->config([
      'typography__site_name_font_size_sm' => 1.5,
      'typography__site_name_unit' => 'rem',
    ]);

    $this->assertSame('1.5rem', $config->getSiteNameFontSizeSmWithUnit(self::THEME));
  }

  /**
   * GetAllSettings composes every setting with its unit and defaults.
   */
  public function testGetAllSettings(): void {
    $config = $this->config([
      'typography__base_size_value' => 20,
      'typography__base_size_unit' => 'px',
      'typography__line_height' => '1.6',
      'typography__site_name_font_size_sm' => 1.5,
      'typography__site_name_font_size_lg' => 2,
      'typography__site_name_unit' => 'rem',
      'typography__title_font_size_sm' => 26,
      'typography__title_font_size_lg' => 40,
      'typography__title_unit' => 'px',
      'typography__date_format' => 'medium',
    ]);

    $this->assertSame(
      [
        'global_font_size' => '20px',
        'line_height' => 1.6,
        'site_name_font_size_sm' => '1.5rem',
        'site_name_font_size_lg' => '2rem',
        'title_font_size_sm' => '26px',
        'title_font_size_lg' => '40px',
        'date_format' => 'medium',
      ],
      $config->getAllSettings(self::THEME),
    );
  }

  /**
   * Builds the service over one theme's settings map.
   *
   * Any other theme answers NULL, so a read that ignored the theme it was
   * given would fall back to the defaults and fail.
   *
   * @param array<string, mixed> $map
   *   Theme-setting key => value pairs; missing keys resolve to NULL.
   *
   * @return \Drupal\apex_typography\Service\Typography\TypographyConfig
   *   The service under test.
   */
  private function config(array $map): TypographyConfig {
    $provider = $this->createMock(ThemeSettingsProvider::class);
    $provider->method('getSetting')->willReturnCallback(
      static fn(string $name, ?string $theme = NULL): mixed => $theme === self::THEME
        ? ($map[$name] ?? NULL)
        : NULL,
    );

    return new TypographyConfig(
      $provider,
      new CssDimensionSanitizer(new NullLogger()),
    );
  }

}
