<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_region_backgrounds\Unit\Service;

use PHPUnit\Framework\Attributes\Group;
use Drupal\apex\Service\Css\ApexCssFileManagerInterface;
use Drupal\apex\Service\RegionsProviderInterface;
use Drupal\apex\Service\Security\CssUrlEscaper;
use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex_region_backgrounds\Service\RegionBackground\ImageStyleUrlResolverInterface;
use Drupal\apex_region_backgrounds\Service\RegionBackground\RegionBackgroundCssService;
use Drupal\apex_region_backgrounds\Service\RegionBackground\RegionBackgroundSettings;
use Drupal\apex_region_backgrounds\Service\RegionBackground\RegionBackgroundSettingsLoaderInterface;
use Drupal\Core\Asset\LibraryDiscoveryCollector;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests the region background CSS generator.
 *
 * The generator writes real `background-*` declarations on the region's own
 * selector, inside `@layer apex.region-backgrounds`, not the theme's
 * `--r-background*` / `--r-background-outer*` region variables:
 *
 * 1. Those variables are mode-dependent (`apex-variables-regions.css` paints
 *    Duo from `--r-background-outer*` and Mono from `--r-background*`), so
 *    setting one pair is inert in the other mode.
 * 2. The cascade ladder gives this module the last word (`apex.base` is layer
 *    3, `apex.region-backgrounds` layer 8).
 *
 * The per-region scoped `--r-bg-<region>-image` variable is still
 * emitted alongside `background-image: var(...)` so a region's image
 * stack is inspectable and cannot leak into a sibling region.
 *
 * @group apex_region_backgrounds
 */
#[CoversClass(RegionBackgroundCssService::class)]
#[Group('apex_region_backgrounds')]
final class RegionBackgroundCssServiceTest extends UnitTestCase {

  /**
   * The generated file opens the module's cascade layer.
   */
  public function testCssIsWrappedInTheModuleCascadeLayer(): void {
    $css = $this->captureCss([
      'header' => new RegionBackgroundSettings(
        regionId: 'header',
        colorHex: '#112233',
        colorOpacity: 100,
      ),
    ]);
    self::assertStringStartsWith(
      "@layer apex.region-backgrounds {\n",
      $css,
    );
    self::assertStringEndsWith("}\n", $css);
  }

  /**
   * A half-finished gradient must not blank the region.
   *
   * With the gradient toggle on but one stop, `hasGradient()` (which needs two
   * valid stops) is false; if the color predicates gated on the raw toggle all
   * three would be false and ::buildDeclarations() would reach its
   * `transparent` arm and blank the region. The color predicates therefore
   * gate on `hasGradient()`, not the toggle.
   */
  public function testAnIncompleteGradientStillPaintsTheSolidColor(): void {
    $css = $this->captureCss([
      'header' => new RegionBackgroundSettings(
        regionId: 'header',
        colorHex: '#123456',
        colorOpacity: 100,
        gradientOn: TRUE,
        gradientColor2: '',
      ),
    ]);

    self::assertStringContainsString(
      'background-color: #123456;',
      $css,
      'A gradient with only one stop blanked the region and threw away the '
      . 'solid color the site builder had already chosen.',
    );
    self::assertStringNotContainsString('linear-gradient', $css);
  }

  /**
   * A complete gradient still wins over the solid color.
   *
   * Gating on `hasGradient()` must not stop a real two-stop gradient from
   * taking the region.
   */
  public function testACompleteGradientStillOverridesTheSolidColor(): void {
    $css = $this->captureCss([
      'header' => new RegionBackgroundSettings(
        regionId: 'header',
        colorHex: '#123456',
        colorOpacity: 100,
        gradientOn: TRUE,
        gradientColor2: '#abcdef',
      ),
    ]);

    self::assertStringContainsString('linear-gradient', $css);
    self::assertStringContainsString('background-color: transparent;', $css);
    self::assertStringNotContainsString('background-color: #123456;', $css);
  }

  /**
   * A solid-color region paints background-color on its own selector.
   */
  public function testSolidColorRegionPaintsDirectly(): void {
    $settings = [
      'header' => new RegionBackgroundSettings(
        regionId: 'header',
        colorHex: '#112233',
        colorOpacity: 100,
      ),
    ];
    $css = $this->captureCss($settings);
    self::assertStringContainsString('.apex-header {', $css);
    self::assertStringContainsString('background-color: #112233;', $css);
    // No image layer, so the region explicitly clears any inherited one.
    self::assertStringContainsString('background-image: none;', $css);
    self::assertStringNotContainsString('linear-gradient', $css);
    $this->assertDoesNotWriteRegionVariables($css);
  }

