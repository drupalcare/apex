<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_schemes\Unit\Service\SchemeEngine;

use PHPUnit\Framework\Attributes\Group;
use Drupal\apex\Service\Color\HexColor;
use Drupal\apex\Service\RegionsProviderInterface;
use Drupal\apex_color\Service\Color\ColorUtility;
use Drupal\apex_schemes\GroundSet;
use Drupal\apex_schemes\Service\SchemeEngine\OklchConverter;
use Drupal\apex_schemes\Service\SchemeEngine\SchemeGradientCssService;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The gradient ground set paints a region's own color as a fade.
 *
 * Every region keeps the ground the engine resolved, and this writes it a
 * second time as a two-stop fade whose second stop is the first stepped in
 * OKLCH lightness, so no new color enters. The fade follows whatever
 * grounds `GroundSetProvider` resolved (Gradient uses the tinted grounds).
 *
 * The grammar, measured from the fifty hand-built Solo schemes:
 * - canvas and navigation never fade; the header fades at 0deg;
 * - content bands fade at 45deg, starting from the darker end;
 * - short bars (copyright, breadcrumb, utility strips) run at 180deg;
 * - adjacent stops sit a median 0.058 okL apart on a band, 0.030 on a bar.
 *
 * The fade must be subtle: one anyone notices as a gradient is the failure.
 *
 * It paints through the same channel as apex_region_backgrounds
 * (`--r-bg-<region>-image`), in layer `apex.schemes` below that module's
 * `apex.region-backgrounds`, so a hand-set background wins by the cascade.
 *
 * @group apex_schemes
 */
#[CoversClass(SchemeGradientCssService::class)]
#[Group('apex_schemes')]
final class SchemeGradientCssServiceTest extends UnitTestCase {

  /**
   * Any ground set but Gradient emits nothing at all.
   *
   * The other four options must leave the stylesheet byte-identical.
   */
  public function testEveryOtherGroundSetEmitsNothing(): void {
    $service = $this->service();
    $scheme = ['hero' => ['background' => '#eff3f6']];

    foreach ([GroundSet::Neutral, GroundSet::Tinted, GroundSet::Saturated, GroundSet::Random] as $set) {
      self::assertSame(
        '',
        $service->render($scheme, $set),
        $set->value . ' must emit no gradient CSS.',
      );
    }
  }

  /**
   * A band paints its own color as a 45deg fade, darker end first.
   */
  public function testABandFadesAtFortyFiveDegreesFromTheDarkerEnd(): void {
    $css = $this->service()->render(
      ['hero' => ['background' => '#eff3f6']],
      GroundSet::Gradient,
    );

    self::assertStringContainsString('--r-bg-hero-image: linear-gradient(45deg,', $css);
    self::assertStringContainsString('background-image: var(--r-bg-hero-image);', $css);

    // The region's own color is one end of the fade, never replaced.
    self::assertStringContainsString('#eff3f6', $css);

    // Darker end first: on a light ground the stepped stop leads.
    $stops = $this->stopsOf($css, 'hero');
    self::assertCount(2, $stops);
    self::assertNotSame(
      '#eff3f6',
      $stops[0],
      'A band starts from its darker end, so the stepped stop leads.',
    );
    self::assertSame('#eff3f6', $stops[1]);
  }

  /**
   * A short bar runs vertically, at the bar distance.
   */
  public function testABarFadesVerticallyAndMoreTightly(): void {
    $css = $this->service()->render(
      ['copyright' => ['background' => '#2b2c2f']],
      GroundSet::Gradient,
    );

    self::assertStringContainsString('--r-bg-copyright-image: linear-gradient(180deg,', $css);

    // 0.030 okL apart against a band's 0.058.
    $stops = $this->stopsOf($css, 'copyright');
    $distance = abs(
      $this->lightness($stops[0]) - $this->lightness($stops[1]),
    );
    self::assertGreaterThan(0.015, $distance);
    self::assertLessThan(0.045, $distance);
  }

