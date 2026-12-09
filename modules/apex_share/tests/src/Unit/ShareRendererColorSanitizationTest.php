<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_share\Unit;

use Drupal\apex\Service\Css\ApexInlineCssInjector;
use Drupal\apex\Service\Security\CssColorSanitizer;
use Drupal\apex_share\Service\Share\ShareFeatureLibraryBuilderInterface;
use Drupal\apex_share\Service\Share\ShareFixedLayoutCss;
use Drupal\apex_share\Service\Share\ShareLinkBuilderInterface;
use Drupal\apex_share\Service\Share\ShareRenderer;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Core\Theme\ActiveTheme;
use Drupal\Core\Theme\ThemeManagerInterface;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests that ShareRenderer sanitizes the custom color prop.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(ShareRenderer::class)]
#[Group('apex_share')]
final class ShareRendererColorSanitizationTest extends UnitTestCase {

  /**
   * Builds a ShareRenderer whose settings return the given custom color.
   *
   * @param string $customColor
   *   The stored share__custom_color value.
   *
   * @return \Drupal\apex_share\Service\Share\ShareRenderer
   *   The renderer under test, wired to the real color sanitizer.
   */
  private function rendererWithColor(string $customColor): ShareRenderer {
    $linkBuilder = $this->createMock(ShareLinkBuilderInterface::class);
    $linkBuilder->method('buildShareLinks')
      ->willReturn([['platform' => 'facebook', 'url' => 'https://x']]);

    $libraryBuilder = $this
      ->createMock(ShareFeatureLibraryBuilderInterface::class);
    $libraryBuilder->method('buildFeatureLibraries')->willReturn([]);

    $activeTheme = $this->createMock(ActiveTheme::class);
    $activeTheme->method('getName')->willReturn('apex_theme');
    $themeManager = $this->createMock(ThemeManagerInterface::class);
    $themeManager->method('getActiveTheme')->willReturn($activeTheme);

    $provider = $this->createMock(ThemeSettingsProvider::class);
    $provider->method('getSetting')
      ->willReturnCallback(
        static fn (string $key): mixed => match ($key) {
          'share__custom_color' => $customColor,
          default => NULL,
        },
      );

    return new ShareRenderer(
      $linkBuilder,
      $libraryBuilder,
      $themeManager,
      $provider,
      new CssColorSanitizer(),
      new ShareFixedLayoutCss($provider),
      new ApexInlineCssInjector(),
    );
  }

  /**
   * A hostile, semicolon-bearing color is omitted (prop is NULL).
   */
  public function testHostileColorIsOmitted(): void {
    $renderer = $this->rendererWithColor('#fff; background:url(evil)');

    $build = $renderer->build('https://example.com', 'Title');

    $this->assertIsArray($build);
    $this->assertNull($build['#props']['custom_color']);
  }

  /**
   * A valid hex color is passed through to the prop.
   */
  public function testValidHexColorPasses(): void {
    $renderer = $this->rendererWithColor('#3366ff');

    $build = $renderer->build('https://example.com', 'Title');

    $this->assertIsArray($build);
    $this->assertSame('#3366ff', $build['#props']['custom_color']);
  }

  /**
   * An empty setting yields a NULL prop without invoking sanitization.
   */
  public function testEmptyColorIsNull(): void {
    $renderer = $this->rendererWithColor('');

    $build = $renderer->build('https://example.com', 'Title');

    $this->assertIsArray($build);
    $this->assertNull($build['#props']['custom_color']);
  }

}
