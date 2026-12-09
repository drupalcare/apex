<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_schemes\Unit\Service\SchemeEngine;

use Drupal\apex_color\Service\Color\ColorUtilityInterface;
use Drupal\apex_schemes\Service\SchemeEngine\BackgroundFirstFieldDeriver;
use Drupal\apex_schemes\Service\SchemeEngine\OklchConverterInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests style rule 14 — the ground a menu paints.
 *
 * A menu takes its background from the region so it blends: the same solid
 * on a solid region, `transparent` on a gradient region so the fade runs
 * through it unbroken. A gradient stop would be a flat chip over the fade, so
 * the answer must not depend on contrast.
 *
 * Two identical stops still count as a gradient; that case pins the branch on
 * stop count.
 *
 * These cases drive `deriveFields()` directly with two stops, but the engine
 * passes exactly one, so they do not exercise a generated scheme's path; the
 * `$regionFades` argument, answered by `SchemeGradientCssService::fadesRole()`,
 * covers that.
 */
#[CoversClass(BackgroundFirstFieldDeriver::class)]
final class BackgroundFirstFieldDeriverMenuGroundTest extends TestCase {

  /**
   * A palette with all five seeds, so no role falls back.
   *
   * @var array<string, string>
   */
  private const PALETTE = [
    'primary' => '#0d74ce',
    'secondary' => '#0090ff',
    'accent' => '#ce2c31',
    'ink_light' => '#f6fbff',
    'ink_dark' => '#2c261f',
  ];

  /**
   * Builds a deriver whose contrast verdicts are scripted.
   *
   * @param array<string, float> $ratios
   *   Background hex => the ratio to report for any foreground on it.
   *   Anything unlisted reports a comfortable 21.0, so only the stops
   *   under test influence the choice.
   *
   * @return \Drupal\apex_schemes\Service\SchemeEngine\BackgroundFirstFieldDeriver
   *   The deriver.
   */
  private function deriver(array $ratios = []): BackgroundFirstFieldDeriver {
    $colorUtility = $this->createMock(ColorUtilityInterface::class);
    $colorUtility->method('calculateContrastRatio')
      ->willReturnCallback(
        static fn (string $fg, string $bg): float => $ratios[$bg] ?? 21.0,
      );
    $colorUtility->method('meetsContrastRequirement')->willReturn(TRUE);
    $colorUtility->method('ensureContrast')
      ->willReturnCallback(static fn (string $fg): string => $fg);

    // The converter only has to round-trip; this is not about OKLCH maths.
    $converter = $this->createMock(OklchConverterInterface::class);
    $converter->method('hexToOklch')
      ->willReturn(['l' => 0.5, 'c' => 0.1, 'h' => 200.0]);
    $converter->method('oklchToHex')->willReturn('#808080');
    $converter->method('maxChroma')->willReturn(0.2);
    $converter->method('adjustLightness')->willReturn('#808080');
    $converter->method('shiftHue')->willReturn('#808080');
    $converter->method('scaleChroma')->willReturn('#808080');

    return new BackgroundFirstFieldDeriver($converter, $colorUtility);
  }

  /**
   * A solid region hands the menu its own ground, so the menu blends.
   */
  public function testASolidRegionGivesTheMenuTheRegionGround(): void {
    $fields = $this->deriver()->deriveFields(['#f9fafa'], self::PALETTE, NULL);

    self::assertSame(
      '#f9fafa',
      $fields['menu_link_bg'],
      'On a solid region the menu paints the region background.',
    );
  }

  /**
   * A gradient region paints no menu ground at all.
   */
  public function testAGradientRegionGivesTheMenuNoGround(): void {
    $stops = ['#0e0c0a', '#221d18'];

    $fields = $this->deriver()->deriveFields($stops, self::PALETTE, NULL);

    self::assertSame(
      'transparent',
      $fields['menu_link_bg'],
      'On a gradient the menu paints nothing, so the fade runs through '
      . 'it unbroken.',
    );
  }

  /**
   * The answer is transparent whatever the stops say about contrast.
   *
   * The control: the same two stops are offered twice with the contrast
   * verdict reversed, and the answer must not move.
   */
  public function testTheGroundIsTransparentRegardlessOfContrast(): void {
    $stops = ['#0e0c0a', '#221d18'];

    $firstBetter = $this->deriver(['#0e0c0a' => 12.0, '#221d18' => 3.0])
      ->deriveFields($stops, self::PALETTE, NULL);
    self::assertSame('transparent', $firstBetter['menu_link_bg']);

    $secondBetter = $this->deriver(['#0e0c0a' => 3.0, '#221d18' => 12.0])
      ->deriveFields($stops, self::PALETTE, NULL);
    self::assertSame(
      'transparent',
      $secondBetter['menu_link_bg'],
      'Flipping which stop reads better must change nothing — the rule '
      . 'is not a contrast choice any more.',
    );
  }

  /**
   * An empty stop list still yields a usable ground rather than throwing.
   */
  public function testNoStopsFallsBackRatherThanFailing(): void {
    $fields = $this->deriver()->deriveFields([], self::PALETTE, NULL);

    self::assertNotSame(
      '',
      $fields['menu_link_bg'],
      'A region with no stops still resolves a menu ground.',
    );
  }

}