  /**
   * An image region emits a scoped var, the layer stack and breakpoints.
   */
  public function testImageRegionEmitsUrlAndBreakpoints(): void {
    $settings = [
      'header' => new RegionBackgroundSettings(
        regionId: 'header',
        imageFileUri: 'public://apex-region-backgrounds/header.jpg',
        blendMode: 'multiply',
      ),
    ];
    $css = $this->captureCss(
      $settings,
      [
        'public://apex-region-backgrounds/header.jpg' => [
          'mobile' => 'https://example.test/m.jpg',
          'tablet' => 'https://example.test/t.jpg',
          'desktop' => 'https://example.test/d.jpg',
          'hd' => 'https://example.test/h.jpg',
        ],
      ],
    );
    // Image present -> the scheme's color is suppressed, not overwritten.
    self::assertStringContainsString(
      'background-color: transparent;',
      $css,
    );
    // Scoped variable, then applied on the same selector.
    self::assertStringContainsString(
      "--r-bg-header-image: url('https://example.test/m.jpg');",
      $css,
    );
    self::assertStringContainsString(
      'background-image: var(--r-bg-header-image);',
      $css,
    );
    // Mobile-first: the base rule carries the mobile URL, and each
    // breakpoint swaps only background-image.
    self::assertStringContainsString('(min-width: 48em)', $css);
    self::assertStringContainsString('(min-width: 75em)', $css);
    self::assertStringContainsString('(min-width: 120em)', $css);
    self::assertStringContainsString(
      "background-image: url('https://example.test/t.jpg');",
      $css,
    );
    self::assertStringContainsString(
      'background-blend-mode: multiply;',
      $css,
    );
    $this->assertDoesNotWriteRegionVariables($css);
  }

  /**
   * Print and forced colors clear the image on the selector that paints it.
   *
   * The guards reset `background-image` on the painting selector, not a
   * variable on :root, since the region paints it on its own selector.
   */
  public function testPrintAndForcedColorsClearThePaintedImage(): void {
    $css = $this->captureCss(
      [
        'header' => new RegionBackgroundSettings(
          regionId: 'header',
          imageFileUri: 'public://apex-region-backgrounds/header.jpg',
        ),
        'footer' => new RegionBackgroundSettings(
          regionId: 'footer',
          colorHex: '#123456',
        ),
      ],
      [
        'public://apex-region-backgrounds/header.jpg' => [
          'mobile' => 'https://example.test/m.jpg',
          'tablet' => 'https://example.test/t.jpg',
          'desktop' => 'https://example.test/d.jpg',
          'hd' => 'https://example.test/h.jpg',
        ],
      ],
    );

    $reset = "  .apex-header {\n    background-image: none;\n  }\n";
    self::assertStringContainsString("@media print {\n" . $reset . '}', $css);
    self::assertStringContainsString(
      "@media (forced-colors: active) {\n" . $reset . '}',
      $css,
    );
    // The solid-color footer paints no image, so it is not named. The
    // positive above is the control that the search could find one.
    self::assertStringNotContainsString(
      ".apex-footer {\n    background-image: none;",
      $css,
    );
    // Last in the file, so it wins over the breakpoint overrides at equal
    // specificity.
    self::assertGreaterThan(
      strrpos($css, '(min-width: 120em)'),
      strrpos($css, '@media (forced-colors: active)'),
    );
  }

  /**
   * The default blend mode is omitted, not emitted as `normal`.
   *
   * `normal` is both the CSS initial value and the theme's fallback, and the
   * whole file is regenerated on every save, so an explicit `normal` would
   * change nothing.
   */
  public function testNormalBlendModeIsOmitted(): void {
    $settings = [
      'header' => new RegionBackgroundSettings(
        regionId: 'header',
        imageFileUri: 'public://apex-region-backgrounds/blend.jpg',
      ),
    ];
    $css = $this->captureCss(
      $settings,
      [
        'public://apex-region-backgrounds/blend.jpg' => [
          'mobile' => 'https://example.test/m.jpg',
          'tablet' => 'https://example.test/t.jpg',
          'desktop' => 'https://example.test/d.jpg',
          'hd' => 'https://example.test/h.jpg',
        ],
      ],
    );
    self::assertStringContainsString(
      'background-image: var(--r-bg-header-image);',
      $css,
    );
    self::assertStringNotContainsString('blend-mode', $css);
  }

