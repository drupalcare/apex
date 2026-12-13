<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_color\Unit\Service\Color;

use PHPUnit\Framework\Attributes\Group;
use Drupal\apex_color\Service\Color\ColorUtility;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for ColorUtility.
 *
 * Starts closing the color-math coverage gap; normalizeHexColor now
 * delegates validation to \Drupal\Component\Utility\Color (core-first)
 * while keeping the APEX 3-digit expansion + neutral fallback.
 *
 * @group apex_color
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(ColorUtility::class)]
#[Group('apex_color')]
class ColorUtilityTest extends TestCase {

  /**
   * The utility under test.
   */
  private ColorUtility $utility;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->utility = new ColorUtility();
  }

  /**
   * Tests hex normalization: validate (core), expand shorthand, fallback.
   *
   * @param string $input
   *   The raw hex input.
   * @param string $expected
   *   The expected normalized 6-digit lowercase hex (or the fallback).
   */
  #[DataProvider('normalizeProvider')]
  public function testNormalizeHexColor(
    string $input,
    string $expected,
  ): void {
    self::assertSame(
      $expected,
      $this->utility->normalizeHexColor($input),
    );
  }

  /**
   * Provides hex inputs and their normalized results.
   *
   * @return array<string, array{string, string}>
   *   Test name => [input, expected].
   */
  public static function normalizeProvider(): array {
    return [
      'six-digit lowercased' => ['#AABBCC', '#aabbcc'],
      'six-digit without hash' => ['aabbcc', '#aabbcc'],
      'three-digit expands' => ['#abc', '#aabbcc'],
      'three-digit without hash' => ['abc', '#aabbcc'],
      'mixed-case six-digit' => ['#AaBbCc', '#aabbcc'],
      'invalid length falls back' => ['#abcd', '#666666'],
      'non-hex characters fall back' => ['#xyzxyz', '#666666'],
      'empty string falls back' => ['', '#666666'],
    ];
  }

}
