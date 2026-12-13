<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_animation\Unit;

use PHPUnit\Framework\Attributes\Group;
use Drupal\apex\Service\Css\ApexInlineCssInjectorInterface;
use Drupal\apex\Service\Security\CssColorSanitizer;
use Drupal\apex\Service\Security\CssKeywordSanitizer;
use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex_animation\Hook\ApexAnimationHooks;
use Drupal\apex_animation\Service\Animation\AnimationAttacherInterface;
use Drupal\apex_animation\Service\Animation\AnimationLibraryBuilderInterface;
use Drupal\Core\Extension\ThemeSettingsProvider;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Proves the animated border color sink rejects CSS-injection payloads.
 *
 * The animated border color originates in untrusted theme-settings config.
 * buildAnimatedBorderCss() routes it through the canonical CssColorSanitizer
 * before concatenating it into a --apex-animated-border-color custom property;
 * a hostile value must yield no color declaration (never a broken/partial
 * rule), while a valid color passes through unchanged.
 *
 * @group apex_animation
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(ApexAnimationHooks::class)]
#[Group('apex_animation')]
final class AnimatedBorderColorSanitizationTest extends TestCase {

  /**
   * Builds the animated border CSS for a 'top' region with the given color.
   *
   * @param string $color
   *   The raw (untrusted) border color value to feed the hook.
   *
   * @return string
   *   The generated CSS rule.
   */
  private function buildCssForColor(string $color): string {
    $settings = $this->createMock(ThemeSettingsProvider::class);
    $settings->method('getSetting')->willReturnCallback(
      static fn(string $key, ?string $theme = NULL): mixed => match ($key) {
        'animation__region_top_border_width' => 3,
        'animation__region_top_border_style' => 'solid',
        'animation__region_top_border_color' => $color,
        'animation__region_top_border_radius' => 0,
        default => NULL,
      },
    );

    $hooks = new ApexAnimationHooks(
      $this->createMock(AnimationAttacherInterface::class),
      $this->createMock(AnimationLibraryBuilderInterface::class),
      $this->createMock(ThemeDetectionServiceInterface::class),
      $this->createMock(ApexInlineCssInjectorInterface::class),
      $settings,
      new CssColorSanitizer(),
      new CssKeywordSanitizer(),
    );

    $method = new \ReflectionMethod($hooks, 'buildAnimatedBorderCss');

    return (string) $method->invoke($hooks, 'top', 'apex_theme');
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
      '--apex-animated-border-color:',
      $css,
      'A rejected color must omit the color custom property entirely.',
    );
    self::assertStringNotContainsString(
      $needle,
      $css,
      'The injection payload must never reach the stylesheet.',
    );
    // The safe width/style declarations still render around the omission.
    self::assertStringContainsString('--apex-animated-border-width:3px', $css);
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
      '--apex-animated-border-color:' . $color,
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
