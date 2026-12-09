<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_style\Unit\Service\Style;

use Drupal\apex\Service\RegionsProviderInterface;
use Drupal\apex\Service\Security\CssColorSanitizerInterface;
use Drupal\apex\Service\Security\CssKeywordSanitizer;
use Drupal\apex_style\ApexStyleDefaults;
use Drupal\apex_style\Service\Style\RegionStyle;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Core\Theme\ActiveTheme;
use Drupal\Core\Theme\ThemeManagerInterface;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the region-style CSS-class and border-CSS composition logic.
 *
 * Covers everything ColorSanitization does not: the alignment/valign
 * BEM class maps, the border declaration string (width/style/radius plus
 * the composite shorthand), container-selector composition, and the
 * has-non-default decision helpers.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(RegionStyle::class)]
#[Group('apex_style')]
final class RegionStyleTest extends UnitTestCase {

  /**
   * The composite border shorthand appended to every enabled container.
   */
  private const SHORTHAND = ';--apex-region-border:var(--apex-region-border-width) var(--apex-region-border-style) var(--apex-region-border-color,var(--r-border))';

  /**
   * GetContainers follows the roster, it does not restate it.
   *
   * The stub deliberately declares containers the site does not have, so a
   * hard-coded ['top', 'main', 'bottom', 'footer'] fails here.
   */
  public function testGetContainersIsDerivedFromTheRoster(): void {
    $regionsProvider = $this->createMock(RegionsProviderInterface::class);
    $regionsProvider->method('getContainerRegions')->willReturn([
      'attic' => ['attic_first'],
      'cellar' => ['cellar_first', 'cellar_second'],
    ]);

    $service = $this->serviceWithProvider($regionsProvider);

    $this->assertSame(['attic', 'cellar'], $service->getContainers());
    $this->assertSame(
      ['attic' => ['attic_first'], 'cellar' => ['cellar_first', 'cellar_second']],
      $service->getRegionsByContainer(),
    );
  }

  /**
   * GetStandaloneRegions passes the roster's answer straight through.
   */
  public function testGetStandaloneRegionsIsDerivedFromTheRoster(): void {
    $regionsProvider = $this->createMock(RegionsProviderInterface::class);
    $regionsProvider->method('getStandaloneRegions')
      ->willReturn(['porch', 'garden']);

    $service = $this->serviceWithProvider($regionsProvider);

    $this->assertSame(['porch', 'garden'], $service->getStandaloneRegions());
  }

  /**
   * GetRegionAlignment maps stored values to BEM classes.
   *
   * @param mixed $stored
   *   The stored style__{region}_align value.
   * @param string $expected
   *   The expected CSS class (empty for default/unknown).
   */
  #[DataProvider('alignmentProvider')]
  public function testGetRegionAlignment(mixed $stored, string $expected): void {
    $service = $this->service(['style__content_align' => $stored]);

    $this->assertSame($expected, $service->getRegionAlignment('content'));
  }

  /**
   * Provides alignment values and their expected BEM classes.
   *
   * @return array<string, array{mixed, string}>
   *   Test cases: [stored value, expected class].
   */
  public static function alignmentProvider(): array {
    return [
      'center' => ['region-center', 'apex-style-region-align--center'],
      'right' => ['region-right', 'apex-style-region-align--right'],
      'left is default' => ['region-left', ''],
      'unknown' => ['region-bogus', ''],
      'non-string' => [123, ''],
    ];
  }

  /**
   * GetRegionVerticalAlignment maps stored values to BEM classes.
   *
   * @param mixed $stored
   *   The stored style__{region}_valign value.
   * @param string $expected
   *   The expected CSS class (empty for default/unknown).
   */
  #[DataProvider('valignProvider')]
  public function testGetRegionVerticalAlignment(mixed $stored, string $expected): void {
    $service = $this->service(['style__content_valign' => $stored]);

    $this->assertSame($expected, $service->getRegionVerticalAlignment('content'));
  }

  /**
   * Provides vertical-alignment values and their expected BEM classes.
   *
   * @return array<string, array{mixed, string}>
   *   Test cases: [stored value, expected class].
   */
  public static function valignProvider(): array {
    return [
      'center' => ['center', 'apex-style-region-valign--center'],
      'end' => ['end', 'apex-style-region-valign--end'],
      'start is default' => ['start', ''],
      'unknown' => ['top', ''],
      'non-string' => [NULL, ''],
    ];
  }

  /**
   * GetRegionCssClasses returns the raw string, or '' when non-string.
   */
  public function testGetRegionCssClasses(): void {
    $this->assertSame(
      'promoted highlight',
      $this->service(['style__content_classes' => 'promoted highlight'])
        ->getRegionCssClasses('content'),
    );
    $this->assertSame(
      '',
      $this->service(['style__content_classes' => 42])
        ->getRegionCssClasses('content'),
    );
  }

  /**
   * BuildBorderCss composes width, style, radius, and the shorthand.
   */
  public function testBuildBorderCssComposesAllDeclarations(): void {
    $service = $this->service([
      'style__top_border_on' => TRUE,
      'style__top_border_width' => 3,
      'style__top_border_style' => 'dashed',
      'style__top_border_color' => '',
      'style__top_border_radius' => 8,
    ]);

    $expected = '#top-container{'
      . '--apex-region-border-width:3px'
      . ';--apex-region-border-style:dashed'
      . ';--apex-region-border-radius:8px'
      . self::SHORTHAND
      . '}';

    $this->assertSame($expected, $service->buildBorderCss('apex_theme'));
  }