  /**
   * The header fades at 0deg, upward, on the strip step.
   *
   * 0deg runs the fade upward. It takes the bar step (0.030 okL), not the
   * band step, because the header is a short wide strip.
   */
  public function testTheHeaderFadesUpwardOnTheStripStep(): void {
    $css = $this->service()->render(
      ['header' => ['background' => '#eff0f3']],
      GroundSet::Gradient,
    );

    self::assertStringContainsString(
      '--r-bg-header-image: linear-gradient(0deg,',
      $css,
      'The header must fade, and at 0deg so the fade runs upward.',
    );
    self::assertStringContainsString(
      '.apex-header > .apex-container__inner',
      $css,
      'The inner wrapper must be cleared, or it covers the fade.',
    );

    $stops = $this->stopsOf($css, 'header');
    $distance = abs(
      $this->lightness($stops[0]) - $this->lightness($stops[1]),
    );
    self::assertGreaterThan(0.015, $distance, 'A bar step, not nothing.');
    self::assertLessThan(0.045, $distance, 'A bar step, not a band step.');
  }

  /**
   * A step that cannot move emits no fade at all.
   *
   * A stop that quantizes back to the ground's own hex would emit a fade
   * painting nothing. Pure black cannot step, so it must stay flat; a
   * mid-tone ground must still fade, or the guard has switched gradients off.
   */
  public function testAGroundThatCannotStepDoesNotFade(): void {
    $black = $this->service()->render(
      ['header' => ['background' => '#000000']],
      GroundSet::Gradient,
    );
    self::assertStringNotContainsString(
      'linear-gradient',
      $black,
      'A ground that cannot step must stay flat, not emit a fade '
      . 'between a color and itself.',
    );

    $midTone = $this->service()->render(
      ['header' => ['background' => '#8a8f94']],
      GroundSet::Gradient,
    );
    self::assertStringContainsString(
      'linear-gradient',
      $midTone,
      'A ground that CAN step must still fade — otherwise the guard has '
      . 'simply switched gradients off.',
    );
  }

  /**
   * The canvas and navigation never fade.
   *
   * The negative control: a service that gradients everything would pass
   * every assertion above.
   */
  public function testChromeAndTheCanvasStayFlat(): void {
    $css = $this->service()->render(
      [
        'apex_page' => ['background' => '#f9f9f9'],
        'nav_primary' => ['background' => '#333537'],
        'nav_offcanvas' => ['background' => '#333537'],
      ],
      GroundSet::Gradient,
    );

    self::assertSame('', $css, 'The canvas and navigation must stay flat.');
  }

  /**
   * A faded region clears the Duo inner layer that would cover it.
   *
   * The theme paints `.apex-page--duo .apex-container > .apex-container__inner`
   * opaquely over the shell, so the fade needs the same clear.
   */
  public function testAFadedRegionClearsTheDuoInnerLayer(): void {
    $css = $this->service()->render(
      ['hero' => ['background' => '#eff3f6']],
      GroundSet::Gradient,
    );

    self::assertStringContainsString(
      ".apex-hero > .apex-container__inner {\n  background-color: transparent;\n}",
      $css,
    );
  }

  /**
   * A region with no resolved background is skipped, not guessed at.
   */
  public function testARegionWithoutABackgroundIsSkipped(): void {
    $css = $this->service()->render(
      ['hero' => ['text' => '#383c49']],
      GroundSet::Gradient,
    );

    self::assertSame('', $css);
  }

  /**
   * The fade is emitted INSIDE the scheme layer, never bare.
   *
   * Both callers append this output after `RegionVariableCssRenderer` has
   * closed its `@layer apex.schemes` block. Bare rules would be un-layered
   * and beat every layered rule, overriding a hand-set region background.
   * Wrapping here fixes both call sites; same-named layer blocks merge.
   */
  public function testTheFadeIsEmittedInsideTheSchemeLayer(): void {
    $css = $this->service()->render(
      ['hero' => ['background' => '#eff3f6']],
      GroundSet::Gradient,
    );

    self::assertStringStartsWith("@layer apex.schemes {\n", $css);
    self::assertStringEndsWith("\n}\n", $css);

    // Exactly one layer block, so the wrap can never be emitted twice.
    self::assertSame(1, substr_count($css, '@layer'));

    // A wrapper around nothing would satisfy the above.
    self::assertStringContainsString('--r-bg-hero-image: linear-gradient(', $css);
  }

