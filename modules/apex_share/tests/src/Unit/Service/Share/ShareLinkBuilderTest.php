<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_share\Unit\Service\Share;

use Drupal\apex_share\ApexShareDefaults;
use Drupal\apex_share\Service\Share\ShareLinkBuilder;
use Drupal\apex_social\Service\Platform\PlatformRegistryInterface;
use Drupal\Core\Extension\ExtensionPathResolver;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Core\Theme\ActiveTheme;
use Drupal\Core\Theme\ThemeManagerInterface;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the share-link builder's URL substitution and platform filtering.
 *
 * Uses the real config/share_urls.yml patterns (loaded via a mocked
 * extension path resolver) so the shipped URL templates are exercised.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(ShareLinkBuilder::class)]
#[Group('apex_share')]
final class ShareLinkBuilderTest extends UnitTestCase {

  /**
   * BuildShareLinks substitutes tokens and drops unknown/unregistered ids.
   */
  public function testBuildShareLinksSubstitutesTokensAndFilters(): void {
    $builder = $this->builder(
      // Registered platforms (id => registry record).
      platforms: [
        'twitter' => ['label' => 'X', 'icon' => '<svg>x</svg>', 'color' => '#000000'],
        'facebook' => ['label' => 'Facebook', 'icon' => '<svg>fb</svg>', 'color' => '#1877f2'],
      ],
      // Enabled: twitter+facebook resolve; reddit is in the YAML but not
      // registered (getPlatform null); bogus is not in the YAML at all.
      enabled: ['twitter', 'facebook', 'reddit', 'bogus'],
      newWindow: TRUE,
    );

    $pageUrl = 'https://example.com/page one';
    $pageTitle = 'Title & More';
    $links = $builder->buildShareLinks($pageUrl, $pageTitle);

    // Only the two registered + YAML-known platforms survive filtering.
    $this->assertCount(2, $links);
    $this->assertSame(['twitter', 'facebook'], array_column($links, 'platform'));

    $encodedUrl = rawurlencode($pageUrl);
    $encodedTitle = rawurlencode($pageTitle);
    $this->assertSame(
      'https://x.com/intent/tweet?url=' . $encodedUrl . '&text=' . $encodedTitle,
      $links[0]['url'],
    );
    $this->assertSame(
      'https://www.facebook.com/sharer/sharer.php?u=' . $encodedUrl,
      $links[1]['url'],
    );

    // Registry metadata is passed through.
    $this->assertSame('X', $links[0]['label']);
    // The icon comes from the registry, asked with the owner-default fill.
    $this->assertSame('<svg>x</svg>|' . ApexShareDefaults::FILL, $links[0]['svg']);

    // The brand HEX is deliberately not passed. It used to be copied out of
    // apex_social's platforms.yml, which was a second copy of a color the
    // apex_social:icons stylesheet already owns -- and the two had drifted in
    // spelling before anyone noticed. NULL makes the button component fall
    // back to var(--apex-social-{platform}), which is what its own `color`
    // prop documentation promises. Row 31 finding J.
    $this->assertNull($links[0]['color']);

    // Non-email opens in a new tab when the setting is on.
    $this->assertFalse($links[0]['is_email']);
    $this->assertTrue($links[0]['new_tab']);
  }

  /**
   * New_window off means non-email links do not open a new tab.
   */
  public function testNewWindowOff(): void {
    $builder = $this->builder(
      platforms: ['twitter' => ['label' => 'X', 'icon' => '', 'color' => '#000000']],
      enabled: ['twitter'],
      newWindow: FALSE,
    );

    $links = $builder->buildShareLinks('https://example.com', 'Hi');

    $this->assertFalse($links[0]['new_tab']);
  }

  /**
   * An unstored new-window setting reads as its owner default, not as off.
   *
   * The default dropper keeps an untouched save from storing it, and the
   * twelve verticals seed nothing, so NULL is the common case (rule 34).
   */
  public function testAnUnstoredNewWindowFollowsItsOwnerConstant(): void {
    $this->assertTrue(ApexShareDefaults::NEW_WINDOW_ON);
    $builder = $this->builder(
      platforms: ['twitter' => ['label' => 'X', 'icon' => '', 'color' => '#000000']],
      enabled: ['twitter'],
      newWindow: NULL,
    );

    $links = $builder->buildShareLinks('https://example.com', 'Hi');

    $this->assertTrue($links[0]['new_tab']);
  }