  /**
   * Empty width and an invalid style fall back; radius 0 is omitted.
   *
   * The invalid style is a keyword genuinely off the allowlist; `none` is one
   * of the five offered keywords, not invalid.
   */
  public function testBuildBorderCssAppliesDefaults(): void {
    $service = $this->service([
      'style__main_border_on' => TRUE,
      'style__main_border_width' => '',
      'style__main_border_style' => 'wobbly',
      'style__main_border_color' => '',
      'style__main_border_radius' => 0,
    ]);

    $expected = '#main-container{'
      . '--apex-region-border-width:1px'
      . ';--apex-region-border-style:solid'
      . self::SHORTHAND
      . '}';

    $this->assertSame($expected, $service->buildBorderCss('apex_theme'));
  }

  /**
   * An unset width and style render the owner constants, not a literal.
   *
   * The default dropper clears a stored width or style equal to the default,
   * so on a saved site these keys are absent and the fallback is what
   * renders. Expected from ApexStyleDefaults, so a change to the constant
   * that the fallback does not follow fails here.
   */
  public function testAnUnsetBorderWidthAndStyleRenderTheOwnerConstants(): void {
    $service = $this->service([
      'style__main_border_on' => TRUE,
    ]);

    $expected = '#main-container{'
      . '--apex-region-border-width:' . ApexStyleDefaults::BORDER_WIDTH . 'px'
      . ';--apex-region-border-style:' . ApexStyleDefaults::BORDER_STYLE
      . self::SHORTHAND
      . '}';

    $this->assertSame($expected, $service->buildBorderCss('apex_theme'));
  }

  /**
   * Disabled containers emit no CSS at all.
   */
  public function testBuildBorderCssSkipsDisabledContainers(): void {
    $service = $this->service(['style__top_border_on' => FALSE]);

    $this->assertSame('', $service->buildBorderCss('apex_theme'));
  }

  /**
   * HasBorders reflects whether any container border is enabled.
   */
  public function testHasBorders(): void {
    $this->assertTrue(
      $this->service(['style__footer_border_on' => TRUE])->hasBorders('apex_theme'),
    );
    $this->assertFalse($this->service([])->hasBorders('apex_theme'));
  }

  /**
   * HasNonDefaultAlignment is TRUE when any grouped region has an alignment.
   */
  public function testHasNonDefaultAlignment(): void {
    $this->assertTrue(
      $this->service(['style__sidebar_first_align' => 'region-center'])
        ->hasNonDefaultAlignment(),
    );
    $this->assertFalse($this->service([])->hasNonDefaultAlignment());
  }

  /**
   * HasNonDefaultVerticalAlignment is TRUE when any grouped region has valign.
   */
  public function testHasNonDefaultVerticalAlignment(): void {
    $this->assertTrue(
      $this->service(['style__bottom_third_valign' => 'end'])
        ->hasNonDefaultVerticalAlignment(),
    );
    $this->assertFalse($this->service([])->hasNonDefaultVerticalAlignment());
  }

  /**
   * Builds a RegionStyle wired to a settings map and the apex_theme active.
   *
   * @param array<string, mixed> $map
   *   Theme-setting key => value pairs; missing keys resolve to NULL.
   *
   * @return \Drupal\apex_style\Service\Style\RegionStyle
   *   The service under test.
   */
  private function service(array $map): RegionStyle {
    $settings = $this->createMock(ThemeSettingsProvider::class);
    $settings->method('getSetting')->willReturnCallback(
      static fn(string $key, ?string $theme = NULL): mixed => $map[$key] ?? NULL,
    );

    $activeTheme = $this->createMock(ActiveTheme::class);
    $activeTheme->method('getName')->willReturn('apex_theme');
    $themeManager = $this->createMock(ThemeManagerInterface::class);
    $themeManager->method('getActiveTheme')->willReturn($activeTheme);

    // The container map comes from the canonical roster. Stub the real
    // membership: an unstubbed mock returns [] and every scan answers FALSE.
    $regionsProvider = $this->createMock(RegionsProviderInterface::class);
    $regionsProvider->method('getContainerRegions')->willReturn([
      'top' => ['top_first', 'top_second', 'top_third'],
      'main' => ['sidebar_first', 'content', 'sidebar_second'],
      'bottom' => [
        'bottom_first', 'bottom_second', 'bottom_third', 'bottom_fourth',
      ],
      'footer' => ['footer_first', 'footer_second', 'footer_third'],
    ]);

    return $this->serviceWithProvider($regionsProvider, $settings);
  }

  /**
   * Builds a RegionStyle around a caller-supplied regions provider.
   *
   * @param \Drupal\apex\Service\RegionsProviderInterface $regionsProvider
   *   The roster stub the service must derive its region sets from.
   * @param \Drupal\Core\Extension\ThemeSettingsProvider|null $settings
   *   The settings provider, or NULL for one that answers NULL to everything.
   *
   * @return \Drupal\apex_style\Service\Style\RegionStyle
   *   The service under test.
   */
  private function serviceWithProvider(
    RegionsProviderInterface $regionsProvider,
    ?ThemeSettingsProvider $settings = NULL,
  ): RegionStyle {
    if ($settings === NULL) {
      $settings = $this->createMock(ThemeSettingsProvider::class);
      $settings->method('getSetting')->willReturn(NULL);
    }

    $activeTheme = $this->createMock(ActiveTheme::class);
    $activeTheme->method('getName')->willReturn('apex_theme');
    $themeManager = $this->createMock(ThemeManagerInterface::class);
    $themeManager->method('getActiveTheme')->willReturn($activeTheme);

    return new RegionStyle(
      $themeManager,
      $regionsProvider,
      $settings,
      $this->createMock(CssColorSanitizerInterface::class),
      new CssKeywordSanitizer(),
    );
  }

}
