<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_share\Unit\Service\Share;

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
 * Tests the page-level CSS a fixed share bar contributes.
 *
 * The defect these pin (row 30 finding B, measured on `dd.local`
 * 2026-08-15 and re-measured 2026-08-17): the bottom-bar page margin
 * used to ship from hook_page_attachments(), which can see the position
 * SETTING but not whether a bar rendered. With `bottom_bar` stored and
 * every platform unticked — the module rendering nothing anywhere — `/`
 * and `/node/153` both carried `.apex-page{padding-block-end:5.5rem}`.
 *
 * So the load-bearing assertion is not that the CSS is right; it is
 * that it travels with the bar. testNoBarMeansNoPageMargin() is the one
 * that fails if the injection ever moves back up to the page.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(ShareFixedLayoutCss::class)]
#[Group('apex_share')]
final class ShareFixedLayoutCssTest extends UnitTestCase {

  /**
   * Builds the service over a settings provider with the given values.
   *
   * @param array<string, mixed> $settings
   *   Theme settings keyed by setting name.
   *
   * @return \Drupal\apex_share\Service\Share\ShareFixedLayoutCss
   *   The service under test.
   */
  private function cssBuilder(array $settings = []): ShareFixedLayoutCss {
    $provider = $this->createMock(ThemeSettingsProvider::class);
    $provider->method('getSetting')
      ->willReturnCallback(
        static fn (string $key): mixed => $settings[$key] ?? NULL,
      );

    return new ShareFixedLayoutCss($provider);
  }

  /**
   * An inline bar asks the page for nothing.
   */
  public function testInlinePositionContributesNoCss(): void {
    $this->assertSame(
      '',
      $this->cssBuilder()->buildCss('apex_theme', 'inline', FALSE),
    );
  }

  /**
   * A bottom bar reserves space at the foot of the page.
   */
  public function testBottomBarReservesItsOwnHeight(): void {
    $css = $this->cssBuilder()->buildCss('apex_theme', 'bottom_bar', FALSE);

    $this->assertSame('.apex-page{padding-block-end:5.5rem}', $css);
  }

  /**
   * The reserved height follows the icon size setting.
   */
  public function testTheMarginFollowsTheSizeSetting(): void {
    $small = $this->cssBuilder(['share__size' => 'small'])
      ->buildCss('apex_theme', 'bottom_bar', FALSE);
    $large = $this->cssBuilder(['share__size' => 'large'])
      ->buildCss('apex_theme', 'bottom_bar', FALSE);

    $this->assertSame('.apex-page{padding-block-end:5.25rem}', $small);
    $this->assertSame('.apex-page{padding-block-end:7rem}', $large);
  }

  /**
   * A bar that hides on scroll reserves nothing.
   *
   * Holding space open for something usually absent is worse than the
   * overlap the margin exists to prevent.
   */
  public function testAScrollHidingBarReservesNothing(): void {
    $this->assertSame(
      '',
      $this->cssBuilder()->buildCss('apex_theme', 'bottom_bar', TRUE),
    );
  }

  /**
   * A float bar ships the mobile breakpoint at the configured width.
   */
  public function testFloatShipsTheConfiguredBreakpoint(): void {
    $css = $this->cssBuilder([
      'share__float_breakpoint_on' => TRUE,
      'share__float_breakpoint_value' => 900,
    ])->buildCss('apex_theme', 'float_left', FALSE);

    $this->assertStringStartsWith('@media (max-width: 900px) {', $css);
    $this->assertStringContainsString(
      '.apex-page{padding-block-end:5.5rem}',
      $css,
    );
  }

  /**
   * An out-of-range breakpoint falls back to the shipped default.
   */
  public function testAnOutOfRangeBreakpointFallsBackToTheDefault(): void {
    $css = $this->cssBuilder([
      'share__float_breakpoint_on' => TRUE,
      'share__float_breakpoint_value' => 99999,
    ])->buildCss('apex_theme', 'float_right', FALSE);

    $this->assertStringStartsWith('@media (max-width: 768px) {', $css);
  }

  /**
   * With the breakpoint toggle off, a float bar contributes nothing.
   */
  public function testFloatWithTheBreakpointOffContributesNoCss(): void {
    $css = $this->cssBuilder(['share__float_breakpoint_on' => FALSE])
      ->buildCss('apex_theme', 'float_left', FALSE);

    $this->assertSame('', $css);
  }

  /**
   * THE REGRESSION PIN: no rendered bar means no page margin.
   *
   * `bottom_bar` is stored and every platform is unticked, so
   * ShareRenderer::build() returns NULL. Nothing may reach the page —
   * not the bar, and not the 88px of space it would have needed.
   */
  public function testNoBarMeansNoPageMargin(): void {
    $build = $this->renderer([], ['share__position' => 'bottom_bar'])
      ->build('https://example.com', 'Title');

    $this->assertNull($build);
  }

  /**
   * A rendered bottom bar carries its own margin in #attached.
   *
   * The partner of the pin above: proving the margin is absent only
   * means something if the same harness can show it present.
   */
  public function testARenderedBottomBarCarriesItsMargin(): void {
    $build = $this->renderer(
      [['platform' => 'facebook', 'url' => 'https://x']],
      ['share__position' => 'bottom_bar'],
    )->build('https://example.com', 'Title');

    $this->assertIsArray($build);
    $this->assertStringContainsString(
      '.apex-page{padding-block-end:5.5rem}',
      $this->headCss($build),
    );
  }

  /**
   * An inline bar renders without asking the page for space.
   */
  public function testARenderedInlineBarCarriesNoMargin(): void {
    $build = $this->renderer(
      [['platform' => 'facebook', 'url' => 'https://x']],
      ['share__position' => 'inline'],
    )->build('https://example.com', 'Title');

    $this->assertIsArray($build);
    $this->assertStringNotContainsString(
      'padding-block-end',
      $this->headCss($build),
    );
  }

  /**
   * Builds a ShareRenderer over the given links and settings.
   *
   * @param list<array<string, mixed>> $links
   *   What ShareLinkBuilder returns — empty means no bar renders.
   * @param array<string, mixed> $settings
   *   Theme settings keyed by setting name.
   *
   * @return \Drupal\apex_share\Service\Share\ShareRenderer
   *   The renderer under test.
   */
  private function renderer(array $links, array $settings): ShareRenderer {
    $linkBuilder = $this->createMock(ShareLinkBuilderInterface::class);
    $linkBuilder->method('buildShareLinks')->willReturn($links);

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
        static fn (string $key): mixed => $settings[$key] ?? NULL,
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
   * Concatenates every inline style tag a render array attaches.
   *
   * @param array<string, mixed> $build
   *   The render array from ShareRenderer::build().
   *
   * @return string
   *   The CSS text of all html_head style tags, or an empty string.
   */
  private function headCss(array $build): string {
    $css = '';

    foreach ($build['#attached']['html_head'] ?? [] as $entry) {
      $css .= (string) ($entry[0]['#value'] ?? '');
    }

    return $css;
  }

}