  /**
   * Region `apex_page` paints on `.apex-page`, dropping the `apex_` prefix.
   *
   * Every region paints the same way on its own selector, but `apex_page`
   * keeps a distinct variable namespace (`--r-bg-page`, not
   * `--r-bg-apex-page`).
   */
  public function testApexPagePaintsOnItsOwnSelector(): void {
    $settings = [
      'apex_page' => new RegionBackgroundSettings(
        regionId: 'apex_page',
        colorHex: '#ffffff',
        colorOpacity: 100,
      ),
    ];
    $css = $this->captureCss($settings);
    self::assertStringContainsString('.apex-page {', $css);
    self::assertStringContainsString('background-color: #ffffff;', $css);
    self::assertStringContainsString('background-image: none;', $css);
    self::assertStringNotContainsString('--r-bg-apex-page', $css);
    $this->assertDoesNotWriteRegionVariables($css);
  }

  /**
   * An image region scopes its variable to that region only.
   */
  public function testEachRegionGetsItsOwnScopedVariable(): void {
    $settings = [
      'hero' => new RegionBackgroundSettings(
        regionId: 'hero',
        imageFileUri: 'public://apex-region-backgrounds/hero.jpg',
      ),
      'main_container' => new RegionBackgroundSettings(
        regionId: 'main_container',
        imageFileUri: 'public://apex-region-backgrounds/main.jpg',
      ),
    ];
    $css = $this->captureCss(
      $settings,
      [
        'public://apex-region-backgrounds/hero.jpg' => [
          'mobile' => 'https://example.test/hero.jpg',
        ],
        'public://apex-region-backgrounds/main.jpg' => [
          'mobile' => 'https://example.test/main.jpg',
        ],
      ],
    );
    self::assertStringContainsString(
      "--r-bg-hero-image: url('https://example.test/hero.jpg');",
      $css,
    );
    self::assertStringContainsString(
      "--r-bg-main-container-image: url('https://example.test/main.jpg');",
      $css,
    );
  }

  /**
   * Gradient + image emits 2 layers (color absorbed into gradient).
   */
  public function testGradientPlusImageStack(): void {
    $settings = [
      'hero' => new RegionBackgroundSettings(
        regionId: 'hero',
        colorHex: '#ff0000',
        colorOpacity: 80,
        gradientOn: TRUE,
        gradientAngle: 90,
        gradientColor2: '#0000ff',
        gradientOpacity2: 80,
        imageFileUri: 'public://apex-region-backgrounds/stack.jpg',
      ),
    ];
    $css = $this->captureCss(
      $settings,
      [
        'public://apex-region-backgrounds/stack.jpg' => [
          'mobile' => 'https://example.test/x.jpg',
          'tablet' => 'https://example.test/x.jpg',
          'desktop' => 'https://example.test/x.jpg',
          'hd' => 'https://example.test/x.jpg',
        ],
      ],
    );
    // Two layers: gradient first, image url second.
    self::assertMatchesRegularExpression(
      '/linear-gradient\(90deg, rgba\(255, 0, 0[^)]+\), '
      . 'rgba\(0, 0, 255[^)]+\)\), url/',
      $css,
    );
    // The size / position / repeat stacks must have one entry per
    // layer, in the same order, or the browser pairs them wrongly.
    self::assertStringContainsString('background-size: auto, cover;', $css);
    self::assertStringContainsString(
      'background-position: 0% 0%, 50% 50%;',
      $css,
    );
    self::assertStringContainsString(
      'background-repeat: no-repeat, no-repeat;',
      $css,
    );
  }

  /**
   * A gradient region clears the color slot it is painting over.
   *
   * This layer owns the region background (precedence: background settings,
   * region colors, color scheme), but the ladder ranks it last only for
   * properties this file declares. A gradient must therefore declare a
   * `background-color`, or apex.base's `background-color: var(--r-background)`
   * shows through any alpha stop.
   */
  public function testGradientClearsTheSchemeColor(): void {
    $css = $this->captureCss([
      'header' => new RegionBackgroundSettings(
        regionId: 'header',
        colorHex: '#112233',
        colorOpacity: 100,
        gradientOn: TRUE,
        gradientColor2: '#445566',
        gradientOpacity2: 100,
      ),
    ]);

    self::assertStringContainsString('background-color: transparent;', $css);
    self::assertStringContainsString('linear-gradient', $css);
  }

