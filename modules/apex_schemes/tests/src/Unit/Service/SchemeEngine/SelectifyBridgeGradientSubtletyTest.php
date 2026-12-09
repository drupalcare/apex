<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_schemes\Unit\Service\SchemeEngine;

use Drupal\apex_schemes\Service\SchemeEngine\SelectifyBridgeCssService;
use Drupal\Core\Extension\ModuleHandlerInterface;
use PHPUnit\Framework\Attributes\Group;
use Drupal\Tests\UnitTestCase;

/**
 * Every Selectify gradient stays almost flat from first stop to last.
 *
 * These controls are 50-70px tall, so a gradient across one is a trick on the
 * eye suggesting a curved surface; moving the color far between stops reads
 * as a smear. No other gate sees the defect (valid CSS, all variables
 * present).
 *
 * Measured: for each gradient, the proportion of `--r-background` at every
 * stop (a bare `var(--r-background)` is 100%, a `color-mix()` stop is what it
 * declares). The spread must not exceed `MAX_STOP_DELTA`.
 *
 * Not measured: the distance between states. Checked and disabled must sit at
 * a plainly different tone; the rule is about travel within one gradient, and
 * the second test pins the other half so a "make it subtler" pass cannot
 * erase the states.
 *
 * @group apex_schemes
 *
 * @covers \Drupal\apex_schemes\Service\SchemeEngine\SelectifyBridgeCssService
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_schemes')]
final class SelectifyBridgeGradientSubtletyTest extends UnitTestCase {

  /**
   * The most a SURFACE gradient may travel, in percentage points of ground.
   *
   * Three is the intent; five is the ceiling.
   */
  private const MAX_STOP_DELTA = 5;

  /**
   * The least an INDICATOR gradient must travel, in the same units.
   *
   * The `*-circle` values are the knob inside the box; one within a few
   * points of its background cannot be seen, so the rule inverts for them, as
   * in Selectify's own `selectify-color-coral-light.css`.
   */
  private const MIN_INDICATOR_DELTA = 20;

  /**
   * States that must remain visually distinct from the resting surface.
   *
   * Value is the most background they may contain — i.e. how close to the
   * plain surface they are allowed to get.
   *
   * @var array<string, int>
   */
  private const DISTINCT_STATES = [
    '--selectify-checkbox-checked-bg' => 70,
  ];

  /**
   * Builds the service with Selectify reporting as installed.
   *
   * @return \Drupal\apex_schemes\Service\SchemeEngine\SelectifyBridgeCssService
   *   The service under test.
   */
  private function service(): SelectifyBridgeCssService {
    $moduleHandler = $this->createMock(ModuleHandlerInterface::class);
    $moduleHandler->method('moduleExists')->willReturn(TRUE);

    // `none` on both keys is the only state that emits the block; any other
    // value renders an empty string and every assertion would pass vacuously.
    $configFactory = $this->getConfigFactoryStub([
      'selectify.settings' => [
        'accent_color_mode' => 'none',
        'accent_color' => 'none',
      ],
    ]);

    return new SelectifyBridgeCssService($moduleHandler, $configFactory);
  }

  /**
   * No gradient travels more than the permitted number of points.
   */
  public function testEveryGradientIsAlmostFlat(): void {
    $gradients = $this->gradientStops($this->service()->render());

    self::assertGreaterThanOrEqual(
      8,
      count($gradients),
      'Fewer than eight gradients were found in the block. The block '
      . 'declares more than that, so a smaller number means the scanner is '
      . 'broken and every assertion below passes against nothing.',
    );

    foreach ($gradients as $name => $stops) {
      $delta = max($stops) - min($stops);

      // The knob is asserted the other way: see
      // ::testIndicatorsTravelFarEnoughToBeSeen().
      if (str_ends_with($name, '-circle')) {
        continue;
      }

      self::assertLessThanOrEqual(
        self::MAX_STOP_DELTA,
        $delta,
        sprintf(
          '%s travels %d points (%d%% to %d%% background). These controls '
          . 'are 50-70px tall: a gradient that moves this far reads as a '
          . 'smear rather than as shading. Keep the stops within %d points '
          . 'and change the overall tone instead if the state needs to look '
          . 'different.',
          $name,
          $delta,
          max($stops),
          min($stops),
          self::MAX_STOP_DELTA,
        ),
      );
    }
  }

  /**
   * The indicators travel far enough to be visible.
   *
   * The counterweight to the ceiling above: a knob held within a few points of
   * its background passes every other assertion while being unreadable.
   */
  public function testIndicatorsTravelFarEnoughToBeSeen(): void {
    $gradients = $this->gradientStops($this->service()->render());
    $indicators = array_filter(
      $gradients,
      static fn (string $name): bool => str_ends_with($name, '-circle'),
      ARRAY_FILTER_USE_KEY,
    );

    self::assertNotEmpty(
      $indicators,
      'No *-circle gradients were found, so this assertion grades nothing.',
    );

    foreach ($indicators as $name => $stops) {
      self::assertGreaterThanOrEqual(
        self::MIN_INDICATOR_DELTA,
        max($stops) - min($stops),
        sprintf(
          '%s travels only %d points, so the knob sits within a few percent '
          . 'of its own box and cannot be seen. Indicators are the one place '
          . 'the subtlety rule inverts.',
          $name,
          max($stops) - min($stops),
        ),
      );
    }
  }

  /**
   * The states that must look different still do.
   *
   * Making every gradient subtle literally would flatten the checked box into
   * its background, satisfying the first rule and destroying the control.
   */
  public function testDistinctStatesStayDistinct(): void {
    $gradients = $this->gradientStops($this->service()->render());

    foreach (self::DISTINCT_STATES as $name => $mostBackground) {
      self::assertArrayHasKey($name, $gradients, $name . ' is not declared.');
      self::assertLessThanOrEqual(
        $mostBackground,
        max($gradients[$name]),
        sprintf(
          '%s is within %d%% of the plain surface, so the state it marks is '
          . 'no longer visible. Subtlety applies to the travel INSIDE a '
          . 'gradient, never to the difference between states.',
          $name,
          max($gradients[$name]),
        ),
      );
    }
  }

  /**
   * The scanner detects a harsh gradient when given one.
   *
   * Positive control: a scanner matching nothing would pass the assertions
   * above for ever.
   */
  public function testTheScannerCatchesAHarshGradient(): void {
    $harsh = <<<CSS
      --selectify-demo-bg: linear-gradient(
        180deg,
        color-mix(in srgb, var(--r-background) 82%, var(--r-text)) 0%,
        var(--r-background) 100%
      );
      CSS;

    $found = $this->gradientStops($harsh);

    self::assertArrayHasKey('--selectify-demo-bg', $found);
    self::assertSame(
      18,
      max($found['--selectify-demo-bg']) - min($found['--selectify-demo-bg']),
      'The scanner must measure the original defect at its real size: 82% '
      . 'to 100% background is an 18-point travel.',
    );
  }

  /**
   * Background proportions per gradient, keyed by custom property name.
   *
   * @param string $css
   *   The CSS to read.
   *
   * @return array<string, list<int>>
   *   Property name => the percentage of `--r-background` at each stop.
   */
  private function gradientStops(string $css): array {
    $pattern = '/(--selectify-[a-z0-9-]+):\s*'
      . '((?:linear|radial)-gradient\(.*?\));/s';
    preg_match_all($pattern, $css, $matches, PREG_SET_ORDER);

    $found = [];
    foreach ($matches as $match) {
      $stops = [];
      // Replace each mixed stop with a marker, recording its proportion, so
      // the rest counts as pure background; reading numbers in place would
      // match stop positions (`0%`, `100%`).
      $remaining = preg_replace_callback(
        '/color-mix\(\s*in srgb,\s*var\(--r-background\)\s*(\d+)%/s',
        static function (array $captured) use (&$stops): string {
          $stops[] = (int) $captured[1];

          return 'MIXED';
        },
        $match[2],
      ) ?? '';

      $bare = preg_match_all('/var\(--r-background\)/', $remaining);
      for ($i = 0; $i < $bare; $i++) {
        $stops[] = 100;
      }

      if ($stops !== []) {
        $found[$match[1]] = $stops;
      }
    }

    return $found;
  }

}
