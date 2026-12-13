<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_schemes\Unit\Service\SchemeEngine;

use PHPUnit\Framework\Attributes\Group;
use Drupal\apex_schemes\Service\SchemeEngine\OklchConverter;
use Drupal\apex_schemes\Service\SchemeEngine\OklchTonalRampBuilder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests the OKLCH tonal ramp builder.
 *
 * Verifies the v3 ramp builder produces the canonical 24 tone keys in
 * monotonically increasing lightness order, anchors T0 to black and
 * T100 to white, and preserves the input hue / chroma at intermediate
 * tones.
 *
 * @group apex_schemes
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(OklchTonalRampBuilder::class)]
#[Group('apex_schemes')]
class OklchTonalRampBuilderTest extends TestCase {

  /**
   * The 24 canonical tone keys (T0..T100 with fine-grained T91..T98).
   *
   * @var array<int, string>
   */
  private const EXPECTED_TONE_KEYS = [
    'T0', 'T5', 'T10', 'T15', 'T20', 'T25', 'T30', 'T35', 'T40',
    'T50', 'T60', 'T70', 'T80', 'T90', 'T91', 'T92', 'T93', 'T94',
    'T95', 'T96', 'T97', 'T98', 'T99', 'T100',
  ];

  /**
   * The builder under test.
   */
  private OklchTonalRampBuilder $builder;

  /**
   * The OKLCH converter (real, no Drupal deps).
   */
  private OklchConverter $converter;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->converter = new OklchConverter();
    $this->builder = new OklchTonalRampBuilder($this->converter);
  }

  /**
   * Tests the canonical tone key list matches expectation.
   */
  public function testToneKeysAreCanonical(): void {
    self::assertSame(self::EXPECTED_TONE_KEYS, $this->builder->getToneKeys());
    self::assertCount(24, $this->builder->getToneKeys());
  }

  /**
   * Tests build() returns all 24 tones in canonical order.
   */
  public function testBuildReturnsAllToneKeys(): void {
    $ramp = $this->builder->build('#1d4ed8');

    self::assertSame(
      self::EXPECTED_TONE_KEYS,
      array_keys($ramp),
    );
    self::assertCount(24, $ramp);
  }

  /**
   * Tests T0 is always pure black and T100 is always pure white.
   */
  public function testEndpointAnchors(): void {
    foreach (['#1d4ed8', '#f97316', '#0f172a', '#f8fafc'] as $hex) {
      $ramp = $this->builder->build($hex);
      self::assertSame('#000000', $ramp['T0'], "T0 of $hex must be black.");
      self::assertSame('#ffffff', $ramp['T100'], "T100 of $hex must be white.");
    }
  }

  /**
   * Tests every value in the ramp is a 6-digit lowercase hex.
   */
  public function testAllValuesAreLowercaseHex(): void {
    $ramp = $this->builder->build('#1D4ED8');

    foreach ($ramp as $tone => $value) {
      self::assertMatchesRegularExpression(
        '/^#[0-9a-f]{6}$/',
        $value,
        "Tone $tone must be a 6-digit lowercase hex; got '$value'.",
      );
    }
  }

  /**
   * Tests lightness is monotonically non-decreasing across the ramp.
   *
   * The contract that lets the role mapper trust a tone sits above or below
   * another.
   */
  public function testLightnessIsMonotonicallyIncreasing(): void {
    $ramp = $this->builder->build('#1d4ed8');

    $previousLightness = -1.0;
    foreach (self::EXPECTED_TONE_KEYS as $tone) {
      $oklch = $this->converter->hexToOklch($ramp[$tone]);
      $lightness = $oklch['l'];
      self::assertGreaterThanOrEqual(
        $previousLightness,
        $lightness,
        "Tone $tone lightness ($lightness) must be >= previous ($previousLightness).",
      );
      $previousLightness = $lightness;
    }
  }

  /**
   * Tests fine-grained light tones T91..T98 sit between T90 and T99.
   */
  public function testFineGrainedLightTonesSitBetweenT90AndT99(): void {
    $ramp = $this->builder->build('#1d4ed8');

    $t90 = $this->converter->hexToOklch($ramp['T90'])['l'];
    $t99 = $this->converter->hexToOklch($ramp['T99'])['l'];

    foreach (['T91', 'T92', 'T93', 'T94', 'T95', 'T96', 'T97', 'T98'] as $tone) {
      $l = $this->converter->hexToOklch($ramp[$tone])['l'];
      self::assertGreaterThanOrEqual(
        $t90,
        $l,
        "$tone lightness must be >= T90.",
      );
      self::assertLessThanOrEqual(
        $t99,
        $l,
        "$tone lightness must be <= T99.",
      );
    }
  }

  /**
   * Tests two distinct seeds produce distinct intermediate ramps.
   */
  public function testDistinctSeedsProduceDistinctRamps(): void {
    $blue = $this->builder->build('#1d4ed8');
    $orange = $this->builder->build('#f97316');

    // T0 and T100 are anchors so they always match. Intermediate
    // tones must reflect the input hue.
    self::assertNotSame($blue['T50'], $orange['T50']);
    self::assertNotSame($blue['T20'], $orange['T20']);
    self::assertNotSame($blue['T80'], $orange['T80']);
  }

  /**
   * Tests the builder is case-insensitive on input.
   */
  public function testInputIsCaseInsensitive(): void {
    $lower = $this->builder->build('#1d4ed8');
    $upper = $this->builder->build('#1D4ED8');

    self::assertSame($lower, $upper);
  }

}