  /**
   * A gradient region clears the Duo inner layer that would cover it.
   *
   * The Duo inner rule in apex_theme `apex-variables-regions.css` paints
   * `.apex-page--duo .apex-container > .apex-container__inner` with an opaque
   * `background-color: var(--r-background)` that would cover the gradient;
   * Mono has no inner paint.
   *
   * The property is set, not `--r-background: transparent`: the variable would
   * hand `rgba(0, 0, 0, 0)` to every descendant's `--r-background`, and would
   * fail ::assertDoesNotWriteRegionVariables().
   */
  public function testAGradientRegionClearsTheDuoInnerLayer(): void {
    $css = $this->captureCss([
      'header' => new RegionBackgroundSettings(
        regionId: 'header',
        colorHex: '#112233',
        colorOpacity: 100,
        gradientOn: TRUE,
        gradientColor2: '#445566',
        gradientOpacity2: 100,
      ),
    ]);

    self::assertStringContainsString(
      ".apex-header > .apex-container__inner {\n  background-color: transparent;\n}",
      $css,
      'A gradient region must clear the Duo inner layer, or the gradient is '
      . 'painted and then covered by it.',
    );
    $this->assertDoesNotWriteRegionVariables($css);
  }

  /**
   * An uploaded image clears the Duo inner layer too.
   *
   * Same covering, same fix: the image lands on the shell and Duo's inner
   * paints over it.
   */
  public function testAnImageRegionClearsTheDuoInnerLayer(): void {
    $css = $this->captureCss(
      [
        'hero' => new RegionBackgroundSettings(
          regionId: 'hero',
          imageFileUri: 'public://apex-region-backgrounds/hero.jpg',
        ),
      ],
      [
        'public://apex-region-backgrounds/hero.jpg' => [
          'mobile' => 'https://example.test/hero.jpg',
        ],
      ],
    );

    self::assertStringContainsString(
      ".apex-hero > .apex-container__inner {\n  background-color: transparent;\n}",
      $css,
    );
  }

  /**
   * The page root and a plain solid color do NOT clear the inner layer.
   *
   * The negative control. `apex_page` is the cascade root with no shell/inner
   * pair, and a solid color is not covered by the inner (Duo's inner paints
   * the same scheme color), so clearing it would remove the Duo framing.
   */
  public function testTheInnerLayerIsClearedOnlyWhereSomethingWouldCoverIt(): void {
    $page = $this->captureCss([
      'apex_page' => new RegionBackgroundSettings(
        regionId: 'apex_page',
        colorHex: '#ffffff',
        colorOpacity: 100,
        gradientOn: TRUE,
        gradientColor2: '#eeeeee',
        gradientOpacity2: 100,
      ),
    ]);
    self::assertStringNotContainsString('.apex-container__inner', $page);

    $solid = $this->captureCss([
      'header' => new RegionBackgroundSettings(
        regionId: 'header',
        colorHex: '#112233',
        colorOpacity: 100,
      ),
    ]);
    self::assertStringNotContainsString('.apex-container__inner', $solid);
  }

  /**
   * A semi-transparent color clears the scheme color rather than tinting it.
   *
   * Opacity below 100 fails hasSolidColor(), so the color slot must still be
   * cleared; the overlay then sits over nothing and looks the same on every
   * scheme.
   */
  public function testColorOverlayClearsTheSchemeColor(): void {
    $css = $this->captureCss([
      'header' => new RegionBackgroundSettings(
        regionId: 'header',
        colorHex: '#112233',
        colorOpacity: 40,
      ),
    ]);

    self::assertStringContainsString('background-color: transparent;', $css);
    self::assertStringNotContainsString('background-color: #112233;', $css);
  }

