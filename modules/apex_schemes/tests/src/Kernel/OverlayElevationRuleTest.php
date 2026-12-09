<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_schemes\Kernel;

use Drupal\apex_schemes\GroundSet;
use Drupal\apex_schemes\SchemeMode;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Pins the overlay elevation rule.
 *
 * An overlay's background is derived from `main_container`'s, one tone step
 * up: a panel floating above the page must read as related to the surface
 * beneath it (for example main `#0f141b` gives overlay `#161d26`), so a dark
 * scheme must not open a near-white overlay.
 *
 * The relationship is asserted, not literal hex values, which would pin the
 * ramp maths: same polarity as main_container, distinct from it, and close to
 * it. It runs across two seeds (vivid and muted) that exercise very different
 * regions of the OKLCH ramp.
 *
 * Every case asks for `Random` because this is a rule of the deriver's own
 * OKLCH ladder. Under `Neutral` and `Tinted` the backgrounds come from the
 * published reference, which deliberately puts each region on its own rung
 * (the two overlays sit one step apart there), and the contract makes the
 * reference the authority.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_schemes')]
#[RunTestsInSeparateProcesses]
final class OverlayElevationRuleTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'apex', 'apex_color', 'apex_schemes'];

  /**
   * The regions the rule governs.
   *
   * @var list<string>
   */
  private const OVERLAYS = ['overlay_search', 'overlay_login'];

  /**
   * How far an overlay may sit from main_container, in relative luminance.
   *
   * Generous enough to survive tone retuning, tight enough to fail a jump to
   * the opposite end of the ramp.
   */
  private const MAX_LUMINANCE_DELTA = 0.25;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installConfig(['apex']);
  }

  /**
   * Every mode and seed keeps overlays on the page's own surface.
   */
  public function testOverlaysAreDerivedFromTheMainContainer(): void {
    $seeds = [
      'vivid' => '#1d4ed8',
      'muted' => '#334155',
    ];

    foreach ($seeds as $seedName => $primary) {
      foreach (SchemeMode::values() as $mode) {
        $scheme = $this->generate($primary, $mode);

        $main = $scheme['main_container']['background'];
        $mainLum = $this->luminance($main);

        foreach (self::OVERLAYS as $overlay) {
          $bg = $scheme[$overlay]['background'];
          $lum = $this->luminance($bg);
          $context = sprintf(
            '%s seed, %s mode, %s (main=%s overlay=%s)',
            $seedName,
            $mode,
            $overlay,
            $main,
            $bg,
          );

          // The hard part of the rule: a dark page must not open a light
          // overlay.
          self::assertSame(
            $mainLum < 0.5,
            $lum < 0.5,
            'Overlay polarity must match main_container — ' . $context,
          );

          self::assertNotSame(
            strtolower($main),
            strtolower($bg),
            'Overlay must be distinguishable from the surface — ' . $context,
          );

          self::assertLessThan(
            self::MAX_LUMINANCE_DELTA,
            abs($lum - $mainLum),
            'Overlay must read as related to the surface — ' . $context,
          );
        }
      }
    }
  }

  /**
   * Both overlays sit at the same elevation.
   *
   * Search and login are the same kind of surface, so a difference would read
   * as inconsistency rather than meaning.
   */
  public function testBothOverlaysShareOneElevation(): void {
    foreach (SchemeMode::values() as $mode) {
      $scheme = $this->generate('#334155', $mode);

      self::assertSame(
        $scheme['overlay_search']['background'],
        $scheme['overlay_login']['background'],
        sprintf('Both overlays must share an elevation in %s mode.', $mode),
      );
    }
  }

  /**
   * Generates a scheme from one primary color.
   *
   * @param string $primary
   *   The primary seed color.
   * @param string $mode
   *   The page mode.
   *
   * @return array<string, array<string, string>>
   *   The resolved scheme.
   */
  private function generate(string $primary, string $mode): array {
    $template = [
      'schema_version' => 3,
      'id' => 'overlay_probe',
      'name' => 'Overlay probe',
      'category' => 'enterprise',
      'curator' => [
        'palette' => [
          'primary' => $primary,
          'secondary' => '#0ea5e9',
          'accent' => '#f97316',
          'ink_light' => '#f8fafc',
          'ink_dark' => '#0f172a',
        ],
      ],
    ];

    $result = $this->container->get('apex_schemes.scheme_generator')
      ->generate($template, $mode, GroundSet::Random);

    self::assertTrue($result->success, implode(' ', $result->errors));

    return $result->scheme;
  }

  /**
   * Relative luminance of a hex color.
   *
   * @param string $hex
   *   A 6-digit hex color.
   *
   * @return float
   *   Luminance between 0 and 1.
   */
  private function luminance(string $hex): float {
    $hex = ltrim($hex, '#');

    return (
      0.2126 * hexdec(substr($hex, 0, 2))
      + 0.7152 * hexdec(substr($hex, 2, 2))
      + 0.0722 * hexdec(substr($hex, 4, 2))
    ) / 255;
  }

}