  /**
   * An empty render stays empty — no bare layer block.
   *
   * Negative control for the wrap: an unconditional wrap would emit an
   * empty `@layer apex.schemes` block.
   */
  public function testAnEmptyRenderEmitsNoLayerBlock(): void {
    $css = $this->service()->render(
      ['apex_page' => ['background' => '#f9f9f9']],
      GroundSet::Gradient,
    );

    self::assertSame('', $css);
  }

  /**
   * The fade stands down where a background image must not paint.
   *
   * Like apex_region_backgrounds, the image is suppressed in `print` and
   * `forced-colors: active`. `prefers-contrast: more` also gets flat grounds,
   * since a fade moves the ground away from the color the foregrounds were
   * solved against. No `prefers-reduced-motion` block: nothing animates.
   * Scoped to the painted selectors, never `:root`, which would reach regions
   * this service never touched.
   */
  public function testTheFadeStandsDownForPrintAndForcedColors(): void {
    $css = $this->service()->render(
      ['hero' => ['background' => '#eff3f6']],
      GroundSet::Gradient,
    );

    foreach (['print', '(forced-colors: active)', '(prefers-contrast: more)'] as $query) {
      self::assertStringContainsString(
        '@media ' . $query,
        $css,
        'The fade must stand down for ' . $query . '.',
      );
    }

    // Suppressed on the region, not on the document.
    self::assertStringNotContainsString(':root', $css);

    // And it really suppresses: every degradation block turns the image off.
    self::assertSame(3, substr_count($css, 'background-image: none;'));

    // Nothing animates here, so no reduced-motion block claims otherwise.
    self::assertStringNotContainsString('prefers-reduced-motion', $css);
  }

  /**
   * Neither end of a fade drops a foreground below WCAG AA.
   *
   * The engine solves foregrounds to exactly 4.5:1 against the resolved
   * ground (`CONTRAST_PAIRS`, `BackgroundFirstFieldDeriver::MIN_CONTRAST`),
   * so stepping a light ground darker would drop them below AA. The step
   * shortens; foregrounds are never moved. The ratio is computed here from
   * the WCAG formula, not by the service's own collaborator.
   */
  public function testNeitherStopBreaksTheContrastTheEngineSolved(): void {
    // A light ground with foregrounds exactly on the AA threshold.
    $ground = '#eff3f6';
    $scheme = [
      'hero' => [
        'background' => $ground,
        'text' => $this->atRatio($ground, 4.5),
        'heading' => $this->atRatio($ground, 4.6),
        'link' => $this->atRatio($ground, 4.5),
      ],
    ];

    $css = $this->service()->render($scheme, GroundSet::Gradient);

    // Either it fades and both stops clear AA, or it stays flat: with no
    // headroom, even a 1% darker ground drops text below 4.5:1.
    if ($css === '') {
      $this->addToAssertionCount(1);
      return;
    }

    $stops = $this->stopsOf($css, 'hero');
    self::assertCount(2, $stops);

    foreach (['text', 'heading', 'link'] as $field) {
      foreach ($stops as $stop) {
        self::assertGreaterThanOrEqual(
          4.5,
          round($this->ratio($scheme['hero'][$field], $stop), 2),
          sprintf('%s must clear AA against stop %s.', $field, $stop),
        );
      }
    }
  }

  /**
   * A region with headroom still fades, so the clamp is not a blanket off.
   *
   * Control for the test above: a clamp refusing every region would satisfy
   * its disjunction while disabling the feature.
   */
  public function testARegionWithContrastHeadroomStillFades(): void {
    $css = $this->service()->render(
      [
        'hero' => [
          'background' => '#eff3f6',
          'text' => '#1a1a1a',
          'heading' => '#101010',
          'link' => '#222222',
        ],
      ],
      GroundSet::Gradient,
    );

    $stops = $this->stopsOf($css, 'hero');
    self::assertCount(2, $stops, 'Headroom must still produce a fade.');

    foreach (['#1a1a1a', '#101010', '#222222'] as $fg) {
      foreach ($stops as $stop) {
        self::assertGreaterThanOrEqual(
          4.5,
          round($this->ratio($fg, $stop), 2),
        );
      }
    }
  }