  /**
   * The stored fill reaches the registry, which picks the icon artwork.
   *
   * Share has no artwork setting of its own: as in apex_social, the fill
   * decides it (ApexSocialDefaults::FILL_ARTWORK).
   */
  public function testTheFillPicksTheIcon(): void {
    $builder = $this->builder(
      platforms: ['twitter' => ['label' => 'X', 'icon' => '<svg>x</svg>', 'color' => '#000000']],
      enabled: ['twitter'],
      newWindow: FALSE,
      fill: 'outline',
    );

    $links = $builder->buildShareLinks('https://example.com', 'Hi');

    $this->assertSame('<svg>x</svg>|outline', $links[0]['svg']);
  }

  /**
   * HasShareUrl reflects the YAML patterns.
   */
  public function testHasShareUrl(): void {
    $builder = $this->builder([], [], FALSE);

    $this->assertTrue($builder->hasShareUrl('twitter'));
    $this->assertTrue($builder->hasShareUrl('whatsapp'));
    $this->assertFalse($builder->hasShareUrl('bogus'));
  }

  /**
   * GetEnabledPlatforms drops non-string entries.
   */
  public function testGetEnabledPlatformsFiltersNonStrings(): void {
    $builder = $this->builder(
      platforms: [],
      // @phpstan-ignore-next-line — deliberately mixed to test filtering.
      enabled: ['twitter', 123, 'facebook', NULL, ''],
      newWindow: FALSE,
    );

    $this->assertSame(
      ['twitter', 'facebook', ''],
      $builder->getEnabledPlatforms(),
    );
  }

  /**
   * GetShareablePlatforms returns registered platforms that have a share URL.
   */
  public function testGetShareablePlatforms(): void {
    $builder = $this->builder(
      platforms: [
        'twitter' => ['label' => 'X', 'icon' => '', 'color' => '#000000'],
        'facebook' => ['label' => 'Facebook', 'icon' => '', 'color' => '#1877f2'],
      ],
      enabled: [],
      newWindow: FALSE,
    );

    $options = $builder->getShareablePlatforms();

    // Only registered platforms that also have a YAML pattern appear.
    $this->assertArrayHasKey('twitter', $options);
    $this->assertArrayHasKey('facebook', $options);
    $this->assertArrayNotHasKey('reddit', $options);
    $this->assertSame('X', $options['twitter']);
  }

  /**
   * Builds a ShareLinkBuilder wired to mocked dependencies.
   *
   * @param array<string, array{label: string, icon: string, color: string}> $platforms
   *   Registered platform records, keyed by id (unregistered => null).
   * @param array<int, mixed> $enabled
   *   The share__platforms_list theme-setting value.
   * @param bool|null $newWindow
   *   The share__new_window_on theme-setting value; NULL when unstored.
   * @param string|null $fill
   *   The share__fill theme-setting value; NULL when unstored.
   *
   * @return \Drupal\apex_share\Service\Share\ShareLinkBuilder
   *   The builder under test.
   */
  private function builder(array $platforms, array $enabled, ?bool $newWindow, ?string $fill = NULL): ShareLinkBuilder {
    $registry = $this->createMock(PlatformRegistryInterface::class);
    $registry->method('getPlatform')
      ->willReturnCallback(static fn(string $id): ?array => $platforms[$id] ?? NULL);
    // Echoes the fill it was asked for, so a test can see which one arrived.
    $registry->method('getIcon')
      ->willReturnCallback(static fn(string $id, string $fill): string => ($platforms[$id]['icon'] ?? '') . '|' . $fill);

    $activeTheme = $this->createMock(ActiveTheme::class);
    $activeTheme->method('getName')->willReturn('apex_theme');
    $themeManager = $this->createMock(ThemeManagerInterface::class);
    $themeManager->method('getActiveTheme')->willReturn($activeTheme);

    // Real module root so getShareUrls() loads the shipped share_urls.yml.
    $moduleRoot = dirname(__DIR__, 5);
    $pathResolver = $this->createMock(ExtensionPathResolver::class);
    $pathResolver->method('getPath')->willReturn($moduleRoot);

    $settings = $this->createMock(ThemeSettingsProvider::class);
    $settings->method('getSetting')->willReturnCallback(
      static fn(string $key): mixed => match ($key) {
        'share__platforms_list' => $enabled,
        'share__new_window_on' => $newWindow,
        'share__fill' => $fill,
        default => NULL,
      },
    );

    return new ShareLinkBuilder($registry, $themeManager, $pathResolver, $settings);
  }

}
