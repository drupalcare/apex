<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_style\Unit;

use PHPUnit\Framework\Attributes\Group;
use Drupal\apex\Service\RegionsProviderInterface;
use Drupal\apex\Service\Security\CssColorSanitizer;
use Drupal\apex\Service\Security\CssKeywordSanitizer;
use Drupal\apex_style\ApexStyleDefaults;
use Drupal\apex_style\Service\Style\RegionStyle;
use Drupal\apex_style\Service\Style\RegionStyleInterface;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Core\Theme\ThemeManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Proves the container border-style sink rejects CSS-injection payloads.
 *
 * The form `<select>` is not the only writer: config import, `drush cset`,
 * migrations and REST reach the same key, and the schema `Choice` constraint
 * is no control since no mapping is `FullyValidatable`. So the guard sits at
 * render, and this test writes the hostile value straight to config. See
 * RegionStyleColorSanitizationTest for the color sink.
 *
 * @group apex_style
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(RegionStyle::class)]
#[Group('apex_style')]
final class RegionStyleKeywordSanitizationTest extends TestCase {

  /**
   * Builds the CSS for a single 'top' container with the given border style.
   *
   * @param mixed $style
   *   The raw (untrusted) border-style value to feed the service.
   *
   * @return string
   *   The generated border CSS.
   */
  private function buildCssForStyle(mixed $style): string {
    $settings = $this->createMock(ThemeSettingsProvider::class);
    $settings->method('getSetting')->willReturnCallback(
      static fn(string $key, ?string $theme = NULL): mixed => match ($key) {
        'style__top_border_on' => TRUE,
        'style__top_border_width' => 2,
        'style__top_border_style' => $style,
        'style__top_border_color' => '#3498db',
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
   * A keyword outside the offered set never reaches the stylesheet.
   *
   * @param mixed $payload
   *   The value stored as the border style.
   * @param string $needle
   *   A fragment of the payload that must never reach the stylesheet.
   */
  #[DataProvider('hostileStyleProvider')]
  public function testHostileBorderStyleIsRejected(mixed $payload, string $needle): void {
    $css = $this->buildCssForStyle($payload);

    self::assertStringNotContainsString(
      $needle,
      $css,
      'The injection payload must never reach the stylesheet.',
    );
    self::assertStringContainsString(
      '--apex-region-border-style:' . ApexStyleDefaults::BORDER_STYLE,
      $css,
      'A rejected keyword falls back to the canonical default.',
    );
  }

  /**
   * Provides border-style payloads that must be blocked.
   *
   * @return array<string, array{mixed, string}>
   *   Test cases: [payload, forbidden needle].
   */
  public static function hostileStyleProvider(): array {
    return [
      'rule breakout' => ['solid}html{display:none', 'display:none'],
      'declaration injection' => ['solid;position:fixed', 'position:fixed'],
      'comment escape' => ['solid/*', '/*'],
      'unoffered keyword' => ['groove', 'groove'],
      'non-string' => [['solid'], 'Array'],
    ];
  }

  /**
   * Every keyword the select offers renders as ITSELF, `none` included.
   *
   * A builder who picks None must not get a solid border. The `border_on`
   * checkbox switches the feature off; None draws no line while keeping the
   * width, radius and reserved space.
   *
   * @param string $style
   *   A keyword the select offers.
   */
  #[DataProvider('offeredStyleProvider')]
  public function testOfferedBorderStyleIsEmitted(string $style): void {
    self::assertStringContainsString(
      '--apex-region-border-style:' . $style . ';',
      $this->buildCssForStyle($style),
      'An offered keyword must render as itself.',
    );
  }

  /**
   * The `none` keyword reaches the stylesheet, and its shorthand stays valid.
   *
   * Control for the test above: dropping the declaration entirely would leave
   * the composite shorthand reading an undefined variable.
   */
  public function testNoneIsEmittedAndTheShorthandStillResolves(): void {
    $css = $this->buildCssForStyle('none');

    self::assertStringContainsString('--apex-region-border-style:none;', $css);
    self::assertStringNotContainsString(
      '--apex-region-border-style:' . ApexStyleDefaults::BORDER_STYLE . ';',
      $css,
      'None must not be rewritten to the default border style.',
    );
    self::assertStringContainsString(
      '--apex-region-border:var(--apex-region-border-width) '
      . 'var(--apex-region-border-style) '
      . 'var(--apex-region-border-color,var(--r-border))',
      $css,
      'The composite shorthand must still be emitted for a none border.',
    );
  }

  /**
   * Provides every keyword the border-style select offers.
   *
   * @return array<string, array{string}>
   *   Test cases.
   */
  public static function offeredStyleProvider(): array {
    $cases = [];
    foreach (RegionStyleInterface::BORDER_STYLES as $style) {
      $cases[$style] = [$style];
    }

    return $cases;
  }

}