  /**
   * A gray at a given contrast ratio against a light ground.
   *
   * @param string $background
   *   The ground.
   * @param float $target
   *   The ratio to hit.
   *
   * @return string
   *   A hex foreground at approximately that ratio.
   */
  private function atRatio(string $background, float $target): string {
    $bg = $this->relativeLuminance($background);
    $wanted = ($bg + 0.05) / $target - 0.05;

    // Solve the gray channel whose relative luminance is $wanted.
    $best = '#000000';
    for ($v = 0; $v <= 255; $v++) {
      $hex = sprintf('#%02x%02x%02x', $v, $v, $v);
      if ($this->relativeLuminance($hex) >= $wanted) {
        $best = sprintf('#%02x%02x%02x', max(0, $v - 1), max(0, $v - 1), max(0, $v - 1));
        break;
      }
    }

    return $best;
  }

  /**
   * WCAG contrast ratio between two hex colors.
   *
   * @param string $a
   *   First color.
   * @param string $b
   *   Second color.
   *
   * @return float
   *   The ratio, 1.0 to 21.0.
   */
  private function ratio(string $a, string $b): float {
    $la = $this->relativeLuminance($a);
    $lb = $this->relativeLuminance($b);

    return (max($la, $lb) + 0.05) / (min($la, $lb) + 0.05);
  }

  /**
   * WCAG relative luminance of a hex color.
   *
   * @param string $hex
   *   The color.
   *
   * @return float
   *   Relative luminance, 0.0 to 1.0.
   */
  private function relativeLuminance(string $hex): float {
    $parts = sscanf($hex, '#%02x%02x%02x');
    $channels = [];
    foreach ([$parts[0] ?? 0, $parts[1] ?? 0, $parts[2] ?? 0] as $raw) {
      $c = ((int) $raw) / 255;
      $channels[] = $c <= 0.03928
        ? $c / 12.92
        : (($c + 0.055) / 1.055) ** 2.4;
    }

    return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
  }

  /**
   * The service under test.
   *
   * The regions provider mock answers like the real one (roles from
   * getRegions(), shell-plus-inner selectors).
   *
   * @return \Drupal\apex_schemes\Service\SchemeEngine\SchemeGradientCssService
   *   The service.
   */
  private function service(): SchemeGradientCssService {
    $roles = [
      'apex_page' => 'cascade_root',
      'nav_primary' => 'navigation_bar',
      'nav_offcanvas' => 'navigation_bar',
      'header' => 'branding',
      'hero' => 'showcase',
      'copyright' => 'footer_ground',
      'breadcrumb' => 'utility',
      'main_container' => 'container_wrap',
    ];

    // The real provider exposes the role inside getRegions(), keyed by id.
    $definitions = [];
    foreach ($roles as $id => $role) {
      $definitions[$id] = ['role' => $role];
    }

    $provider = $this->createMock(RegionsProviderInterface::class);
    $provider->method('getRegions')->willReturn($definitions);
    $provider->method('getRegionSelector')->willReturnCallback(
      static fn (string $id): string => '.apex-' . str_replace('_', '-', $id),
    );
    $provider->method('buildRegionSelectors')->willReturnCallback(
      static function (string $id) use ($roles): array {
        $selector = '.apex-' . str_replace('_', '-', $id);
        return ($roles[$id] ?? NULL) === 'cascade_root'
          ? [$selector, '.apex-skip-link']
          : [$selector, $selector . ' > .apex-container__inner'];
      },
    );

    // The real color utility: a mocked ratio would agree with a number
    // production never returns.
    return new SchemeGradientCssService(
      $provider,
      new OklchConverter(),
      new ColorUtility(),
      new HexColor(),
    );
  }

  /**
   * The hex stops of one region's emitted gradient, in order.
   *
   * @param string $css
   *   The emitted CSS.
   * @param string $regionId
   *   The region id.
   *
   * @return array<int, string>
   *   The stops.
   */
  private function stopsOf(string $css, string $regionId): array {
    $slug = str_replace('_', '-', $regionId);
    if (!preg_match('/--r-bg-' . $slug . '-image: ([^;]+);/', $css, $m)) {
      self::fail("No gradient emitted for {$regionId}.");
    }
    preg_match_all('/#[0-9a-fA-F]{6}/', $m[1], $stops);

    return $stops[0];
  }

  /**
   * OKLab lightness of a hex, for the distance assertions.
   *
   * @param string $hex
   *   The hex color.
   *
   * @return float
   *   Lightness, 0-1.
   */
  private function lightness(string $hex): float {
    return (new OklchConverter())->hexToOklch($hex)['l'];
  }

}