  /**
   * An uploaded image still beats a solid color set on the same region.
   *
   * Ordering inside this module: the image arm is tested first, or an opaque
   * color would paint behind the image.
   */
  public function testImageBeatsSolidColorOnTheSameRegion(): void {
    $css = $this->captureCss(
      [
        'header' => new RegionBackgroundSettings(
          regionId: 'header',
          colorHex: '#112233',
          colorOpacity: 100,
          imageFileUri: 'public://apex-region-backgrounds/x.jpg',
        ),
      ],
      [
        'public://apex-region-backgrounds/x.jpg' => [
          'mobile' => 'https://example.test/x.jpg',
          'tablet' => 'https://example.test/x.jpg',
          'desktop' => 'https://example.test/x.jpg',
          'hd' => 'https://example.test/x.jpg',
        ],
      ],
    );

    self::assertStringContainsString('background-color: transparent;', $css);
    self::assertStringNotContainsString('background-color: #112233;', $css);
  }

  /**
   * An empty settings set produces no file (empty CSS).
   */
  public function testEmptySettingsWritesNothing(): void {
    $settings = [
      'header' => new RegionBackgroundSettings(regionId: 'header'),
    ];
    $css = $this->captureCss($settings);
    self::assertSame('', $css);
  }

  /**
   * Asserts the CSS does not write the theme's region variables.
   *
   * The generator paints properties directly; writing `--r-background*`
   * or `--r-background-outer*` would put a second author on variables
   * the scheme engine owns, and would only paint in one of the two
   * Mono/Duo modes.
   *
   * @param string $css
   *   The generated CSS.
   */
  private function assertDoesNotWriteRegionVariables(string $css): void {
    self::assertStringNotContainsString('--r-background-outer', $css);
    self::assertStringNotContainsString('--r-background:', $css);
    self::assertStringNotContainsString('--r-background-image', $css);
  }

  /**
   * Runs regenerate() and returns the CSS payload that would be saved.
   *
   * @param array<string, \Drupal\apex_region_backgrounds\Service\RegionBackground\RegionBackgroundSettings> $settings
   *   Region settings map returned by the mocked loader.
   * @param array<string, array<string, string>> $styleUrls
   *   File URI → breakpoint URL set returned by the mocked resolver.
   *
   * @return string
   *   The CSS content passed to FileSystem::saveData, or '' when
   *   regenerate() wrote nothing.
   */
  private function captureCss(
    array $settings,
    array $styleUrls = [],
  ): string {
    $captured = '';

    $themeDetection = $this->createMock(
      ThemeDetectionServiceInterface::class,
    );
    $themeDetection->method('isApexTheme')->willReturn(TRUE);
    $themeDetection->method('isApexBasedTheme')->willReturn(TRUE);
    $themeDetection->method('getActiveThemeName')->willReturn('apex_theme');

    $regionsProvider = $this->createMock(RegionsProviderInterface::class);
    $regionsProvider->method('getRegionSelector')->willReturnCallback(
      static fn (string $id): string => match ($id) {
        'apex_page' => '.apex-page',
        'header' => '.apex-header',
        'hero' => '.apex-hero',
        default => '.apex-' . str_replace('_', '-', $id),
      },
    );

    $loader = $this->createMock(
      RegionBackgroundSettingsLoaderInterface::class,
    );
    $loader->method('loadAll')->willReturn($settings);

    $imageStyleResolver = $this->createMock(
      ImageStyleUrlResolverInterface::class,
    );
    $imageStyleResolver->method('resolve')->willReturnCallback(
      static function (string $fileUri) use ($styleUrls): ?array {
        return $styleUrls[$fileUri] ?? NULL;
      },
    );

    $libraryDiscovery = $this->createMock(
      LibraryDiscoveryCollector::class,
    );

    // The manager owns writing, so the CSS is captured where it is handed
    // over. getUri() returns NULL: no generated file exists in a unit test,
    // the state ::delete() is exercised against when no CSS is produced.
    $cssFileManager = $this->createMock(
      ApexCssFileManagerInterface::class,
    );
    $cssFileManager->method('getUri')->willReturn(NULL);
    $cssFileManager->method('write')->willReturnCallback(
      static function (string $baseUri, string $css) use (&$captured): string {
        $captured = $css;
        return $baseUri;
      },
    );

    $service = new RegionBackgroundCssService(
      $themeDetection,
      $regionsProvider,
      $loader,
      $imageStyleResolver,
      $libraryDiscovery,
      $cssFileManager,
      new CssUrlEscaper(),
    );
    $service->regenerate(TRUE, 'apex_theme');
    return $captured;
  }

}
