<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_style\Unit;

use PHPUnit\Framework\Attributes\Group;
use Drupal\apex\Service\RegionsProviderInterface;
use Drupal\apex\Service\Security\CssColorSanitizer;
use Drupal\apex\Service\Security\CssKeywordSanitizer;
use Drupal\apex_style\Service\Style\RegionStyle;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Core\Theme\ThemeManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Proves the region border color sink rejects CSS-injection payloads.
 *
 * The border color originates in untrusted theme-settings config. RegionStyle
 * routes it through the canonical CssColorSanitizer before concatenating it
 * into a --apex-region-border-color custom property; a hostile value must
 * yield no declaration at all (never a broken/partial rule), while a valid
 * color passes through unchanged.
 *
 * @group apex_style
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(RegionStyle::class)]
#[Group('apex_style')]
final class RegionStyleColorSanitizationTest extends TestCase {

  /**
   * Builds the CSS for a single 'top' container with the given border color.
   *
   * @param string $color
   *   The raw (untrusted) border color value to feed the service.
   *
   * @return string
   *   The generated border CSS.
   */
  private function buildCssForColor(string $color): string {
    $settings = $this->createMock(ThemeSettingsProvider::class);
    $settings->method('getSetting')->willReturnCallback(
      static fn(string $key, ?string $theme = NULL): mixed => match ($key) {
        'style__top_border_on' => TRUE,
        'style__top_border_width' => 2,
        'style__top_border_style' => 'solid',
        'style__top_border_color' => $color,
        'style__top_border_radius' => 0,
        default => NULL,
      },
    );

    // An unstubbed provider means no containers and an empty string, which
    // would pass every "must not contain" assertion for the wrong reason.
    $regionsProvider = $this->createMock(RegionsProviderInterface::class);
    $regionsProvider->method('getContainerRegions')->willReturn([
      'top' => ['top_first', 'top_second', 'top_third'],
    ]);

    $service = new RegionStyle(
      $this->createMock(ThemeManagerInterface::class),
      $regionsProvider,
      $settings,
      new CssColorSanitizer(),
      new CssKeywordSanitizer(),
    );

    return $service->buildBorderCss('apex_theme');
  }

  /**
   * A hostile color value produces no color declaration.
   *
   * @param string $payload
   *   The injection payload stored as the border color.
   * @param string $needle
   *   A fragment of the payload that must never reach the CSS.
   */
  #[DataProvider('hostileColorProvider')]
  public function testHostileColorIsRejected(string $payload, string $needle): void {
    $css = $this->buildCssForColor($payload);

    self::assertStringNotContainsString(
      '--apex-region-border-color:',
      $css,
      'A rejected color must omit the color custom property entirely.',
    );
    self::assertStringNotContainsString(
      $needle,
      $css,
      'The injection payload must never reach the stylesheet.',
    );
    // The safe width/style declarations still render around the omission.
    self::assertStringContainsString('--apex-region-border-width:2px', $css);
  }

  /**
   * Provides CSS-injection payloads that must be blocked.
   *
   * @return array<string, array{string, string}>
   *   Test cases: [payload, forbidden needle].
   */
  public static function hostileColorProvider(): array {
    return [
      'rule breakout' => ['red;}html{display:none', 'display:none'],
      'declaration injection' => ['#000;position:fixed', 'position:fixed'],
      'url exfiltration' => ['url(javascript:alert(1))', 'url('],
      'expression' => ['expression(alert(1))', 'expression('],
    ];
  }

  /**
   * A valid color value survives sanitization and reaches the CSS.
   *
   * @param string $color
   *   A safe color value.
   */
  #[DataProvider('validColorProvider')]
  public function testValidColorIsEmitted(string $color): void {
    $css = $this->buildCssForColor($color);

    self::assertStringContainsString(
      '--apex-region-border-color:' . $color,
      $css,
      'A valid color must be emitted verbatim.',
    );
  }

  /**
   * Provides safe color values that must pass through.
   *
   * @return array<string, array{string}>
   *   Test cases.
   */
  public static function validColorProvider(): array {
    return [
      'hex' => ['#3498db'],
      'color-mix' => ['color-mix(in srgb, red, blue)'],
    ];
  }

}
